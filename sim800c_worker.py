import re
import sqlite3
import time
from pathlib import Path

import serial

COM_PORT = "COM12"
BAUD_RATE = 9600
DB_PATH = Path(__file__).parent / "data" / "messages.db"
POLL_INTERVAL_SECONDS = 3


def db_connect():
    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    conn.execute(
        """
        CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone_number TEXT NOT NULL,
            direction TEXT NOT NULL CHECK(direction IN ('incoming', 'outgoing')),
            content TEXT NOT NULL,
            sim_timestamp TEXT NULL,
            status TEXT NOT NULL DEFAULT 'received',
            sim_ref TEXT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sent_at TEXT NULL
        )
        """
    )
    conn.execute(
        "CREATE INDEX IF NOT EXISTS idx_messages_phone_time ON messages(phone_number, created_at)"
    )
    conn.execute("CREATE INDEX IF NOT EXISTS idx_messages_status ON messages(status)")
    conn.execute(
        """
        CREATE TABLE IF NOT EXISTS device_status (
            id INTEGER PRIMARY KEY CHECK(id = 1),
            connected INTEGER NOT NULL DEFAULT 0,
            connected_to TEXT NOT NULL DEFAULT '',
            last_error TEXT NULL,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )
        """
    )
    conn.execute(
        "INSERT OR IGNORE INTO device_status (id, connected, connected_to, last_error, updated_at) VALUES (1, 0, '', NULL, datetime('now'))"
    )
    conn.commit()
    return conn


def update_device_status(conn, connected, connected_to="", last_error=None):
    conn.execute(
        """
        UPDATE device_status
        SET connected = ?, connected_to = ?, last_error = ?, updated_at = datetime('now')
        WHERE id = 1
        """,
        (1 if connected else 0, connected_to, last_error),
    )
    conn.commit()


def read_serial_dump(ser, timeout_seconds=2.0):
    end = time.time() + timeout_seconds
    chunks = []
    while time.time() < end:
        waiting = ser.in_waiting
        if waiting:
            chunks.append(ser.read(waiting).decode(errors="ignore"))
            time.sleep(0.05)
        else:
            time.sleep(0.05)
    return "".join(chunks)


def send_at(ser, command, timeout_seconds=1.5):
    ser.reset_input_buffer()
    ser.write((command + "\r").encode())
    ser.flush()
    return read_serial_dump(ser, timeout_seconds=timeout_seconds)


def bootstrap_modem(ser):
    send_at(ser, "AT")
    send_at(ser, "ATE0")
    send_at(ser, "AT+CMEE=2")
    send_at(ser, "AT+CMGF=1")
    send_at(ser, 'AT+CSCS="GSM"')
    send_at(ser, "AT+CPMS?")


def parse_cmgl(raw_text):
    entries = []
    lines = raw_text.splitlines()
    i = 0
    while i < len(lines):
        line = lines[i].strip()
        if not line.startswith("+CMGL:"):
            i += 1
            continue

        match = re.match(
            r'^\+CMGL:\s*(\d+),"(.*?)","(.*?)",".*?","(.*?)"$',
            line,
        )
        if not match:
            i += 1
            continue

        index = int(match.group(1))
        status = match.group(2)
        number = match.group(3).strip()
        sim_time = match.group(4).strip()

        body_lines = []
        i += 1
        while i < len(lines):
            next_line = lines[i]
            if next_line.strip().startswith("+CMGL:") or next_line.strip() == "OK":
                break
            if next_line.strip() != "":
                body_lines.append(next_line.rstrip())
            i += 1

        content = "\n".join(body_lines).strip()
        if content:
            entries.append(
                {
                    "index": index,
                    "status": status,
                    "number": number,
                    "sim_time": sim_time,
                    "content": content,
                }
            )
    return entries


