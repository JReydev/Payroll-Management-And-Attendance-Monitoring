<?php
include 'db/conn.php';
include 'db/system_utils.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $day = $_POST['day'];
    $employee_id = $_POST['employee_id'];
    $cmt = $_POST['cmt'];
    $part = $_POST['part'];
    $bundle = $_POST['bundle'];
    $quantity = $_POST['quantity'];
    $price = $_POST['price'];
    $operation = $_POST['operation'] ?? '';

    // Calculate salary for the day
    $salary = $quantity * $price;

    // Save the report to the database
    $sql = "INSERT INTO report (employee_id, day, cmt, part, bundle, quantity, price, salary) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("issssidd", $employee_id, $day, $cmt, $part, $bundle, $quantity, $price, $salary);
    $stmt->execute();

    $jobOrder = getJobOrderByCmt($conn, $cmt);
    if ($jobOrder) {
        if (!tableExists($conn, 'production_tracking')) {
            header("Location: report.php");
            exit();
        }

        $resolvedOperation = $operation;
        if ($resolvedOperation === '') {
            $partStmt = $conn->prepare('SELECT operation FROM job_order_parts WHERE job_order_id = ? AND part_name = ? LIMIT 1');
            $partStmt->bind_param('is', $jobOrder['id'], $part);
            $partStmt->execute();
            $partResult = $partStmt->get_result();
            if ($partRow = $partResult ? $partResult->fetch_assoc() : null) {
                $resolvedOperation = $partRow['operation'];
            }
            $partStmt->close();
        }

        $productionStmt = $conn->prepare('INSERT INTO production_tracking (employee_id, job_order_id, operation, part_name, bundle_number, quantity, rate, salary, work_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $bundleNumber = (int) $bundle;
        $workDate = $day === '' ? date('Y-m-d') : date('Y-m-d');
        $productionStmt->bind_param('iissiidds', $employee_id, $jobOrder['id'], $resolvedOperation, $part, $bundleNumber, $quantity, $price, $salary, $workDate);
        $productionStmt->execute();
        $productionStmt->close();

        logActivity($conn, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, 'create', 'production_tracking', (int) $conn->insert_id, 'Saved production report for CMT ' . $cmt);
        notifyAdminAndSecretary($conn, 'production', 'Production Recorded', 'Production was recorded for CMT ' . $cmt . ' on ' . $day . '.');
    }

    // Redirect back to the report page
    header("Location: report.php");
    exit();
}
?>