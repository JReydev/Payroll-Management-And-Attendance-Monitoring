<?php
include '../db/conn.php';
include '../db/checker.php';
include '../db/system_utils.php';

// Check if the ID is set in the query string
if (isset($_GET['id'])) {
    $id = $_GET['id'];

    $cmtQuery = $conn->prepare("SELECT cmt FROM job_orders WHERE id = ?");
    $cmtQuery->bind_param("i", $id);
    $cmtQuery->execute();
    $cmtQuery->bind_result($cmt);
    $cmtQuery->fetch();
    $cmtQuery->close();

    $deleteQuery = $conn->prepare("DELETE FROM job_orders WHERE id = ?");
    $deleteQuery->bind_param("i", $id);

    if ($deleteQuery->execute()) {
        logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'delete', 'job_order', (int) $id, 'Deleted job order ' . $cmt);
        notifyAdminAndSecretary($conn, 'job_order', 'Job Order Deleted', 'Job order ' . $cmt . ' was deleted.');
        header("Location: ../job_order.php?message=Job order deleted successfully.");
        exit;
    } else {
        echo "Error deleting job order.";
    }

    $deleteQuery->close();
} else {
    echo "No job order ID provided.";
}

$conn->close();
?>
