<?php
include '../../db/conn.php';
include '../../db/checker.php';
include '../../db/system_utils.php';

if (isset($_GET['Id']) && !empty($_GET['Id']) && isset($_GET['CMT_id']) && !empty($_GET['CMT_id'])) {
    $partId = (int) $_GET['Id'];
    $cmtId = trim($_GET['CMT_id']);
    $jobOrder = getJobOrderByCmt($conn, $cmtId);

    if (!$jobOrder) {
        echo 'Job order not found.';
        exit;
    }

    $stmt = $conn->prepare('DELETE FROM job_order_parts WHERE id = ? AND job_order_id = ?');
    $stmt->bind_param('ii', $partId, $jobOrder['id']);

    if ($stmt->execute()) {
        logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'delete', 'job_order_part', $partId, 'Deleted part from ' . $cmtId);
        notifyAdminAndSecretary($conn, 'job_order_part', 'Job Order Part Deleted', 'A part was deleted from ' . $cmtId . '.');
        echo 'Part deleted successfully!';
    } else {
        echo 'Error deleting part: ' . $stmt->error;
    }

    $stmt->close();
    $conn->close();
    exit;
}

echo 'Invalid part ID or CMT ID.';
