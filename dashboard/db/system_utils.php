<?php

function tableExists(mysqli $conn, string $tableName): bool
{
    $escaped = $conn->real_escape_string($tableName);
    $result = $conn->query("SHOW TABLES LIKE '{$escaped}'");
    return $result && $result->num_rows > 0;
}

function getJobOrderByCmt(mysqli $conn, string $cmt): ?array
{
    $stmt = $conn->prepare('SELECT id, cmt, quantity, price, bundle FROM job_orders WHERE cmt = ? LIMIT 1');
    $stmt->bind_param('s', $cmt);
    $stmt->execute();
    $result = $stmt->get_result();
    $jobOrder = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $jobOrder ?: null;
}

function logActivity(
    mysqli $conn,
    ?int $userId,
    string $actionType,
    string $entityType,
    ?int $entityId,
    string $description
): void {
    if (!tableExists($conn, 'activity_logs')) {
        return;
    }

    $stmt = $conn->prepare(
        'INSERT INTO activity_logs (user_id, action_type, entity_type, entity_id, description) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issis', $userId, $actionType, $entityType, $entityId, $description);
    $stmt->execute();
    $stmt->close();
}

function createNotification(
    mysqli $conn,
    ?int $userId,
    string $type,
    string $title,
    string $message
): void {
    if (!tableExists($conn, 'notifications')) {
        return;
    }

    $stmt = $conn->prepare(
        'INSERT INTO notifications (user_id, type, title, message) VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param('isss', $userId, $type, $title, $message);
    $stmt->execute();
    $stmt->close();
}

function notifyAdminAndSecretary(mysqli $conn, string $type, string $title, string $message): void
{
    if (!tableExists($conn, 'notifications') || !tableExists($conn, 'account')) {
        return;
    }

    $result = $conn->query("SELECT account_id FROM account WHERE role IN ('admin', 'secretary')");
    if (!$result) {
        return;
    }

    while ($row = $result->fetch_assoc()) {
        createNotification($conn, (int) $row['account_id'], $type, $title, $message);
    }
}

function getUnreadNotificationCount(mysqli $conn, ?int $userId = null): int
{
    if (!tableExists($conn, 'notifications')) {
        return 0;
    }

    if ($userId === null) {
        $result = $conn->query('SELECT COUNT(*) AS total FROM notifications WHERE is_read = 0');
    } else {
        $stmt = $conn->prepare('SELECT COUNT(*) AS total FROM notifications WHERE is_read = 0 AND user_id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
    }

    $row = $result ? $result->fetch_assoc() : null;
    return (int) ($row['total'] ?? 0);
}

function getActivityLogCount(mysqli $conn): int
{
    if (!tableExists($conn, 'activity_logs')) {
        return 0;
    }

    $result = $conn->query('SELECT COUNT(*) AS total FROM activity_logs');
    $row = $result ? $result->fetch_assoc() : null;
    return (int) ($row['total'] ?? 0);
}

function fetchPartGroupsByCmtAndOperation(mysqli $conn, string $cmt, string $operation): array
{
    if (!tableExists($conn, 'job_order_parts') || !tableExists($conn, 'job_order_part_bundles')) {
        return ['parts' => [], 'bundlesByPart' => []];
    }

    $sql = '
        SELECT p.id, p.operation, p.part_name, p.price, b.bundle_number, b.max_quantity
        FROM job_orders j
        INNER JOIN job_order_parts p ON p.job_order_id = j.id
        LEFT JOIN job_order_part_bundles b ON b.part_id = p.id
        WHERE j.cmt = ? AND p.operation = ?
        ORDER BY p.id ASC, b.bundle_number ASC
    ';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $cmt, $operation);
    $stmt->execute();
    $result = $stmt->get_result();

    $parts = [];
    $bundlesByPart = [];

    while ($row = $result->fetch_assoc()) {
        $partId = (int) $row['id'];
        if (!isset($parts[$partId])) {
            $parts[$partId] = [
                'id' => $partId,
                'part_name' => $row['part_name'],
                'price' => $row['price'],
            ];
        }

        if ($row['bundle_number'] !== null) {
            $bundlesByPart[$partId][(int) $row['bundle_number']] = (int) $row['max_quantity'];
        }
    }

    $stmt->close();

    return [
        'parts' => array_values($parts),
        'bundlesByPart' => $bundlesByPart,
    ];
}

function getBundleMaxByPart(mysqli $conn, int $partId, int $bundleNumber): int
{
    if (!tableExists($conn, 'job_order_part_bundles')) {
        return 0;
    }

    $stmt = $conn->prepare('SELECT max_quantity FROM job_order_part_bundles WHERE part_id = ? AND bundle_number = ? LIMIT 1');
    $stmt->bind_param('ii', $partId, $bundleNumber);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return $row ? (int) $row['max_quantity'] : 0;
}

function calculateJobOrderPrice(mysqli $conn, string $cmt): float
{
    if (!tableExists($conn, 'job_order_parts')) {
        return 0.0;
    }

    $stmt = $conn->prepare('
        SELECT COALESCE(SUM(p.price), 0) AS total_price
        FROM job_orders j
        INNER JOIN job_order_parts p ON p.job_order_id = j.id
        WHERE j.cmt = ?
    ');
    $stmt->bind_param('s', $cmt);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : ['total_price' => 0];
    $stmt->close();

    return (float) $row['total_price'];
}

function getProductionDashboardStats(mysqli $conn): array
{
    $stats = [
        'total_pieces' => 0,
        'gross_pay' => 0,
        'average_rate' => 0,
        'top_operation' => 'N/A',
    ];

    if (!tableExists($conn, 'production_tracking')) {
        return $stats;
    }

    $pieces = $conn->query('SELECT COALESCE(SUM(quantity), 0) AS total_pieces FROM production_tracking')->fetch_assoc();
    $gross = $conn->query('SELECT COALESCE(SUM(salary), 0) AS gross_pay FROM production_tracking')->fetch_assoc();
    $rate = $conn->query('SELECT COALESCE(AVG(rate), 0) AS average_rate FROM production_tracking')->fetch_assoc();
    $topOperation = $conn->query('
        SELECT operation, COALESCE(SUM(quantity), 0) AS total_quantity
        FROM production_tracking
        GROUP BY operation
        ORDER BY total_quantity DESC
        LIMIT 1
    ')->fetch_assoc();

    $stats['total_pieces'] = (int) ($pieces['total_pieces'] ?? 0);
    $stats['gross_pay'] = (float) ($gross['gross_pay'] ?? 0);
    $stats['average_rate'] = (float) ($rate['average_rate'] ?? 0);
    $stats['top_operation'] = $topOperation['operation'] ?? 'N/A';

    return $stats;
}

function fetchLegacyPartGroupsByCmtAndOperation(mysqli $conn, string $cmt, string $operation): array
{
    $tableName = preg_replace('/[^A-Za-z0-9_]/', '_', $cmt);
    if (!tableExists($conn, $tableName)) {
        return ['parts' => [], 'bundlesByPart' => []];
    }

    $safeOperation = $conn->real_escape_string($operation);
    $partsResult = $conn->query("SELECT id, part_name, price FROM `{$tableName}` WHERE operation = '{$safeOperation}' ORDER BY id ASC");

    $parts = [];
    $bundlesByPart = [];

    if ($partsResult) {
        while ($row = $partsResult->fetch_assoc()) {
            $partId = (int) $row['id'];
            $parts[] = [
                'id' => $partId,
                'part_name' => $row['part_name'],
                'price' => $row['price'],
            ];

            $bundleColumns = $conn->query("SHOW COLUMNS FROM `{$tableName}` LIKE 'bdl%'");
            if ($bundleColumns) {
                while ($column = $bundleColumns->fetch_assoc()) {
                    $bundleNumber = (int) str_replace('bdl', '', $column['Field']);
                    $value = (int) ($row[$column['Field']] ?? 0);
                    $bundlesByPart[$partId][$bundleNumber] = $value;
                }
            }
        }
    }

    return ['parts' => $parts, 'bundlesByPart' => $bundlesByPart];
}

function getLegacyBundleMaxByCmtPart(mysqli $conn, string $cmt, string $partName, int $bundleNumber): int
{
    $tableName = preg_replace('/[^A-Za-z0-9_]/', '_', $cmt);
    if (!tableExists($conn, $tableName)) {
        return 0;
    }

    $bundleColumn = 'bdl' . $bundleNumber;
    $safePartName = $conn->real_escape_string($partName);
    $result = $conn->query("SELECT `{$bundleColumn}` AS max_quantity FROM `{$tableName}` WHERE part_name = '{$safePartName}' LIMIT 1");
    $row = $result ? $result->fetch_assoc() : null;

    return (int) ($row['max_quantity'] ?? 0);
}

function calculateLegacyJobOrderPrice(mysqli $conn, string $cmt): float
{
    $tableName = preg_replace('/[^A-Za-z0-9_]/', '_', $cmt);
    if (!tableExists($conn, $tableName)) {
        return 0.0;
    }

    $result = $conn->query("SELECT COALESCE(SUM(price), 0) AS total_price FROM `{$tableName}`");
    $row = $result ? $result->fetch_assoc() : null;

    return (float) ($row['total_price'] ?? 0);
}

function fetchLegacyPartRowsByCmt(mysqli $conn, string $cmt): array
{
    $tableName = preg_replace('/[^A-Za-z0-9_]/', '_', $cmt);
    if (!tableExists($conn, $tableName)) {
        return ['rows' => [], 'bundleCount' => 0];
    }

    $columnsResult = $conn->query("SHOW COLUMNS FROM `{$tableName}` LIKE 'bdl%'");
    $bundleCount = 0;
    if ($columnsResult) {
        while ($columnsResult->fetch_assoc()) {
            $bundleCount++;
        }
    }

    $result = $conn->query("SELECT * FROM `{$tableName}` ORDER BY id ASC");
    $rows = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }

    return ['rows' => $rows, 'bundleCount' => $bundleCount];
}
