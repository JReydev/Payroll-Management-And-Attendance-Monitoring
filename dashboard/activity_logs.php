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

$search = trim($_GET['search'] ?? '');
$actionFilter = trim($_GET['action_type'] ?? '');
$logs = [];

if (tableExists($conn, 'activity_logs')) {
    $sql = 'SELECT al.*, a.username FROM activity_logs al LEFT JOIN account a ON a.account_id = al.user_id WHERE 1=1';
    $params = [];
    $types = '';

    if ($search !== '') {
        $sql .= ' AND (al.description LIKE ? OR al.entity_type LIKE ? OR al.action_type LIKE ?)';
        $like = '%' . $search . '%';
        $params = array_merge($params, [$like, $like, $like]);
        $types .= 'sss';
    }
    if ($actionFilter !== '') {
        $sql .= ' AND al.action_type = ?';
        $params[] = $actionFilter;
        $types .= 's';
    }

    $sql .= ' ORDER BY al.created_at DESC LIMIT 250';
    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
    $stmt->close();
}

$logCount = getActivityLogCount($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="mdbtcr.css">
    <title>Activity Logs - JDO</title>
    <style>
        .toolbar {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
            margin: 16px 0 18px;
        }

        .toolbar input,
        .toolbar select {
            padding: 10px 14px;
            border: 1px solid #d8e3f2;
            border-radius: 10px;
            outline: none;
            min-width: 220px;
        }

        .toolbar button {
            border: none;
            border-radius: 10px;
            padding: 10px 14px;
            background: #3c91e6;
            color: #fff;
            font-weight: 700;
        }

        .log-row {
            background: #fff;
            border-radius: 12px;
        }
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
        <li><a href="leave_requests.php"><i class='bx bx-calendar-heart'></i><span class="text">Leave Requests</span></a></li>
        <li class="active"><a href="activity_logs.php"><i class='bx bx-history'></i><span class="text">Activity Logs</span></a></li>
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
                <h1>Activity Logs</h1>
                <ul class="breadcrumb"><li><a href="#">Activity Logs</a></li><li><i class='bx bx-chevron-right'></i></li><li><a class="active" href="#">History</a></li></ul>
            </div>
        </div>

        <div class="container">
            <div class="toolbar">
                <div><strong><?php echo $logCount; ?></strong> total log entries</div>
                <form method="GET">
                    <input type="text" name="search" placeholder="Search description, entity, or action" value="<?php echo htmlspecialchars($search); ?>">
                    <select name="action_type">
                        <option value="">All Actions</option>
                        <option value="create" <?php echo $actionFilter === 'create' ? 'selected' : ''; ?>>Create</option>
                        <option value="update" <?php echo $actionFilter === 'update' ? 'selected' : ''; ?>>Update</option>
                        <option value="delete" <?php echo $actionFilter === 'delete' ? 'selected' : ''; ?>>Delete</option>
                        <option value="generate" <?php echo $actionFilter === 'generate' ? 'selected' : ''; ?>>Generate</option>
                    </select>
                    <button type="submit">Filter</button>
                </form>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Entity</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($logs)): ?>
                        <?php foreach ($logs as $log): ?>
                            <tr class="log-row">
                                <td><?php echo htmlspecialchars($log['created_at']); ?></td>
                                <td><?php echo htmlspecialchars($log['username'] ?? 'System'); ?></td>
                                <td><?php echo htmlspecialchars($log['action_type']); ?></td>
                                <td><?php echo htmlspecialchars($log['entity_type']); ?></td>
                                <td><?php echo htmlspecialchars($log['description']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5">No activity logs found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</section>
<script src="script.js"></script>
</body>
</html>
