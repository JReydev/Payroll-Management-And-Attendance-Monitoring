<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

if ($role !== 'admin') {
    echo "<script>alert('Access denied!'); window.location.href='index.php';</script>";
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employeeId = (int) ($_POST['employee_id'] ?? 0);
    $amount = (float) ($_POST['amount'] ?? 0);
    $date = $_POST['date'] ?? date('Y-m-d');
    $reason = trim($_POST['reason'] ?? '');

    $stmt = $conn->prepare('INSERT INTO cash_advance (employee_id, amount, date, reason) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('idss', $employeeId, $amount, $date, $reason);

    if ($stmt->execute()) {
        $cashAdvanceId = (int) $conn->insert_id;
        logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'create', 'cash_advance', $cashAdvanceId, 'Added cash advance for employee #' . $employeeId);
        notifyAdminAndSecretary($conn, 'cash_advance', 'Cash Advance Added', 'A cash advance was added for employee #' . $employeeId . ' amounting to ₱' . number_format($amount, 2) . '.');
        header('Location: payroll.php');
        exit();
    }

    echo 'Error: ' . $stmt->error;
    $stmt->close();

}
?>
