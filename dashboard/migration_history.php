<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

if (($role ?? 'guest') !== 'admin') {
    http_response_code(403);
    die('Access denied.');
}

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

$historyRows = [];
$tableReady = tableExists($conn, 'migration_history');

if ($tableReady) {
    $sql = "SELECT mh.id, mh.mode, mh.status, mh.notice_count, mh.error_message, mh.created_at, mh.summary_json, a.username
            FROM migration_history mh
            LEFT JOIN account a ON a.account_id = mh.user_id
            ORDER BY mh.id DESC
            LIMIT 100";
    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $decodedSummary = [];
            if (!empty($row['summary_json'])) {
                $decoded = json_decode((string) $row['summary_json'], true);
                if (is_array($decoded)) {
                    $decodedSummary = $decoded;
                }
            }
            $row['summary'] = $decodedSummary;
            $historyRows[] = $row;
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
    <title>Migration History - JDO</title>
    <style>
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .03em;
        }

        .badge-success {
            background: #e9f9ee;
            color: #1f7a44;
            border: 1px solid #b8e4c9;
        }

        .badge-failed {
            background: #ffecec;
            color: #9a2b2b;
            border: 1px solid #f2c0c0;
        }

        .badge-mode {
            background: #eef4ff;
            color: #2f5c9b;
            border: 1px solid #c8d8f5;
        }

        .history-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 8px;
        }

        .small-note {
            color: #5f7190;
            font-size: 12px;
        }

        details {
            margin-top: 8px;
        }

        details summary {
            cursor: pointer;
            color: #244f8f;
            font-weight: 700;
        }

        .empty-state {
            border: 1px dashed #c8d7ee;
            border-radius: 10px;
            padding: 14px;
            background: #f8fbff;
            color: #5c708f;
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
        <li><a href="analytics.php"><i class='bx bx-line-chart'></i><span class="text">Analytics</span></a></li>
        <li><a href="settings.php"><i class='bx bxs-cog'></i><span class="text">Settings</span></a></li>
        <li><a href="migrate_legacy_data.php"><i class='bx bx-transfer-alt'></i><span class="text">Data Migration</span></a></li>
        <li class="active"><a href="migration_history.php"><i class='bx bx-history'></i><span class="text">Migration History</span></a></li>
        <li><a href="migration_validation.php"><i class='bx bx-check-shield'></i><span class="text">Validation</span></a></li>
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
                <h1>Migration History</h1>
                <ul class="breadcrumb">
                    <li><a href="settings.php">Settings</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">History</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <?php if (!$tableReady): ?>
                <div class="empty-state">
                    <p><strong>History table not found.</strong></p>
                    <p>Apply the latest schema from <code>job.sql</code> to create <code>migration_history</code>.</p>
                </div>
            <?php elseif (empty($historyRows)): ?>
                <div class="empty-state">
                    <p><strong>No migration runs recorded yet.</strong></p>
                    <p>Go to <a href="migrate_legacy_data.php">Data Migration</a> and run a dry run or apply migration.</p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Status</th>
                            <th>Mode</th>
                            <th>Executed By</th>
                            <th>Notices</th>
                            <th>Created At</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historyRows as $row): ?>
                            <tr>
                                <td><?php echo (int) $row['id']; ?></td>
                                <td>
                                    <span class="badge <?php echo ($row['status'] === 'success') ? 'badge-success' : 'badge-failed'; ?>">
                                        <?php echo htmlspecialchars((string) $row['status']); ?>
                                    </span>
                                </td>
                                <td><span class="badge badge-mode"><?php echo htmlspecialchars((string) $row['mode']); ?></span></td>
                                <td><?php echo htmlspecialchars((string) ($row['username'] ?? 'system')); ?></td>
                                <td><?php echo number_format((int) $row['notice_count']); ?></td>
                                <td><?php echo htmlspecialchars((string) $row['created_at']); ?></td>
                                <td>
                                    <details>
                                        <summary>View</summary>
                                        <div class="history-meta">
                                            <?php if (!empty($row['summary']) && is_array($row['summary'])): ?>
                                                <?php foreach ($row['summary'] as $k => $v): ?>
                                                    <div class="small-note"><strong><?php echo htmlspecialchars((string) $k); ?>:</strong> <?php echo htmlspecialchars((string) $v); ?></div>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <div class="small-note">No summary data.</div>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($row['error_message'])): ?>
                                            <div class="small-note" style="margin-top:6px;color:#9a2b2b;"><strong>Error:</strong> <?php echo htmlspecialchars((string) $row['error_message']); ?></div>
                                        <?php endif; ?>
                                    </details>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
