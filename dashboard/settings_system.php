<?php
include 'db/conn.php';
include 'db/checker.php';

$userId = $_SESSION['user_id'] ?? null;
$username = '';
if ($userId) {
    $stmt = $conn->prepare('SELECT username FROM account WHERE account_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $username = $row['username'] ?? '';
    $stmt->close();
}

$isAdmin = ($role ?? 'guest') === 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Tools</title>
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <style>
        .tools-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin-top: 14px;
        }

        .tool-card {
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 12px;
            padding: 14px;
            box-shadow: 0 8px 16px rgba(16, 31, 58, 0.06);
        }

        .tool-card h3 {
            margin-bottom: 8px;
            color: #17325f;
        }

        .tool-card p {
            color: #5e7396;
            font-size: 13px;
            min-height: 36px;
        }

        .tool-card a {
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
            padding: 8px 12px;
            border-radius: 10px;
            background: #eef5ff;
            color: #1f4c88;
            border: 1px solid #c7d9f5;
            font-weight: 700;
            font-size: 13px;
        }
    </style>
</head>
<body>
<section id="sidebar">
    <a href="#" class="brand"><i class='bx bxs-business'></i><span class="text">JDO Garments</span></a>
    <ul class="side-menu top"></ul>
    <ul class="side-menu"></ul>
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
                <h1>System Tools</h1>
                <ul class="breadcrumb">
                    <li><a href="settings.php">Settings</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">System Tools</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <div class="tools-grid">
                <article class="tool-card">
                    <h3>Migration Console</h3>
                    <p>Run structured migration from legacy tables to normalized records.</p>
                    <a href="migrate_legacy_data.php">Open</a>
                </article>

                <article class="tool-card">
                    <h3>Migration History</h3>
                    <p>Review previous dry-run and apply actions with summaries.</p>
                    <a href="migration_history.php">Open</a>
                </article>

                <article class="tool-card">
                    <h3>Validation</h3>
                    <p>Check migration consistency and auto-fix common mismatches.</p>
                    <a href="migration_validation.php">Open</a>
                </article>

                <?php if (!$isAdmin): ?>
                    <article class="tool-card">
                        <h3>Admin Required</h3>
                        <p>Some tools require admin role. Contact admin if access is needed.</p>
                        <a href="settings.php">Back</a>
                    </article>
                <?php endif; ?>
            </div>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
