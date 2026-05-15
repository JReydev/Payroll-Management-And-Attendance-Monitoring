<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

$username = '';
$userId = $_SESSION['user_id'] ?? null;
if ($userId) {
    $stmt = $conn->prepare('SELECT username FROM account WHERE account_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $username = $row['username'] ?? '';
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_leave'])) {
    $employeeId = (int) ($_POST['employee_id'] ?? 0);
    $leaveType = trim($_POST['leave_type'] ?? '');
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '');

    if ($employeeId > 0 && $leaveType !== '' && $startDate !== '' && $endDate !== '' && $reason !== '') {
        if (tableExists($conn, 'leave_requests')) {
            $stmt = $conn->prepare('INSERT INTO leave_requests (employee_id, leave_type, start_date, end_date, reason, status) VALUES (?, ?, ?, ?, ?, "pending")');
            $stmt->bind_param('issss', $employeeId, $leaveType, $startDate, $endDate, $reason);
            $stmt->execute();
            $leaveId = $conn->insert_id;
            $stmt->close();

            logActivity($conn, $userId ? (int) $userId : null, 'create', 'leave_request', (int) $leaveId, 'Created leave request for employee #' . $employeeId);
            notifyAdminAndSecretary($conn, 'leave', 'New Leave Request', 'A new leave request has been submitted for employee #' . $employeeId . '.');
        }
    }

    header('Location: leave_requests.php');
    exit();
}

if (isset($_GET['action'], $_GET['id']) && in_array($_GET['action'], ['approve', 'reject'], true)) {
    $leaveId = (int) $_GET['id'];
    $newStatus = $_GET['action'] === 'approve' ? 'approved' : 'rejected';
    if (tableExists($conn, 'leave_requests')) {
        $stmt = $conn->prepare('UPDATE leave_requests SET status = ? WHERE id = ?');
        $stmt->bind_param('si', $newStatus, $leaveId);
        $stmt->execute();
        $stmt->close();

        logActivity($conn, $userId ? (int) $userId : null, 'update', 'leave_request', $leaveId, 'Updated leave request status to ' . $newStatus);
        notifyAdminAndSecretary($conn, 'leave', 'Leave Request ' . ucfirst($newStatus), 'Leave request #' . $leaveId . ' was ' . $newStatus . '.');
    }
    header('Location: leave_requests.php');
    exit();
}

$employees = [];
$employeeResult = $conn->query('SELECT id, name, operation FROM employees ORDER BY name ASC');
if ($employeeResult) {
    while ($row = $employeeResult->fetch_assoc()) {
        $employees[] = $row;
    }
}

$leaveRequests = [];
if (tableExists($conn, 'leave_requests')) {
    $result = $conn->query('SELECT lr.*, e.name, e.operation FROM leave_requests lr JOIN employees e ON e.id = lr.employee_id ORDER BY lr.created_at DESC');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $leaveRequests[] = $row;
        }
    }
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
    <title>Leave Requests - JDO</title>
    <style>
        .grid {
            display: grid;
            grid-template-columns: 360px 1fr;
            gap: 18px;
            margin-top: 16px;
        }

        .panel {
            background: #fff;
            border-radius: 14px;
            padding: 18px;
            box-shadow: 0 8px 18px rgba(20, 34, 61, 0.06);
        }

        .panel h2 {
            margin-bottom: 12px;
        }

        .panel form {
            display: grid;
            gap: 12px;
        }

        .panel input, .panel select, .panel textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d8e3f2;
            border-radius: 10px;
            outline: none;
            font: inherit;
        }

        .panel button {
            border: none;
            border-radius: 10px;
            padding: 10px 14px;
            background: #3c91e6;
            color: #fff;
            font-weight: 700;
        }

        .status {
            display: inline-flex;
            padding: 5px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .pending { background: #fff4d7; color: #8b6500; }
        .approved { background: #dcf9e6; color: #0a7140; }
        .rejected { background: #fde0e0; color: #a62020; }

        .actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .actions a {
            text-decoration: none;
            padding: 8px 10px;
            border-radius: 10px;
            font-weight: 700;
        }

        .approve { background: #dcf9e6; color: #0a7140; }
        .reject { background: #fde0e0; color: #a62020; }
        .muted { color: #61708d; }
    </style>
</head>
<body>
<section id="sidebar">
    <a href="#" class="brand"><i class='bx bxs-business'></i><span class="text">JDO Garments</span></a>
    <ul class="side-menu top">
        <li><a href="index.php"><i class='bx bxs-dashboard'></i><span class="text">Dashboard</span></a></li>
        <li><a href="attendance.php"><i class='bx bx-calendar'></i><span class="text">Attendance</span></a></li>
        <li><a href="employees.php"><i class='bx bx-group'></i><span class="text">Employees</span></a></li>
        <li><a href="payroll.php"><i class='bx bx-money'></i><span class="text">Payroll</span></a></li>
        <li><a href="report.php"><i class='bx bx-file'></i><span class="text">Report</span></a></li>
        <li><a href="job_order.php"><i class='bx bx-briefcase-alt'></i><span class="text">Job Order</span></a></li>
        <li><a href="notifications.php"><i class='bx bx-bell'></i><span class="text">Notifications</span></a></li>
        <li class="active"><a href="leave_requests.php"><i class='bx bx-calendar-heart'></i><span class="text">Leave Requests</span></a></li>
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
                <h1>Leave Requests</h1>
                <ul class="breadcrumb"><li><a href="#">Leave Requests</a></li><li><i class='bx bx-chevron-right'></i></li><li><a class="active" href="#">Management</a></li></ul>
            </div>
        </div>

        <div class="grid">
            <div class="panel">
                <h2>New Leave Request</h2>
                <form method="POST">
                    <input type="hidden" name="create_leave" value="1">
                    <select name="employee_id" required>
                        <option value="">Select Employee</option>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?php echo (int) $employee['id']; ?>"><?php echo htmlspecialchars($employee['name'] . ' - ' . $employee['operation']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="leave_type" required>
                        <option value="">Leave Type</option>
                        <option value="sick">Sick Leave</option>
                        <option value="vacation">Vacation Leave</option>
                        <option value="emergency">Emergency Leave</option>
                        <option value="absence">Absence Record</option>
                    </select>
                    <input type="date" name="start_date" required>
                    <input type="date" name="end_date" required>
                    <textarea name="reason" rows="4" placeholder="Reason or notes" required></textarea>
                    <button type="submit">Save Request</button>
                </form>
            </div>

            <div class="panel">
                <h2>Requests</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Type</th>
                            <th>Period</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($leaveRequests)): ?>
                            <?php foreach ($leaveRequests as $request): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($request['name']); ?></td>
                                    <td><?php echo htmlspecialchars($request['leave_type']); ?></td>
                                    <td><?php echo htmlspecialchars($request['start_date'] . ' to ' . $request['end_date']); ?></td>
                                    <td><span class="status <?php echo htmlspecialchars($request['status']); ?>"><?php echo htmlspecialchars($request['status']); ?></span></td>
                                    <td>
                                        <div class="actions">
                                            <span class="muted"><?php echo htmlspecialchars($request['reason']); ?></span>
                                            <?php if ($request['status'] === 'pending'): ?>
                                                <a class="approve" href="leave_requests.php?action=approve&id=<?php echo (int) $request['id']; ?>">Approve</a>
                                                <a class="reject" href="leave_requests.php?action=reject&id=<?php echo (int) $request['id']; ?>">Reject</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5">No leave requests found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</section>
<script src="script.js"></script>
</body>
</html>
