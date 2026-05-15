<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

header('Content-Type: application/json');

$userId = $_SESSION['user_id'] ?? null;
$count = getUnreadNotificationCount($conn, $userId ? (int) $userId : null);

echo json_encode(['count' => $count]);
