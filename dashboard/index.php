<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

// Fetch logged-in user's name
$user_id = $_SESSION['user_id'];
$query = "SELECT full_name , username FROM account WHERE account_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$fullName = $user['full_name'];
$username = $user['username'];
$firstName = explode(' ', $fullName)[0]; // Extract first name

// Fetch employee statistics
$totalEmployees = $conn->query("SELECT COUNT(*) AS total FROM employees")->fetch_assoc()['total'];

// For On Time
$onTimeCount = $conn->query("SELECT COUNT(*) AS total FROM attendance WHERE timein <= '08:00:00' AND checkindate = CURDATE()")
    ->fetch_assoc()['total'];

// For Late
$lateCount = $conn->query("SELECT COUNT(*) AS total FROM attendance WHERE timein > '08:00:00' AND checkindate = CURDATE()")
    ->fetch_assoc()['total'];

// For Half Day (morning)
$halfDayCount = $conn->query("SELECT COUNT(*) AS total FROM attendance WHERE timein > '08:00:00' AND timeout <= '12:00:00' AND checkindate = CURDATE()")
    ->fetch_assoc()['total'];

// For "Too early" (entries before 6 AM)
$tooEarlyCount = $conn->query("SELECT COUNT(*) AS total FROM attendance WHERE timein < '06:00:00' AND checkindate = CURDATE()")
    ->fetch_assoc()['total'];

// For "Too much work" (timeouts after 8 PM)
$tooMuchWorkCount = $conn->query("SELECT COUNT(*) AS total FROM attendance WHERE timeout >= '20:00:00' AND checkindate = CURDATE()")
    ->fetch_assoc()['total'];

// Employees not present
$notPresentCount = $totalEmployees - ($onTimeCount + $lateCount + $halfDayCount + $tooEarlyCount + $tooMuchWorkCount);

$productionStats = getProductionDashboardStats($conn);

$productionTrendLabels = [];
$productionTrendValues = [];
$topOperationsLabels = [];
$topOperationsValues = [];

