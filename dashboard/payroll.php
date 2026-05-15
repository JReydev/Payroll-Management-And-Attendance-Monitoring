<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

if ($role !== 'admin') {
    echo "<script>alert('Access denied!'); window.location.href='index.php';</script>";
    exit();
}

$user_id = $_SESSION['user_id'];
$query = "SELECT username FROM account WHERE account_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$username = $user['username'];

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');
$selectedRunId = isset($_GET['run_id']) ? (int) $_GET['run_id'] : 0;

$availableRuns = [];
if (tableExists($conn, 'payroll_runs')) {
    $runsResult = $conn->query('SELECT id, start_date, end_date, generated_at FROM payroll_runs ORDER BY id DESC LIMIT 30');
    if ($runsResult) {
        while ($runRow = $runsResult->fetch_assoc()) {
            $availableRuns[] = $runRow;
        }
    }
}

if ($selectedRunId > 0 && tableExists($conn, 'payroll_run_items')) {
    $query = 'SELECT e.id, e.name, e.operation, e.email, pri.total_quantity, pri.gross_pay, pri.rate_per_unit AS price_per_unit, pri.cash_advance, pri.net_pay, pri.attendance_days, pri.leave_days, pri.absent_days
              FROM payroll_run_items pri
              INNER JOIN employees e ON e.id = pri.employee_id
              WHERE pri.run_id = ?
              ORDER BY e.name ASC';
    $payrollStmt = $conn->prepare($query);
    $payrollStmt->bind_param('i', $selectedRunId);
    $payrollStmt->execute();
    $result = $payrollStmt->get_result();
} elseif (tableExists($conn, 'production_tracking')) {
    $query = 'SELECT e.id, e.name, e.operation, e.email,
                COALESCE(SUM(pt.quantity), 0) AS total_quantity,
                COALESCE(SUM(pt.salary), 0) AS gross_pay,
                CASE WHEN SUM(pt.quantity) > 0 THEN ROUND(SUM(pt.salary) / SUM(pt.quantity), 2) ELSE 0 END AS price_per_unit,
                COALESCE((SELECT SUM(amount) FROM cash_advance ca WHERE ca.employee_id = e.id AND ca.date BETWEEN ? AND ?), 0) AS cash_advance,
                COALESCE(COUNT(DISTINCT pt.work_date), 0) AS attendance_days,
                0 AS leave_days,
                0 AS absent_days
              FROM employees e
              LEFT JOIN production_tracking pt ON e.id = pt.employee_id AND pt.work_date BETWEEN ? AND ?
              GROUP BY e.id, e.name, e.operation, e.email
              ORDER BY e.name ASC';
    $payrollStmt = $conn->prepare($query);
    $payrollStmt->bind_param('ssss', $start_date, $end_date, $start_date, $end_date);
    $payrollStmt->execute();
    $result = $payrollStmt->get_result();
} else {
    $query = 'SELECT e.id, e.name, e.operation, e.email,
                COALESCE(SUM(r.quantity), 0) AS total_quantity,
                COALESCE(SUM(r.salary), 0) AS gross_pay,
                CASE WHEN SUM(r.quantity) > 0 THEN ROUND(SUM(r.salary) / SUM(r.quantity), 2) ELSE 0 END AS price_per_unit,
                COALESCE((SELECT SUM(amount) FROM cash_advance ca WHERE ca.employee_id = e.id AND ca.date BETWEEN ? AND ?), 0) AS cash_advance,
                0 AS attendance_days,
                0 AS leave_days,
                0 AS absent_days
              FROM employees e
              LEFT JOIN report r ON e.id = r.employee_id AND r.date BETWEEN ? AND ?
              GROUP BY e.id, e.name, e.operation, e.email
              ORDER BY e.name ASC';
    $payrollStmt = $conn->prepare($query);
    $payrollStmt->bind_param('ssss', $start_date, $end_date, $start_date, $end_date);
    $payrollStmt->execute();
    $result = $payrollStmt->get_result();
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
    <title>Payroll - JDO</title>
    <style>
        /* Hide elements when printing */
        @media print {
            #sidebar, nav, .print-btn { display: none; }
            .container { width: 100%; }
        }
        /* Button container to align buttons side by side */
        .button-container {
            display: flex;
            justify-content: flex-start;  /* Align buttons to the left */
            gap: 10px;  /* Optional: Add some space between the buttons */
            flex-wrap: wrap;
        }

        .payroll-filters {
            display: grid;
            gap: 12px;
            margin-bottom: 14px;
        }

        .payroll-filters form {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
        }

        .payroll-filters input,
        .payroll-filters select {
            padding: 10px 12px;
            border: 1px solid #d8e3f2;
            border-radius: 10px;
        }

        /* Style for Print Button */
        .print-btn, .reset-btn {
            padding: 10px 20px;
            background-color: #4CAF50; /* Green background color */
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }

        /* Hover effects for buttons */
        .print-btn:hover, .reset-btn:hover {
            background-color: #45a049;  /* Slightly darker green when hovering */
        }

        /* Reset Button specific styles */
        .reset-btn {
            background-color: #f44336;  /* Red background color */
        }

        .reset-btn:hover {
            background-color: #e53935;  /* Slightly darker red when hovering */
        }
        .container h2{
            padding-top:10px;
            padding-bottom:10px;
        }
        .modal-content.payslip {
            background-color: #fff;
            color: #000;
            padding: 20px;
            border-radius: 5px;
            width: 350px;
            margin: 10% auto;
            font-family: 'Courier New', Courier, monospace;
            line-height: 1.6;
            }

            .modal-content.payslip hr {
            border: none;
            border-top: 2px solid #000;
            margin: 20px 0;
            }

            .modal-buttons {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            }

            .modal-buttons button {
            padding: 8px 12px;
            font-weight: bold;
            cursor: pointer;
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
        <li><a href="index.php"><i class='bx bxs-dashboard'></i><span class="text">Dashboard</span></a></li>
        <li><a href="attendance.php"><i class='bx bx-calendar'></i><span class="text">Attendance</span></a></li>
        <li><a href="employees.php"><i class='bx bx-group'></i><span class="text">Employees</span></a></li>
        <?php if ($role === 'admin') : ?>
        <li class="active"><a href="payroll.php"><i class='bx bx-money'></i><span class="text">Payroll</span></a></li>
        <li><a href="report.php"><i class='bx bx-file'></i><span class="text">Report</span></a></li>
        <li><a href="job_order.php"><i class='bx bx-briefcase-alt'></i><span class="text">Job Order</span></a></li>
        <?php endif; ?>
    </ul>
    <ul class="side-menu">
        <li><a href="settings.php"><i class='bx bxs-cog'></i><span class="text">Settings</span></a></li>
        <li><a href="../login/logout.php" class="logout"><i class='bx bxs-log-out-circle'></i><span class="text">Logout</span></a></li>
    </ul>
</section>
<!-- SIDEBAR -->

<!-- CONTENT -->
<section id="content">
    <!-- NAVBAR -->
    <nav>
        <i class='bx bx-menu'></i>
        <form action="#">
                <div class="form-input">
                    <!--<input type="search" placeholder="Search...">
                    <button type="submit" class="search-btn"><i class='bx bx-search'></i></button>-->
                </div>
            </form>
            <h3><?php echo $username; ?></h3>
        <a href="#" class="profile"><img src="user.png"></a>
    </nav>
    <!-- NAVBAR -->

    <!-- MAIN -->
    <main>
        <div class="head-title">
            <div class="left">
                <h1>Payroll</h1>
                <ul class="breadcrumb">
                    <li><a href="#">Payroll</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Home</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <h2>Employee Payroll</h2>

            <div class="payroll-filters">
                <form method="GET" action="payroll.php">
                    <label for="start_date">Start Date:</label>
                    <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" required>
                    <label for="end_date">End Date:</label>
                    <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" required>
                    <button type="submit" class="print-btn">Apply Filter</button>
                </form>

                <form method="POST" action="payroll_generate.php">
                    <input type="hidden" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
                    <input type="hidden" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
                    <button type="submit" class="print-btn">Generate Payroll Run</button>
                </form>

                <?php if (!empty($availableRuns)): ?>
                <form method="GET" action="payroll.php">
                    <input type="hidden" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
                    <input type="hidden" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
                    <label for="run_id">Payroll Run:</label>
                    <select name="run_id" id="run_id" onchange="this.form.submit()">
                        <option value="0">Live Computation</option>
                        <?php foreach ($availableRuns as $run): ?>
                            <option value="<?= (int)$run['id'] ?>" <?= $selectedRunId === (int)$run['id'] ? 'selected' : '' ?>>
                                #<?= (int)$run['id'] ?> (<?= htmlspecialchars($run['start_date']) ?> to <?= htmlspecialchars($run['end_date']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php endif; ?>
            </div>

            <div class="button-container">
                <!--<button class="print-btn" onclick="window.print()">Print Payroll</button>-->
                <button class="reset-btn" onclick="openResetModal()">Reset Payroll Data</button>
                <button class="print-btn" onclick="openPayslipModal('Sample Employee', 'Sample Operation', 10000, 1000, 9000, 0)">View Payslip</button>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Employee Name</th>
                        <th>Operation</th>
                        <th>Total Quantity</th>
                        <th>Price per Unit</th>
                        <th>Gross Pay</th>
                        <th>Cash Advance</th>
                        <th>Attendance</th>
                        <th>Leave</th>
                        <th>Absent</th>
                        <th>Net Pay</th>
                        <th>Signature</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <?php
                        $total_quantity = $row['total_quantity'];
                        $price_per_unit = $row['price_per_unit'];
                        $gross_pay = $row['gross_pay'];
                        $cash_advance = $row['cash_advance'];
                        $attendance_days = $row['attendance_days'] ?? 0;
                        $leave_days = $row['leave_days'] ?? 0;
                        $absent_days = $row['absent_days'] ?? 0;
                        $net_pay = isset($row['net_pay']) ? $row['net_pay'] : ($gross_pay - $cash_advance);
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($row['name']) ?></td>
                            <td><?= htmlspecialchars($row['operation']) ?></td>
                            <td><strong><?= $total_quantity ?></strong></td>
                            <td>₱<?= number_format($price_per_unit, 2) ?></td>
                            <td>₱<?= number_format($gross_pay, 2) ?></td>
                            <td>₱<?= number_format($cash_advance, 2) ?></td>
                            <td><?= (int)$attendance_days ?></td>
                            <td><?= (int)$leave_days ?></td>
                            <td><?= (int)$absent_days ?></td>
                            <td><strong>₱<?= number_format($net_pay, 2) ?></strong></td>
                                <td>_________________________</td>
                            <td>
                                <button onclick="openCashAdvanceModal(<?= $row['id'] ?>, '<?= $row['name'] ?>')">Add CA</button>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</section>
<!-- CONTENT -->

<!-- CASH ADVANCE MODAL -->
<!-- CashAdvance Modal -->
<div id="cashAdvanceModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeCashAdvanceModal()">&times;</span>
        <h2>Cash Advance for <span id="modalEmployeeName"></span></h2>
        <form id="cashAdvanceForm" method="POST" action="save_cash_advance.php">
            <input type="hidden" id="modalEmployeeId" name="employee_id">

            <label for="amount">Amount:</label>
            <input type="number" id="amount" name="amount" min="0" required>

            <label for="date">Date:</label>
            <input type="date" id="date" name="date" required>

            <label for="reason">Reason:</label>
            <textarea id="reason" name="reason" rows="4" required></textarea>

            <button type="submit">Save</button>
        </form>
    </div>
</div>


<!-- Reset Confirmation Modal -->
<div id="resetModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeResetModal()">&times;</span>
        <h2>Are you sure you want to reset the payroll data for the previous week?</h2>
        <form action="reset_data.php" method="POST">
            <input type="hidden" name="reset" value="true">
            <button type="submit" class="confirm-btn">Yes, Reset</button>
            <button type="button" class="cancel-btn" onclick="closeResetModal()">Cancel</button>
        </form>
    </div>
</div>

<!-- Payslip Modal -->
<div id="payslipModal" class="modal">
    <div class="modal-content payslip">
        <span class="close" onclick="closePayslipModal()">&times;</span>

        <h2 style="text-align: center; margin-bottom: 20px; color: #333;">JDO Garments</h2>

    <p><strong>Employee Name:</strong> <span id="payslipName">sample employee</span></p>
    <p><strong>Operation:</strong> <span id="payslipOperation">sample operation</span></p>

    <div style="margin-top: 20px;">
      <p><strong>Total Gross Pay:</strong> <span id="payslipGross">₱0.00</span></p>
      <p><strong>Deduction:</strong> <span id="payslipDeduction">₱0.00</span></p>
    </div>

    <hr>

    <p style="font-size: 18px;"><strong>Total Net Pay:</strong> <span id="payslipNet">₱0.00</span></p>

    <input type="hidden" id="payslipEmployeeId" value="">

        <div class="modal-buttons" style="margin-top: 30px; text-align: center;">
            <button onclick="sendAllPayslips()">Send Payslip to All</button>
            <button onclick="closePayslipModal()">Cancel</button>
    </div>
  </div>
</div>

<script>
    // Open reset modal
    function openResetModal() {
        const modal = document.getElementById('resetModal');
        modal.classList.add('show');
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');
    }

    // Close reset modal
    function closeResetModal() {
        const modal = document.getElementById('resetModal');
        modal.classList.remove('show');
        modal.style.display = 'none';
        modal.setAttribute('aria-hidden', 'true');
    }
</script>


<script src="script.js"></script>
<script>
function openCashAdvanceModal(employeeId, employeeName) {
    document.getElementById('modalEmployeeId').value = employeeId;
    document.getElementById('modalEmployeeName').textContent = employeeName;

    // Reset form fields
    document.getElementById('amount').value = '';
    document.getElementById('date').value = '';
    document.getElementById('reason').value = '';

    // Open modal
    const modal = document.getElementById('cashAdvanceModal');
    modal.classList.add('show');
    modal.style.display = 'flex';
    modal.setAttribute('aria-hidden', 'false');
}

// Close CashAdvance Modal
function closeCashAdvanceModal() {
    const modal = document.getElementById('cashAdvanceModal');
    modal.classList.remove('show');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
}
</script>
<script>
    function openPayslipModal(name, operation, gross, deduction, net, id) {
    document.getElementById('payslipName').textContent = name;
    document.getElementById('payslipOperation').textContent = operation;
    document.getElementById('payslipGross').textContent = '₱' + parseFloat(gross).toFixed(2);
    document.getElementById('payslipDeduction').textContent = '₱' + parseFloat(deduction).toFixed(2);
    document.getElementById('payslipNet').textContent = '₱' + parseFloat(net).toFixed(2);
    document.getElementById('payslipEmployeeId').value = id;
    const modal = document.getElementById('payslipModal');
    modal.classList.add('show');
    modal.style.display = 'flex';
    modal.setAttribute('aria-hidden', 'false');
    }

    function closePayslipModal() {
    const modal = document.getElementById('payslipModal');
    modal.classList.remove('show');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
    }
    function sendAllPayslips() {
        if (confirm("Are you sure you want to send payslips to all employees?")) {
            // You can use AJAX here or redirect to a script
            window.location.href = "send_all_payslips.php"; // your server-side email handler
        }
        }
</script>

</body>
</html>
