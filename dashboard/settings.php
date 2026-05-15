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
    <title>Settings Hub</title>
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <style>
        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 14px;
            margin-top: 16px;
        }

        .settings-card {
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 8px 16px rgba(16, 31, 58, 0.06);
            display: grid;
            gap: 10px;
            align-content: start;
        }

        .settings-card .icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            background: #eaf2ff;
            color: #1f6fd2;
        }

        .settings-card h3 {
            font-size: 18px;
            color: #17325f;
            margin: 0;
        }

        .settings-card p {
            color: #5f7395;
            font-size: 13px;
            margin: 0;
            min-height: 38px;
        }

        .settings-card a {
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 10px 14px;
            border-radius: 10px;
            background: linear-gradient(135deg, #1f7ae0, #1665c5);
            color: #fff;
            font-weight: 800;
            font-size: 13px;
        }

        .settings-card a.secondary {
            background: #eef5ff;
            color: #1f4c88;
            border: 1px solid #c7d9f5;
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
                <h1>Settings</h1>
                <ul class="breadcrumb">
                    <li><a href="#">Settings</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Hub</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <div class="settings-grid">
                <article class="settings-card">
                    <span class="icon"><i class='bx bx-user-circle'></i></span>
                    <h3>Account Settings</h3>
                    <p>Update profile details, password, and profile picture.</p>
                    <a href="settings_account.php">Open Account Settings</a>
                </article>

                <article class="settings-card">
                    <span class="icon"><i class='bx bx-lock-alt'></i></span>
                    <h3>Security</h3>
                    <p>Manage password change and account protection options.</p>
                    <a href="settings_security.php">Open Security Settings</a>
                </article>

                <article class="settings-card">
                    <span class="icon"><i class='bx bx-slider-alt'></i></span>
                    <h3>System Tools</h3>
                    <p>Access migration, validation, and maintenance tools.</p>
                    <a href="settings_system.php">Open System Tools</a>
                </article>

                <?php if ($isAdmin): ?>
                    <article class="settings-card">
                        <span class="icon"><i class='bx bx-data'></i></span>
                        <h3>Migration Console</h3>
                        <p>Run data migration and review migration history.</p>
                        <a class="secondary" href="migrate_legacy_data.php">Open Migration Console</a>
                    </article>
                <?php endif; ?>
            </div>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
