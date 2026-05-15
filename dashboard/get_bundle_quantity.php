<?php
include 'db/conn.php';
include 'db/system_utils.php';

if (isset($_GET['cmt']) && isset($_GET['part']) && isset($_GET['bundle'])) {
    $cmt = trim($_GET['cmt']);
    $part = trim($_GET['part']);
    $bundleNum = (int) $_GET['bundle'];

    $max = 0;

    $stmt = $conn->prepare('
        SELECT b.max_quantity
        FROM job_orders j
        INNER JOIN job_order_parts p ON p.job_order_id = j.id
        INNER JOIN job_order_part_bundles b ON b.part_id = p.id
        WHERE j.cmt = ? AND p.part_name = ? AND b.bundle_number = ?
        LIMIT 1
    ');
    $stmt->bind_param('ssi', $cmt, $part, $bundleNum);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result ? $result->fetch_assoc() : null) {
        $max = (int) ($row['max_quantity'] ?? 0);
    } else {
        $max = getLegacyBundleMaxByCmtPart($conn, $cmt, $part, $bundleNum);
    }

    echo json_encode(['max' => $max]);
}
?>
