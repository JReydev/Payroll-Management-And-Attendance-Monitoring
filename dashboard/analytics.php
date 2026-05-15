<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

$userId = $_SESSION['user_id'] ?? null;
$isAdmin = ($role ?? 'guest') === 'admin';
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

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');
if ($startDate > $endDate) {
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-t');
}

$summary = [
    'total_pieces' => 0,
    'total_net_pay' => 0,
    'avg_rate' => 0,
    'pending_leaves' => 0,
];

$operationLabels = [];
$operationValues = [];
$employeeLabels = [];
$employeeValues = [];
$attendanceLabels = [];
$attendanceValues = [];
$payrollTrendLabels = [];
$payrollTrendValues = [];

if (tableExists($conn, 'production_tracking')) {
    $stmt = $conn->prepare('SELECT COALESCE(SUM(quantity), 0) AS total_pieces, COALESCE(AVG(rate), 0) AS avg_rate FROM production_tracking WHERE work_date BETWEEN ? AND ?');
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    if ($row) {
        $summary['total_pieces'] = (int) $row['total_pieces'];
        $summary['avg_rate'] = (float) $row['avg_rate'];
    }
    $stmt->close();

    $stmt = $conn->prepare('SELECT operation, COALESCE(SUM(quantity), 0) AS qty FROM production_tracking WHERE work_date BETWEEN ? AND ? GROUP BY operation ORDER BY qty DESC LIMIT 10');
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $operationLabels[] = $row['operation'];
        $operationValues[] = (int) $row['qty'];
    }
    $stmt->close();

    $stmt = $conn->prepare('SELECT e.name, COALESCE(SUM(pt.quantity), 0) AS qty FROM production_tracking pt INNER JOIN employees e ON e.id = pt.employee_id WHERE pt.work_date BETWEEN ? AND ? GROUP BY e.id, e.name ORDER BY qty DESC LIMIT 10');
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $employeeLabels[] = $row['name'];
        $employeeValues[] = (int) $row['qty'];
    }
    $stmt->close();
}

if (tableExists($conn, 'leave_requests')) {
    $stmt = $conn->prepare("SELECT COUNT(*) AS pending_total FROM leave_requests WHERE status = 'pending' AND start_date <= ? AND end_date >= ?");
    $stmt->bind_param('ss', $endDate, $startDate);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $summary['pending_leaves'] = (int) ($row['pending_total'] ?? 0);
    $stmt->close();
}

if (tableExists($conn, 'attendance')) {
    $stmt = $conn->prepare('SELECT checkindate, COUNT(DISTINCT serialnumber) AS present_count FROM attendance WHERE checkindate BETWEEN ? AND ? GROUP BY checkindate ORDER BY checkindate ASC');
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $attendanceLabels[] = $row['checkindate'];
        $attendanceValues[] = (int) $row['present_count'];
    }
    $stmt->close();
}

if (tableExists($conn, 'payroll_runs') && tableExists($conn, 'payroll_run_items')) {
    $stmt = $conn->prepare('SELECT pr.id, pr.generated_at, COALESCE(SUM(pri.net_pay), 0) AS total_net FROM payroll_runs pr INNER JOIN payroll_run_items pri ON pri.run_id = pr.id WHERE pr.start_date >= ? AND pr.end_date <= ? GROUP BY pr.id, pr.generated_at ORDER BY pr.id ASC');
    $stmt->bind_param('ss', $startDate, $endDate);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $payrollTrendLabels[] = 'Run #' . $row['id'];
        $payrollTrendValues[] = (float) $row['total_net'];
        $summary['total_net_pay'] += (float) $row['total_net'];
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="mdbtcr.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <title>Analytics - JDO</title>
    <style>
        .analytics-toolbar {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }

        .analytics-toolbar .btn-secondary {
            display: inline-flex;
            align-items: center;
            padding: 9px 12px;
            border-radius: 10px;
            border: 1px solid #c7d9f5;
            background: #eef5ff;
            color: #1e4d88;
            text-decoration: none;
            font-weight: 700;
            font-size: 13px;
        }

        .analytics-toolbar .btn-secondary:hover {
            background: #e2eeff;
        }

        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }

        .metric-card {
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 14px;
            padding: 14px;
            box-shadow: 0 8px 16px rgba(16, 31, 58, 0.06);
        }

        .metric-card h4 {
            margin: 0;
            color: #5a6c89;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
        }

        .metric-card p {
            margin-top: 8px;
            font-size: 28px;
            font-weight: 800;
            color: #16284a;
            line-height: 1;
        }

        .chart-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 14px;
        }

        .chart-card {
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 14px;
            padding: 14px;
            box-shadow: 0 8px 16px rgba(16, 31, 58, 0.06);
        }

        .chart-card h3 {
            margin-bottom: 10px;
            font-size: 17px;
            color: #18335f;
            font-family: 'Space Grotesk', sans-serif;
        }

        .chart-card small {
            display: block;
            margin-top: -4px;
            margin-bottom: 8px;
            color: #5e7499;
            font-size: 12px;
        }
    </style>
