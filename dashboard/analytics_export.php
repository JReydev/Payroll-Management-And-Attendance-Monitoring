<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');
$type = $_GET['type'] ?? 'operation';

if ($startDate > $endDate) {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-t');
}

$allowedTypes = ['operation', 'employee', 'attendance', 'payroll'];
if (!in_array($type, $allowedTypes, true)) {
    $type = 'operation';
}

if ($type === 'payroll' && $role !== 'admin') {
    die('Access denied.');
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="analytics_' . $type . '_' . $startDate . '_to_' . $endDate . '.csv"');

$output = fopen('php://output', 'w');

switch ($type) {
    case 'operation':
        fputcsv($output, ['Operation', 'Total Quantity']);
        if (tableExists($conn, 'production_tracking')) {
            $stmt = $conn->prepare('SELECT operation, COALESCE(SUM(quantity), 0) AS qty FROM production_tracking WHERE work_date BETWEEN ? AND ? GROUP BY operation ORDER BY qty DESC');
            $stmt->bind_param('ss', $startDate, $endDate);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                fputcsv($output, [$row['operation'], $row['qty']]);
            }
            $stmt->close();
        }
        break;

    case 'employee':
        fputcsv($output, ['Employee', 'Operation', 'Total Quantity', 'Total Salary']);
        if (tableExists($conn, 'production_tracking') && tableExists($conn, 'employees')) {
            $stmt = $conn->prepare('SELECT e.name, e.operation, COALESCE(SUM(pt.quantity), 0) AS qty, COALESCE(SUM(pt.salary), 0) AS salary FROM production_tracking pt INNER JOIN employees e ON e.id = pt.employee_id WHERE pt.work_date BETWEEN ? AND ? GROUP BY e.id, e.name, e.operation ORDER BY qty DESC');
            $stmt->bind_param('ss', $startDate, $endDate);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                fputcsv($output, [$row['name'], $row['operation'], $row['qty'], $row['salary']]);
            }
            $stmt->close();
        }
        break;

    case 'attendance':
        fputcsv($output, ['Date', 'Present Employees']);
        if (tableExists($conn, 'attendance')) {
            $stmt = $conn->prepare('SELECT checkindate, COUNT(DISTINCT serialnumber) AS present_count FROM attendance WHERE checkindate BETWEEN ? AND ? GROUP BY checkindate ORDER BY checkindate ASC');
            $stmt->bind_param('ss', $startDate, $endDate);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                fputcsv($output, [$row['checkindate'], $row['present_count']]);
            }
            $stmt->close();
        }
        break;

    case 'payroll':
        fputcsv($output, ['Run ID', 'Generated At', 'Total Net Payroll']);
        if (tableExists($conn, 'payroll_runs') && tableExists($conn, 'payroll_run_items')) {
            $stmt = $conn->prepare('SELECT pr.id, pr.generated_at, COALESCE(SUM(pri.net_pay), 0) AS total_net FROM payroll_runs pr INNER JOIN payroll_run_items pri ON pri.run_id = pr.id WHERE pr.start_date >= ? AND pr.end_date <= ? GROUP BY pr.id, pr.generated_at ORDER BY pr.id ASC');
            $stmt->bind_param('ss', $startDate, $endDate);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                fputcsv($output, ['Run #' . $row['id'], $row['generated_at'], $row['total_net']]);
            }
            $stmt->close();
        }
        break;
}

fclose($output);
