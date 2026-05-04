<?php
declare(strict_types=1);

function db_path(): string
{
    return __DIR__ . '/../data/messages.db';
}

function db_connect(): PDO
{
    $db = new PDO('sqlite:' . db_path());
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec('PRAGMA busy_timeout = 5000');
    initialize_schema($db);
    return $db;
}

function initialize_schema(PDO $db): void
{
    $db->exec(
        'CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone_number TEXT NOT NULL,
            direction TEXT NOT NULL CHECK(direction IN (\'incoming\', \'outgoing\')),
            content TEXT NOT NULL,
            sim_timestamp TEXT NULL,
            status TEXT NOT NULL DEFAULT \'received\',
            sim_ref TEXT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            sent_at TEXT NULL
        )'
    );

    $db->exec('CREATE INDEX IF NOT EXISTS idx_messages_phone_time ON messages(phone_number, created_at)');
    $db->exec('CREATE INDEX IF NOT EXISTS idx_messages_status ON messages(status)');

    $db->exec(
        'CREATE TABLE IF NOT EXISTS device_status (
            id INTEGER PRIMARY KEY CHECK(id = 1),
            connected INTEGER NOT NULL DEFAULT 0,
            connected_to TEXT NOT NULL DEFAULT \'\',
            last_error TEXT NULL,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $db->exec('INSERT OR IGNORE INTO device_status (id, connected, connected_to, last_error, updated_at) VALUES (1, 0, \'\', NULL, datetime(\'now\'))');
}

function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

