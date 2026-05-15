<?php
include '../../db/conn.php';
include '../../db/checker.php';
include '../../db/system_utils.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo "<script>alert('Invalid request method. Please submit the form via POST.'); window.history.back();</script>";
    exit;
}

$cmtId = trim($_POST['CMT_Id'] ?? $_POST['CMT_id'] ?? '');
$operation = trim($_POST['operation'] ?? '');
$partName = trim($_POST['part'] ?? '');
$price = (float) ($_POST['price'] ?? 0);
$partId = (int) ($_POST['part_id'] ?? 0);
$bundleValues = $_POST['bundle'] ?? [];

if ($cmtId === '' || $partId <= 0) {
    echo "<script>alert('Part ID and CMT ID are required.'); window.history.back();</script>";
    exit;
}

$jobOrder = getJobOrderByCmt($conn, $cmtId);
if (!$jobOrder) {
    echo "<script>alert('Job order not found for CMT ID: {$cmtId}'); window.history.back();</script>";
    exit;
}

$allowedBundles = (int) $jobOrder['bundle'];
$normalizedBundles = [];
$bundleTotal = 0;
for ($i = 1; $i <= $allowedBundles; $i++) {
    $value = isset($bundleValues[$i - 1]) ? (int) $bundleValues[$i - 1] : (isset($bundleValues[$i]) ? (int) $bundleValues[$i] : 0);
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
    $updateStmt = $conn->prepare('UPDATE job_order_parts SET operation = ?, part_name = ?, price = ? WHERE id = ? AND job_order_id = ?');
    $updateStmt->bind_param('ssdii', $operation, $partName, $price, $partId, $jobOrder['id']);
    $updateStmt->execute();
    $updateStmt->close();

    $conn->query('DELETE FROM job_order_part_bundles WHERE part_id = ' . (int) $partId);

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

    logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'update', 'job_order_part', $partId, 'Updated part ' . $partName . ' for ' . $cmtId);
    notifyAdminAndSecretary($conn, 'job_order_part', 'Job Order Part Updated', 'Part ' . $partName . ' was updated for ' . $cmtId . '.');

    $conn->commit();

    echo "<script>alert('Part updated successfully!'); window.location.href = '../operation_breakdown.php?cmt=" . urlencode($cmtId) . "&price=" . urlencode((string) $price) . "&bundle=" . urlencode((string) $allowedBundles) . "';</script>";
    exit;
} catch (Throwable $exception) {
    $conn->rollback();
    echo "<script>alert('Error updating part: " . htmlspecialchars($exception->getMessage()) . "'); window.history.back();</script>";
    exit;
}
