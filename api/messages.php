<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$db = db_connect();

$selectedPhone = isset($_GET['phone']) ? trim((string)$_GET['phone']) : null;

$deviceStmt = $db->query('SELECT connected, connected_to, last_error, updated_at FROM device_status WHERE id = 1');
$deviceRow = $deviceStmt->fetch();
$deviceStatus = [
    'connected' => isset($deviceRow['connected']) ? ((int)$deviceRow['connected'] === 1) : false,
    'connected_to' => $deviceRow['connected_to'] ?? '',
    'last_error' => $deviceRow['last_error'] ?? null,
    'updated_at' => $deviceRow['updated_at'] ?? null,
];

if (!empty($deviceStatus['updated_at'])) {
    $ageSeconds = time() - strtotime((string)$deviceStatus['updated_at']);
    if ($ageSeconds > 10) {
        $deviceStatus['connected'] = false;
        if (empty($deviceStatus['last_error'])) {
            $deviceStatus['last_error'] = 'No recent heartbeat from worker';
        }
    }
}

$threadsResult = $db->query(
    'SELECT m.phone_number,
            MAX(m.created_at) AS last_time,
            (
                SELECT m2.content
                FROM messages m2
                WHERE m2.phone_number = m.phone_number
                ORDER BY datetime(m2.created_at) DESC, m2.id DESC
                LIMIT 1
            ) AS last_message,
            SUM(CASE WHEN m.direction = \'incoming\' THEN 1 ELSE 0 END) AS incoming_count,
            SUM(CASE WHEN m.direction = \'outgoing\' THEN 1 ELSE 0 END) AS outgoing_count
     FROM messages m
     GROUP BY m.phone_number
     ORDER BY datetime(last_time) DESC'
);

$threads = [];
while ($row = $threadsResult->fetch()) {
    $threads[] = [
        'phone_number' => $row['phone_number'],
        'last_time' => $row['last_time'],
        'last_message' => $row['last_message'],
        'incoming_count' => (int)$row['incoming_count'],
        'outgoing_count' => (int)$row['outgoing_count'],
    ];
}

if ($selectedPhone === null && count($threads) > 0) {
    $selectedPhone = $threads[0]['phone_number'];
}

$messages = [];
if ($selectedPhone !== null && $selectedPhone !== '') {
    $stmt = $db->prepare(
        'SELECT id, phone_number, direction, content, sim_timestamp, status, created_at, sent_at
         FROM messages
         WHERE phone_number = :phone
         ORDER BY datetime(created_at) ASC, id ASC'
    );
    $stmt->bindValue(':phone', $selectedPhone, PDO::PARAM_STR);
    $stmt->execute();
    while ($row = $stmt->fetch()) {
        $messages[] = $row;
    }
}

json_response([
    'ok' => true,
    'device' => $deviceStatus,
    'selectedPhone' => $selectedPhone,
    'threads' => $threads,
    'messages' => $messages,
]);