</head>
<body>
<section id="sidebar">
    <a href="#" class="brand">
        <i class='bx bxs-business'></i>
        <span class="text">JDO Garments</span>
    </a>
    <ul class="side-menu top">
        <li><a href="index.php"><i class='bx bxs-dashboard'></i><span class="text">Dashboard</span></a></li>
        <li><a href="attendance.php"><i class='bx bx-calendar'></i><span class="text">Attendance</span></a></li>
        <li><a href="employees.php"><i class='bx bx-group'></i><span class="text">Employees</span></a></li>
        <li><a href="payroll.php"><i class='bx bx-money'></i><span class="text">Payroll</span></a></li>
        <li><a href="report.php"><i class='bx bx-file'></i><span class="text">Report</span></a></li>
        <li><a href="job_order.php"><i class='bx bx-briefcase-alt'></i><span class="text">Job Order</span></a></li>
        <li class="active"><a href="analytics.php"><i class='bx bx-line-chart'></i><span class="text">Analytics</span></a></li>
        <li><a href="notifications.php"><i class='bx bx-bell'></i><span class="text">Notifications</span></a></li>
        <li><a href="leave_requests.php"><i class='bx bx-calendar-heart'></i><span class="text">Leave Requests</span></a></li>
        <li><a href="activity_logs.php"><i class='bx bx-history'></i><span class="text">Activity Logs</span></a></li>
    </ul>
    <ul class="side-menu">
        <li><a href="settings.php"><i class='bx bxs-cog'></i><span class="text">Settings</span></a></li>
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
                <h1>Analytics & Performance</h1>
                <ul class="breadcrumb">
                    <li><a href="#">Analytics</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Overview</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <form method="GET" class="analytics-toolbar">
                <label for="start_date">Start Date:</label>
                <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>" required>
                <label for="end_date">End Date:</label>
                <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>" required>
                <button type="submit">Apply</button>
                <a class="btn-secondary" href="analytics_export.php?type=operation&start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>">Export Operations</a>
                <a class="btn-secondary" href="analytics_export.php?type=employee&start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>">Export Employees</a>
                <a class="btn-secondary" href="analytics_export.php?type=attendance&start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>">Export Attendance</a>
                <?php if ($isAdmin): ?>
                    <a class="btn-secondary" href="analytics_export.php?type=payroll&start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>">Export Payroll</a>
                <?php endif; ?>
            </form>

            <div class="analytics-grid">
                <div class="metric-card">
                    <h4>Total Pieces</h4>
                    <p><?php echo number_format($summary['total_pieces']); ?></p>
                </div>
                <?php if ($isAdmin): ?>
                    <div class="metric-card">
                        <h4>Total Net Payroll</h4>
                        <p>₱<?php echo number_format($summary['total_net_pay'], 2); ?></p>
                    </div>
                <?php endif; ?>
                <div class="metric-card">
                    <h4>Average Rate</h4>
                    <p>₱<?php echo number_format($summary['avg_rate'], 2); ?></p>
                </div>
                <div class="metric-card">
                    <h4>Pending Leaves</h4>
                    <p><?php echo number_format($summary['pending_leaves']); ?></p>
                </div>
            </div>

            <div class="chart-grid">
                <div class="chart-card">
                    <h3>Operation Productivity</h3>
                    <small>Click a bar to view detailed records.</small>
                    <canvas id="operationChart" height="180"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Top Employees by Output</h3>
                    <small>Click a bar to view detailed records.</small>
                    <canvas id="employeeChart" height="180"></canvas>
                </div>
                <div class="chart-card">
                    <h3>Attendance Trend</h3>
                    <small>Click a point to view attendance entries for that date.</small>
                    <canvas id="attendanceChart" height="180"></canvas>
                </div>
                <?php if ($isAdmin): ?>
                    <div class="chart-card">
                        <h3>Payroll Run Trend</h3>
                        <small>Click a point to view run breakdown.</small>
                        <canvas id="payrollChart" height="180"></canvas>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</section>