if (tableExists($conn, 'production_tracking')) {
	$trendResult = $conn->query("SELECT work_date, COALESCE(SUM(salary), 0) AS total_salary FROM production_tracking WHERE work_date BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND CURDATE() GROUP BY work_date ORDER BY work_date ASC");
	if ($trendResult) {
		while ($row = $trendResult->fetch_assoc()) {
			$productionTrendLabels[] = $row['work_date'];
			$productionTrendValues[] = (float) $row['total_salary'];
		}
	}

	$operationResult = $conn->query("SELECT operation, COALESCE(SUM(quantity), 0) AS total_quantity FROM production_tracking GROUP BY operation ORDER BY total_quantity DESC LIMIT 5");
	if ($operationResult) {
		while ($row = $operationResult->fetch_assoc()) {
			$topOperationsLabels[] = $row['operation'];
			$topOperationsValues[] = (int) $row['total_quantity'];
		}
	}
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
	<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <title>JDO Dashboard</title>
    <style>
        .greeting-box {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0px 4px 6px rgba(0, 0, 0, 0.1);
			margin-top: 20px;
            margin-bottom: 20px;
            text-align: left;
        }
        .greeting-box h2 {
            color: #333;
            font-size: 24px;
        }
		.analytics-grid {
			display: grid;
			grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
			gap: 20px;
			margin-top: 20px;
		}
		.analytics-card {
			background: #fff;
			border-radius: 14px;
			padding: 16px;
			box-shadow: 0 8px 20px rgba(18, 27, 50, 0.08);
		}
		.analytics-card h3 {
			margin-bottom: 10px;
			color: #20315a;
		}
    </style>
</head>
<body>
	<!-- SIDEBAR -->
	<section id="sidebar">
		<a href="#" class="brand">
			<i class='bx bxs-business'></i>
			<span class="text">JDO Garments</span>
		</a>
		<ul class="side-menu top">
			<li class="active">
				<a href="index.php">
					<i class='bx bxs-dashboard' ></i>
					<span class="text">Dashboard</span>
				</a>
			</li>
			<li>
				<a href="attendance.php">
					<i class='bx bx-calendar'></i>
					<span class="text">Attendance</span>
				</a>
			</li>
			<li>
				<a href="employees.php">
					<i class='bx bx-group'></i>
					<span class="text">Employees</span>
				</a>
			</li>
			<li>
				<a href="payroll.php">
					<i class='bx bx-money'></i>
					<span class="text">Payroll</span>
				</a>
			</li>
			<li>
				<a href="report.php">
					<i class='bx bx-file'></i>
					<span class="text">Report</span>
				</a>
			</li>
			<li>
				<a href="job_order.php">
					<i class='bx bx-briefcase-alt'></i>
					<span class="text">Job Order</span>
				</a>
			</li>
		</ul>
		<ul class="side-menu">
			<li>
				<a href="settings.php">
					<i class='bx bxs-cog' ></i>
					<span class="text">Settings</span>
				</a>
			</li>
			<li>
				<a href="../login/logout.php" class="logout">
					<i class='bx bxs-log-out-circle' ></i>
					
					<span class="text">Logout</span>
				</a>
			</li>
		</ul>
	</section>
	<!-- SIDEBAR -->
    <section id="content">
		<!-- NAVBAR -->
		<nav>
			<i class='bx bx-menu' ></i>
			<form action="#">
				<div class="form-input">
					<!--<input type="search" placeholder="Search...">
                    <button type="submit" class="search-btn"><i class='bx bx-search'></i></button>-->
				</div>
			</form>
			<h3><?php echo $username; ?></h3>
			<a href="#" class="profile">
				<img src="user.png">
			</a>
		</nav>
		<!-- NAVBAR -->

        <main>
			<div class="head-title">
				<div class="left">
					<h1>Dashboard</h1>
					<ul class="breadcrumb">
						<li>
							<a href="#">Dashboard</a>
						</li>
						<li><i class='bx bx-chevron-right' ></i></li>
						<li>
							<a class="active" href="#">Home</a>
						</li>
					</ul>
				</div>
				
			</div>
            <div class="greeting-box">
                <h2>Welcome, <strong><?php echo $firstName; ?></strong>!</h2>
            </div>
            <ul class="box-info">
                <li>
                    <i class='bx bx-group'></i>
                    <span class="text">
                        <h3><?php echo $totalEmployees; ?></h3>
                        <a href="employees.php">Total Employees</a>
                    </span>
                </li>
				<li>
					<i class='bx bx-package'></i>
					<span class="text">
						<h3><?php echo $productionStats['total_pieces']; ?></h3>
						<a href="report.php">Pieces Tracked</a>
					</span>
				</li>
				<li>
					<i class='bx bx-wallet'></i>
					<span class="text">
						<h3>₱<?php echo number_format($productionStats['gross_pay'], 2); ?></h3>
						<a href="payroll.php">Gross Production Pay</a>
					</span>
				</li>
                <li>
                    <i class='bx bxs-time-five'></i>
                    <span class="text">
                        <h3><?php echo $onTimeCount; ?></h3>
                        <a href="attendance_view.php?filter=on-time">On Time Today</a>
                    </span>
                </li>
                <li>
                    <i class='bx bxs-timer'></i>
                    <span class="text">
                        <h3><?php echo $lateCount; ?></h3>
                        <a href="attendance_view.php?filter=late">Late Today</a>
                    </span>
                </li>
            </ul>
            <ul class="box-info">
				<li>
					<i class='bx bx-time'></i>
					<span class="text">
						<h3><?php echo $halfDayCount; ?></h3>
						<a href="attendance_view.php?filter=half-day">Half Day</a>
					</span>
				</li>
                <li>
                    <i class='bx bx-user-x'></i>
                    <span class="text">
                        <h3><?php echo $notPresentCount; ?></h3>
                        <a href="attendance_view.php?filter=not-present">Not Present</a>
                    </span>
                </li>
            </ul>
			<div class="analytics-grid">
				<div class="analytics-card">
					<h3>Production Trend</h3>
					<canvas id="productionTrendChart" height="180"></canvas>
				</div>
				<div class="analytics-card">
					<h3>Top Operations</h3>
					<canvas id="operationChart" height="180"></canvas>
				</div>
			</div>

			<div class="analytics-grid" style="margin-top: 18px;">
				<div class="analytics-card">
					<h3>System Management</h3>
					<p style="margin-bottom: 12px; color: #5a6780;">Shortcuts to the new management modules.</p>
					<div style="display: grid; gap: 10px;">
						<a href="analytics.php" style="display:block; padding:12px 14px; border-radius:10px; background:#eff4ff; color:#274f9a; font-weight:700;">Analytics</a>
						<a href="notifications.php" style="display:block; padding:12px 14px; border-radius:10px; background:#eef6ff; color:#1b4f93; font-weight:700;">Notifications</a>
						<a href="leave_requests.php" style="display:block; padding:12px 14px; border-radius:10px; background:#eefaf3; color:#0f6a44; font-weight:700;">Leave Requests</a>
						<a href="activity_logs.php" style="display:block; padding:12px 14px; border-radius:10px; background:#f7f1ff; color:#5c2d91; font-weight:700;">Activity Logs</a>
					</div>
				</div>
			</div>
        </main>
    </section>
    <script src="script.js"></script>
    <script>
		const trendCtx = document.getElementById('productionTrendChart');
		if (trendCtx) {
			new Chart(trendCtx, {
				type: 'line',
				data: {
					labels: <?php echo json_encode($productionTrendLabels); ?>,
					datasets: [{
						label: 'Daily Salary',
						data: <?php echo json_encode($productionTrendValues); ?>,
						borderColor: '#3c91e6',
						backgroundColor: 'rgba(60,145,230,0.15)',
						fill: true,
						tension: 0.35
					}]
				},
				options: {
					responsive: true,
					plugins: { legend: { display: false } },
					scales: { y: { beginAtZero: true } }
				}
			});
		}

		const operationCtx = document.getElementById('operationChart');
		if (operationCtx) {
			new Chart(operationCtx, {
				type: 'doughnut',
				data: {
					labels: <?php echo json_encode($topOperationsLabels); ?>,
					datasets: [{
						data: <?php echo json_encode($topOperationsValues); ?>,
						backgroundColor: ['#3c91e6', '#36c8b2', '#f4b942', '#f76d6d', '#8a63d2']
					}]
				},
				options: {
					responsive: true,
					plugins: { legend: { position: 'bottom' } }
				}
			});
		}
    </script>
</body>
</html>
