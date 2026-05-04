<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$payload = json_decode(file_get_contents('php://input') ?: '{}', true);
$phoneNumber = trim((string)($payload['phone_number'] ?? ''));
$content = trim((string)($payload['content'] ?? ''));

if ($phoneNumber === '' || $content === '') {
    json_response(['ok' => false, 'error' => 'phone_number and content are required'], 422);
}

if (!preg_match('/^\+?[0-9]{7,20}$/', $phoneNumber)) {
    json_response(['ok' => false, 'error' => 'Invalid phone number format'], 422);
}

$db = db_connect();
$stmt = $db->prepare(
    'INSERT INTO messages (phone_number, direction, content, status, created_at)
     VALUES (:phone, \'outgoing\', :content, \'queued\', datetime(\'now\'))'
);
$stmt->bindValue(':phone', $phoneNumber, PDO::PARAM_STR);
$stmt->bindValue(':content', $content, PDO::PARAM_STR);
$stmt->execute();

json_response(['ok' => true]);