<script src="script.js"></script>
<script>
    const analyticsStartDate = <?php echo json_encode($startDate); ?>;
    const analyticsEndDate = <?php echo json_encode($endDate); ?>;

    function goToDrilldown(type, label) {
        const params = new URLSearchParams({
            type,
            label,
            start_date: analyticsStartDate,
            end_date: analyticsEndDate
        });
        window.location.href = `analytics_drilldown.php?${params.toString()}`;
    }

    const operationCtx = document.getElementById('operationChart');
    if (operationCtx) {
        new Chart(operationCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($operationLabels); ?>,
                datasets: [{
                    label: 'Pieces',
                    data: <?php echo json_encode($operationValues); ?>,
                    backgroundColor: '#2b83ea'
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                onClick: (event, elements) => {
                    if (!elements.length) {
                        return;
                    }
                    const index = elements[0].index;
                    const label = <?php echo json_encode($operationLabels); ?>[index] || '';
                    goToDrilldown('operation', label);
                }
            }
        });
    }

    const employeeCtx = document.getElementById('employeeChart');
    if (employeeCtx) {
        new Chart(employeeCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($employeeLabels); ?>,
                datasets: [{
                    label: 'Pieces',
                    data: <?php echo json_encode($employeeValues); ?>,
                    backgroundColor: '#39b07d'
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                onClick: (event, elements) => {
                    if (!elements.length) {
                        return;
                    }
                    const index = elements[0].index;
                    const label = <?php echo json_encode($employeeLabels); ?>[index] || '';
                    goToDrilldown('employee', label);
                }
            }
        });
    }

    const attendanceCtx = document.getElementById('attendanceChart');
    if (attendanceCtx) {
        new Chart(attendanceCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($attendanceLabels); ?>,
                datasets: [{
                    label: 'Present Employees',
                    data: <?php echo json_encode($attendanceValues); ?>,
                    borderColor: '#f1992b',
                    backgroundColor: 'rgba(241,153,43,.16)',
                    fill: true,
                    tension: .35
                }]
            },
            options: {
                responsive: true,
                onClick: (event, elements) => {
                    if (!elements.length) {
                        return;
                    }
                    const index = elements[0].index;
                    const label = <?php echo json_encode($attendanceLabels); ?>[index] || '';
                    goToDrilldown('attendance', label);
                }
            }
        });
    }

    const payrollCtx = document.getElementById('payrollChart');
    if (payrollCtx) {
        new Chart(payrollCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($payrollTrendLabels); ?>,
                datasets: [{
                    label: 'Net Payroll',
                    data: <?php echo json_encode($payrollTrendValues); ?>,
                    borderColor: '#7d59d6',
                    backgroundColor: 'rgba(125,89,214,.12)',
                    fill: true,
                    tension: .3
                }]
            },
            options: {
                responsive: true,
                onClick: (event, elements) => {
                    if (!elements.length) {
                        return;
                    }
                    const index = elements[0].index;
                    const label = <?php echo json_encode($payrollTrendLabels); ?>[index] || '';
                    goToDrilldown('payroll', label);
                }
            }
        });
    }
</script>
</body>
</html>
