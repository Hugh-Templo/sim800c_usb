# SIM800C SMS Dashboard

Green-themed SMS dashboard with:

- Left sidebar: list of phone numbers from SMS threads
- Main panel: sent and received messages
- COM12 SIM800C worker for inbox sync and outgoing queue

## 1) Start web page

Place this folder in XAMPP `htdocs` and open:

- `http://localhost/sim800c/`

## 2) Install Python dependency

```powershell
pip install -r requirements.txt
```

## 3) Run SIM800C worker

```powershell
python sim800c_worker.py
```

Worker defaults:

- Port: `COM12`
- Baud: `9600`

Edit `sim800c_worker.py` if your modem uses a different port/baud rate.

## Notes

- Incoming SMS are read from SIM storage and then deleted from SIM after being saved.
- Outgoing messages created from the web UI are queued first, then sent by the worker.

