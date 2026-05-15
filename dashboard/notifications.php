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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    if (tableExists($conn, 'notifications')) {
        if ($userId) {
            $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();
        }
    }
    header('Location: notifications.php');
    exit();
}

if (isset($_GET['read_id'])) {
    $readId = (int) $_GET['read_id'];
    if (tableExists($conn, 'notifications')) {
        if ($userId) {
            $stmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)');
            $stmt->bind_param('ii', $readId, $userId);
            $stmt->execute();
            $stmt->close();
        }
    }
    header('Location: notifications.php');
    exit();
}

$notifications = [];
if (tableExists($conn, 'notifications')) {
    if ($userId) {
        $stmt = $conn->prepare('SELECT * FROM notifications WHERE user_id = ? OR user_id IS NULL ORDER BY created_at DESC, id DESC LIMIT 200');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $notifications[] = $row;
        }
        $stmt->close();
    }
}

$unreadCount = getUnreadNotificationCount($conn, $userId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="mdbtcr.css">
    <title>Notifications - JDO</title>
    <style>
        .toolbar {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
            margin: 16px 0 18px;
        }

        .toolbar form button,
        .toolbar a,
        .mark-read {
            border: none;
            border-radius: 10px;
            padding: 10px 14px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .toolbar form button {
            background: #3c91e6;
            color: #fff;
        }

        .notification-list {
            display: grid;
            gap: 12px;
        }

        .notification-item {
            background: #fff;
            border: 1px solid #e5ecf7;
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 8px 18px rgba(20, 34, 61, 0.06);
            display: flex;
            justify-content: space-between;
            gap: 16px;
        }

        .notification-item.unread {
            border-color: #cfe4ff;
            background: linear-gradient(180deg, #f7fbff 0%, #ffffff 100%);
        }

        .notification-meta h3 {
            margin: 0 0 6px;
            color: #1d2b4f;
            font-size: 17px;
        }

        .notification-meta p {
            margin: 0;
            color: #51607d;
            line-height: 1.5;
        }

        .notification-time {
            color: #8490a8;
            font-size: 13px;
            white-space: nowrap;
        }

        .empty-state {
            background: #fff;
            border-radius: 14px;
            padding: 24px;
            text-align: center;
            color: #5f6f8d;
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
        <li class="active"><a href="notifications.php"><i class='bx bx-bell'></i><span class="text">Notifications</span></a></li>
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
        <a href="#" class="notification"><i class='bx bxs-bell'></i><span class="num"><?php echo $unreadCount; ?></span></a>
        <a href="#" class="profile"><img src="user.png"></a>
    </nav>
    <main>
        <div class="head-title">
            <div class="left">
                <h1>Notifications</h1>
                <ul class="breadcrumb"><li><a href="#">Notifications</a></li><li><i class='bx bx-chevron-right'></i></li><li><a class="active" href="#">Inbox</a></li></ul>
            </div>
        </div>
        <div class="container">
            <div class="toolbar">
                <div><strong><?php echo $unreadCount; ?></strong> unread notification(s)</div>
                <form method="POST"><button type="submit" name="mark_all_read">Mark All Read</button></form>
            </div>
            <?php if (!empty($notifications)): ?>
                <div class="notification-list">
                    <?php foreach ($notifications as $notification): ?>
                        <div class="notification-item <?php echo ((int)$notification['is_read'] === 0) ? 'unread' : ''; ?>">
                            <div class="notification-meta">
                                <h3><?php echo htmlspecialchars($notification['title']); ?></h3>
                                <p><?php echo htmlspecialchars($notification['message']); ?></p>
                                <p><small><?php echo htmlspecialchars($notification['type']); ?></small></p>
                            </div>
                            <div class="notification-time">
                                <div><?php echo htmlspecialchars($notification['created_at']); ?></div>
                                <?php if ((int)$notification['is_read'] === 0): ?>
                                    <a class="mark-read" href="notifications.php?read_id=<?php echo (int)$notification['id']; ?>">Mark Read</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">No notifications yet.</div>
            <?php endif; ?>
        </div>
    </main>
</section>
<script src="script.js"></script>
</body>
</html>
