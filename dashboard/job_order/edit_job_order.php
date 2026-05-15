<?php
include '../db/conn.php';
include '../db/checker.php';
include '../db/system_utils.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cmt = $_POST['cmt'];              
    $quantity = $_POST['quantity'];    
    $price = $_POST['price'];           
    $original_bundle = $_POST['bundle']; 
    $id = $_POST['job_order_id'];

    // Update the job_orders table with the new values
    $stmt = $conn->prepare("UPDATE job_orders SET cmt = ?, quantity = ?, price = ?, bundle = ? WHERE id = ?");
    $stmt->bind_param("sddii", $cmt, $quantity, $price, $original_bundle, $id);

    if ($stmt->execute()) {
        logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'update', 'job_order', (int) $id, 'Updated job order ' . $cmt);
        notifyAdminAndSecretary($conn, 'job_order', 'Job Order Updated', 'Job order ' . $cmt . ' was updated.');

        // Redirect back to the job order page
        header("Location: ../job_order.php");
        exit();
    } else {
        echo "Error: " . $stmt->error;
    }

    $stmt->close();
}
$conn->close();
?>
