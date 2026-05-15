<?php
session_start();
include '../db/conn.php';
include '../db/checker.php';
include '../db/system_utils.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $cmt = $_POST['cmt'];
    $quantity = $_POST['quantity'];
    $price = 0;
    $bundle = $_POST['bundle'];

    // Insert into job_orders table
    $stmt = $conn->prepare("INSERT INTO job_orders (cmt, quantity, price, bundle) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("sddi", $cmt, $quantity, $price, $bundle);

    if ($stmt->execute()) {
        logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'create', 'job_order', (int) $conn->insert_id, 'Created job order ' . $cmt);
        notifyAdminAndSecretary($conn, 'job_order', 'Job Order Created', 'New job order ' . $cmt . ' has been created.');

        header("Location: ../job_order.php");
        exit();
    } else {
        echo "Error inserting into job_orders: " . $stmt->error;
    }

    $stmt->close();
}
$conn->close();
?>
