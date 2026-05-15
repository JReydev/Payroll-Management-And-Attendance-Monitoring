<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

if ($role !== 'admin') {
    echo "<script>alert('Access denied!'); window.location.href='index.php';</script>";
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: payroll.php');
    exit();
}

$startDate = $_POST['start_date'] ?? '';
$endDate = $_POST['end_date'] ?? '';

if ($startDate === '' || $endDate === '' || $startDate > $endDate) {
    echo "<script>alert('Invalid payroll date range.'); window.location.href='payroll.php';</script>";
    exit();
}

$conn->query("CREATE TABLE IF NOT EXISTS payroll_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'generated',
    generated_by INT NULL,
    generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS payroll_run_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    run_id INT NOT NULL,
    employee_id INT NOT NULL,
    total_quantity INT NOT NULL DEFAULT 0,
    gross_pay DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    cash_advance DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    rate_per_unit DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    attendance_days INT NOT NULL DEFAULT 0,
    leave_days INT NOT NULL DEFAULT 0,
    absent_days INT NOT NULL DEFAULT 0,
    net_pay DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (run_id),
    INDEX (employee_id)
)");

$conn->begin_transaction();

try {
    $generatedBy = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $runStmt = $conn->prepare('INSERT INTO payroll_runs (start_date, end_date, status, generated_by) VALUES (?, ?, "generated", ?)');
    $runStmt->bind_param('ssi', $startDate, $endDate, $generatedBy);
    $runStmt->execute();
    $runId = (int) $conn->insert_id;
    $runStmt->close();

    $employeeRows = [];
    $employeeResult = $conn->query('SELECT id, serialnumber FROM employees ORDER BY id ASC');
    while ($row = $employeeResult->fetch_assoc()) {
        $employeeRows[] = $row;
    }

    $workdays = 0;
    $cursor = new DateTime($startDate);
    $end = new DateTime($endDate);
    while ($cursor <= $end) {
        $weekday = (int) $cursor->format('N');
        if ($weekday <= 6) {
            $workdays++;
        }
        $cursor->modify('+1 day');
    }

    $insertItem = $conn->prepare('INSERT INTO payroll_run_items (run_id, employee_id, total_quantity, gross_pay, cash_advance, rate_per_unit, attendance_days, leave_days, absent_days, net_pay) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

    foreach ($employeeRows as $employee) {
        $employeeId = (int) $employee['id'];
        $serialNumber = (int) $employee['serialnumber'];

        $totalQuantity = 0;
        $grossPay = 0.0;

        if (tableExists($conn, 'production_tracking')) {
            $stmt = $conn->prepare('SELECT COALESCE(SUM(quantity), 0) AS total_quantity, COALESCE(SUM(salary), 0) AS gross_pay FROM production_tracking WHERE employee_id = ? AND work_date BETWEEN ? AND ?');
            $stmt->bind_param('iss', $employeeId, $startDate, $endDate);
        } else {
            $stmt = $conn->prepare('SELECT COALESCE(SUM(quantity), 0) AS total_quantity, COALESCE(SUM(salary), 0) AS gross_pay FROM report WHERE employee_id = ? AND date BETWEEN ? AND ?');
            $stmt->bind_param('iss', $employeeId, $startDate, $endDate);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        if ($row) {
            $totalQuantity = (int) $row['total_quantity'];
            $grossPay = (float) $row['gross_pay'];
        }
        $stmt->close();

        $caStmt = $conn->prepare('SELECT COALESCE(SUM(amount), 0) AS total FROM cash_advance WHERE employee_id = ? AND date BETWEEN ? AND ?');
        $caStmt->bind_param('iss', $employeeId, $startDate, $endDate);
        $caStmt->execute();
        $caRes = $caStmt->get_result();
        $cashAdvance = (float) (($caRes ? $caRes->fetch_assoc()['total'] : 0) ?? 0);
        $caStmt->close();

        $attendanceStmt = $conn->prepare('SELECT COUNT(DISTINCT checkindate) AS days_present FROM attendance WHERE checkindate BETWEEN ? AND ? AND (employee_id = ? OR serialnumber = ?)');
        $attendanceStmt->bind_param('ssii', $startDate, $endDate, $employeeId, $serialNumber);
        $attendanceStmt->execute();
        $attendanceRes = $attendanceStmt->get_result();
        $attendanceDays = (int) (($attendanceRes ? $attendanceRes->fetch_assoc()['days_present'] : 0) ?? 0);
        $attendanceStmt->close();

        $leaveDays = 0;
        if (tableExists($conn, 'leave_requests')) {
            $leaveStmt = $conn->prepare("SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'approved' AND start_date <= ? AND end_date >= ?");
            $leaveStmt->bind_param('iss', $employeeId, $endDate, $startDate);
            $leaveStmt->execute();
            $leaveRes = $leaveStmt->get_result();
            while ($leaveRow = $leaveRes->fetch_assoc()) {
                $overlapStart = max($startDate, $leaveRow['start_date']);
                $overlapEnd = min($endDate, $leaveRow['end_date']);
                $days = (int) ((strtotime($overlapEnd) - strtotime($overlapStart)) / 86400) + 1;
                if ($days > 0) {
                    $leaveDays += $days;
                }
            }
            $leaveStmt->close();
        }

        $absentDays = max($workdays - ($attendanceDays + $leaveDays), 0);
        $ratePerUnit = $totalQuantity > 0 ? round($grossPay / $totalQuantity, 2) : 0.0;
        $netPay = $grossPay - $cashAdvance;

        $insertItem->bind_param('iiidddiiid', $runId, $employeeId, $totalQuantity, $grossPay, $cashAdvance, $ratePerUnit, $attendanceDays, $leaveDays, $absentDays, $netPay);
        $insertItem->execute();
    }

    $insertItem->close();

    $conn->query("DELETE FROM payroll WHERE period_start_date = '{$conn->real_escape_string($startDate)}' AND period_end_date = '{$conn->real_escape_string($endDate)}'");

    $rollupStmt = $conn->prepare('INSERT INTO payroll (employee_id, total_quantity, gross_pay, period_start_date, period_end_date) SELECT employee_id, SUM(total_quantity), SUM(gross_pay), ?, ? FROM payroll_run_items WHERE run_id = ? GROUP BY employee_id');
    $rollupStmt->bind_param('ssi', $startDate, $endDate, $runId);
    $rollupStmt->execute();
    $rollupStmt->close();

    logActivity($conn, $generatedBy, 'generate', 'payroll_run', $runId, 'Generated payroll run for ' . $startDate . ' to ' . $endDate);
    notifyAdminAndSecretary($conn, 'payroll', 'Payroll Generated', 'Payroll run #' . $runId . ' generated for ' . $startDate . ' to ' . $endDate . '.');

    $conn->commit();
    header('Location: payroll.php?run_id=' . $runId . '&start_date=' . urlencode($startDate) . '&end_date=' . urlencode($endDate));
    exit();
} catch (Throwable $exception) {
    $conn->rollback();
    echo "<script>alert('Payroll generation failed: " . htmlspecialchars($exception->getMessage()) . "'); window.location.href='payroll.php';</script>";
    exit();
}
