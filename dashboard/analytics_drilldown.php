<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

$userId = $_SESSION['user_id'] ?? null;
$username = '';
if ($userId) {
    $stmt = $conn->prepare('SELECT username FROM account WHERE account_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result ? $result->fetch_assoc() : null;
    $username = $user['username'] ?? '';
    $stmt->close();
}

$type = $_GET['type'] ?? 'operation';
$label = trim($_GET['label'] ?? '');
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');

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

$headers = [];
$rows = [];
$title = 'Analytics Drilldown';

switch ($type) {
    case 'operation':
        $title = 'Operation Drilldown: ' . ($label !== '' ? $label : 'All Operations');
        $headers = ['Date', 'Employee', 'Part', 'Bundle', 'Quantity', 'Rate', 'Salary'];
        if (tableExists($conn, 'production_tracking') && tableExists($conn, 'employees')) {
            if ($label !== '') {
                $stmt = $conn->prepare('SELECT pt.work_date, e.name, pt.part_name, pt.bundle_number, pt.quantity, pt.rate, pt.salary FROM production_tracking pt INNER JOIN employees e ON e.id = pt.employee_id WHERE pt.work_date BETWEEN ? AND ? AND pt.operation = ? ORDER BY pt.work_date DESC, e.name ASC');
                $stmt->bind_param('sss', $startDate, $endDate, $label);
            } else {
                $stmt = $conn->prepare('SELECT pt.work_date, e.name, pt.part_name, pt.bundle_number, pt.quantity, pt.rate, pt.salary FROM production_tracking pt INNER JOIN employees e ON e.id = pt.employee_id WHERE pt.work_date BETWEEN ? AND ? ORDER BY pt.work_date DESC, e.name ASC');
                $stmt->bind_param('ss', $startDate, $endDate);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $stmt->close();
        }
        break;

    case 'employee':
        $title = 'Employee Drilldown: ' . ($label !== '' ? $label : 'All Employees');
        $headers = ['Date', 'Operation', 'Part', 'Bundle', 'Quantity', 'Rate', 'Salary'];
        if (tableExists($conn, 'production_tracking') && tableExists($conn, 'employees')) {
            if ($label !== '') {
                $stmt = $conn->prepare('SELECT pt.work_date, pt.operation, pt.part_name, pt.bundle_number, pt.quantity, pt.rate, pt.salary FROM production_tracking pt INNER JOIN employees e ON e.id = pt.employee_id WHERE pt.work_date BETWEEN ? AND ? AND e.name = ? ORDER BY pt.work_date DESC');
                $stmt->bind_param('sss', $startDate, $endDate, $label);
            } else {
                $stmt = $conn->prepare('SELECT pt.work_date, pt.operation, pt.part_name, pt.bundle_number, pt.quantity, pt.rate, pt.salary FROM production_tracking pt WHERE pt.work_date BETWEEN ? AND ? ORDER BY pt.work_date DESC');
                $stmt->bind_param('ss', $startDate, $endDate);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $stmt->close();
        }
        break;

    case 'attendance':
        $title = 'Attendance Drilldown: ' . ($label !== '' ? $label : 'Date Range');
        $headers = ['Date', 'Serial Number', 'Name', 'Time In', 'Time Out'];
        if (tableExists($conn, 'attendance')) {
            if ($label !== '') {
                $stmt = $conn->prepare('SELECT checkindate, serialnumber, name, timein, timeout FROM attendance WHERE checkindate = ? ORDER BY timein ASC');
                $stmt->bind_param('s', $label);
            } else {
                $stmt = $conn->prepare('SELECT checkindate, serialnumber, name, timein, timeout FROM attendance WHERE checkindate BETWEEN ? AND ? ORDER BY checkindate DESC, timein ASC');
                $stmt->bind_param('ss', $startDate, $endDate);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $stmt->close();
        }
        break;

    case 'payroll':
        $title = 'Payroll Run Drilldown: ' . ($label !== '' ? $label : 'All Runs');
        $headers = ['Run', 'Employee', 'Quantity', 'Gross Pay', 'Cash Advance', 'Net Pay'];
        if (tableExists($conn, 'payroll_runs') && tableExists($conn, 'payroll_run_items') && tableExists($conn, 'employees')) {
            if ($label !== '' && preg_match('/Run #(\d+)/', $label, $match)) {
                $runId = (int) $match[1];
                $stmt = $conn->prepare('SELECT CONCAT("Run #", pri.run_id) AS run_name, e.name, pri.total_quantity, pri.gross_pay, pri.cash_advance, pri.net_pay FROM payroll_run_items pri INNER JOIN employees e ON e.id = pri.employee_id WHERE pri.run_id = ? ORDER BY e.name ASC');
                $stmt->bind_param('i', $runId);
            } else {
                $stmt = $conn->prepare('SELECT CONCAT("Run #", pri.run_id) AS run_name, e.name, pri.total_quantity, pri.gross_pay, pri.cash_advance, pri.net_pay FROM payroll_run_items pri INNER JOIN payroll_runs pr ON pr.id = pri.run_id INNER JOIN employees e ON e.id = pri.employee_id WHERE pr.start_date >= ? AND pr.end_date <= ? ORDER BY pri.run_id DESC, e.name ASC');
                $stmt->bind_param('ss', $startDate, $endDate);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rows[] = $r;
            }
            $stmt->close();
        }
        break;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <title>Analytics Drilldown</title>
</head>
<body>
<section id="sidebar">
    <a href="#" class="brand"><i class='bx bxs-business'></i><span class="text">JDO Garments</span></a>
    <ul class="side-menu top">
        <li><a href="index.php"><i class='bx bxs-dashboard'></i><span class="text">Dashboard</span></a></li>
        <li><a href="analytics.php"><i class='bx bx-line-chart'></i><span class="text">Analytics</span></a></li>
    </ul>
    <ul class="side-menu">
        <li><a href="../login/logout.php" class="logout"><i class='bx bxs-log-out-circle'></i><span class="text">Logout</span></a></li>
    </ul>
</section>
<section id="content">
    <nav>
        <i class='bx bx-menu'></i>
        <form action="#"><div class="form-input"></div></form>
        <h3><?php echo htmlspecialchars($username); ?></h3>
        <a href="#" class="profile"><img src="user.png"></a>
    </nav>
    <main>
        <div class="head-title">
            <div class="left">
                <h1><?php echo htmlspecialchars($title); ?></h1>
                <ul class="breadcrumb">
                    <li><a href="analytics.php?start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>">Analytics</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Details</a></li>
                </ul>
            </div>
        </div>
        <div class="container">
            <table>
                <thead>
                    <tr>
                        <?php foreach ($headers as $header): ?>
                            <th><?php echo htmlspecialchars($header); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rows)): ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <?php foreach ($row as $value): ?>
                                    <td><?php echo htmlspecialchars((string)$value); ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo count($headers); ?>">No records found for this filter.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</section>
<script src="script.js"></script>
</body>
</html>