def ingest_incoming(conn, ser):
    raw = send_at(ser, 'AT+CMGL="ALL"', timeout_seconds=2.3)
    messages = parse_cmgl(raw)
    for msg in messages:
        sim_ref = f'cmgl:{msg["index"]}:{msg["number"]}:{msg["sim_time"]}:{msg["content"][:30]}'
        conn.execute(
            """
            INSERT OR IGNORE INTO messages
            (phone_number, direction, content, sim_timestamp, status, sim_ref, created_at)
            VALUES (?, 'incoming', ?, ?, 'received', ?, datetime('now'))
            """,
            (msg["number"], msg["content"], msg["sim_time"], sim_ref),
        )
        send_at(ser, f"AT+CMGD={msg['index']}", timeout_seconds=0.8)
    conn.commit()


def send_sms(ser, number, content):
    # Re-assert text mode and check SIM/network before each send.
    cmgf = send_at(ser, "AT+CMGF=1")
    if "OK" not in cmgf:
        return False, f"failed to set text mode: {cmgf.strip()}"

    cpin = send_at(ser, "AT+CPIN?")
    if "READY" not in cpin:
        return False, f"SIM not ready: {cpin.strip()}"

    creg = send_at(ser, "AT+CREG?")
    if ",1" not in creg and ",5" not in creg:
        return False, f"not registered to network: {creg.strip()}"

    ser.reset_input_buffer()
    ser.write(f'AT+CMGS="{number}"\r'.encode())
    ser.flush()
    time.sleep(0.6)

    prompt_dump = read_serial_dump(ser, timeout_seconds=1.0)
    if ">" not in prompt_dump:
        csq = send_at(ser, "AT+CSQ")
        csca = send_at(ser, "AT+CSCA?")
        return False, (
            f"no prompt after CMGS: {prompt_dump.strip()} | "
            f"signal: {csq.strip()} | smsc: {csca.strip()}"
        )

    ser.write(content.encode(errors="ignore") + b"\x1A")
    ser.flush()
    final_dump = read_serial_dump(ser, timeout_seconds=8.0)
    if "OK" in final_dump and "+CMGS:" in final_dump:
        return True, ""
    return False, f"modem response: {final_dump.strip()}"


def process_outgoing_queue(conn, ser):
    queued = conn.execute(
        """
        SELECT id, phone_number, content
        FROM messages
        WHERE direction = 'outgoing' AND status = 'queued'
        ORDER BY datetime(created_at) ASC, id ASC
        LIMIT 5
        """
    ).fetchall()

    for row in queued:
        success, reason = send_sms(ser, row["phone_number"], row["content"])
        if success:
            conn.execute(
                "UPDATE messages SET status='sent', sent_at=datetime('now') WHERE id=?",
                (row["id"],),
            )
            print(f"Sent SMS to {row['phone_number']} (id={row['id']})")
        else:
            conn.execute("UPDATE messages SET status='failed' WHERE id=?", (row["id"],))
            print(
                f"Failed to send SMS to {row['phone_number']} (id={row['id']}): {reason}"
            )
        conn.commit()


def main():
    conn = db_connect()
    print(f"SIM800C worker started on {COM_PORT}")
    while True:
        should_wait_before_retry = False
        try:
            with serial.Serial(COM_PORT, BAUD_RATE, timeout=0.7) as ser:
                bootstrap_modem(ser)
                update_device_status(conn, True, COM_PORT, None)
                while True:
                    ingest_incoming(conn, ser)
                    process_outgoing_queue(conn, ser)
                    update_device_status(conn, True, COM_PORT, None)
                    time.sleep(POLL_INTERVAL_SECONDS)
        except KeyboardInterrupt:
            update_device_status(conn, False, "", "Worker stopped")
            print("Worker stopped.")
            break
        except Exception as exc:
            update_device_status(conn, False, "", str(exc))
            print(f"Worker error: {exc}")
            should_wait_before_retry = True

        if should_wait_before_retry:
            try:
                time.sleep(3)
            except KeyboardInterrupt:
                update_device_status(conn, False, "", "Worker stopped")
                print("Worker stopped.")
                break


if __name__ == "__main__":
    main()

