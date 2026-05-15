<?php
include '../../db/conn.php';
include '../../db/checker.php';
include '../../db/system_utils.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "<script>alert('Invalid request method. Please submit the form via POST.'); window.history.back();</script>";
    exit;
}

$cmtId = trim($_POST['CMT_id'] ?? $_POST['CMT_Id'] ?? '');
$operation = trim($_POST['operation'] ?? '');
$partName = trim($_POST['part'] ?? '');
$price = (float) ($_POST['price'] ?? 0);
$bundleValues = $_POST['bundle'] ?? [];

if ($cmtId === '' || $operation === '' || $partName === '') {
    echo "<script>alert('CMT, operation, and part name are required.'); window.history.back();</script>";
    exit;
}

$jobOrder = getJobOrderByCmt($conn, $cmtId);
if (!$jobOrder) {
    echo "<script>alert('Job order not found for CMT ID: {$cmtId}'); window.history.back();</script>";
    exit;
}

$allowedBundles = (int) $jobOrder['bundle'];
$providedBundles = count($bundleValues);
if ($providedBundles > $allowedBundles) {
    echo "<script>alert('Error: Number of provided bundles exceeds the allowed number for this job order.'); window.history.back();</script>";
    exit;
}

$bundleTotal = 0;
$normalizedBundles = [];
for ($i = 1; $i <= $allowedBundles; $i++) {
    $value = isset($bundleValues[$i]) ? (int) $bundleValues[$i] : 0;
    if ($value < 0) {
        $value = 0;
    }
    $normalizedBundles[$i] = $value;
    $bundleTotal += $value;
}

if ($bundleTotal > (int) $jobOrder['quantity']) {
    echo "<script>alert('Error: Total bundle quantity exceeds the allowed quantity for this job order.'); window.history.back();</script>";
    exit;
}

$conn->begin_transaction();

try {
    $partStmt = $conn->prepare('INSERT INTO job_order_parts (job_order_id, operation, part_name, price) VALUES (?, ?, ?, ?)');
    $partStmt->bind_param('issd', $jobOrder['id'], $operation, $partName, $price);
    $partStmt->execute();
    $partId = $conn->insert_id;
    $partStmt->close();

    $bundleStmt = $conn->prepare('INSERT INTO job_order_part_bundles (part_id, bundle_number, max_quantity) VALUES (?, ?, ?)');
    foreach ($normalizedBundles as $bundleNumber => $maxQuantity) {
        $bundleStmt->bind_param('iii', $partId, $bundleNumber, $maxQuantity);
        $bundleStmt->execute();
    }
    $bundleStmt->close();

    $opPriceStmt = $conn->prepare('INSERT INTO operation_prices (operation, price) VALUES (?, ?) ON DUPLICATE KEY UPDATE price = VALUES(price)');
    $opPriceStmt->bind_param('sd', $operation, $price);
    $opPriceStmt->execute();
    $opPriceStmt->close();

    logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'create', 'job_order_part', (int) $partId, 'Added part ' . $partName . ' for ' . $cmtId);
    notifyAdminAndSecretary($conn, 'job_order_part', 'Job Order Part Added', 'Part ' . $partName . ' was added to ' . $cmtId . '.');

    $conn->commit();

    header('Location: ../operation_breakdown.php?cmt=' . urlencode($cmtId) . '&price=' . urlencode((string) $price) . '&bundle=' . urlencode((string) $allowedBundles));
    exit;
} catch (Throwable $exception) {
    $conn->rollback();
    echo "<script>alert('Error adding part: " . htmlspecialchars($exception->getMessage()) . "'); window.history.back();</script>";
    exit;
}
