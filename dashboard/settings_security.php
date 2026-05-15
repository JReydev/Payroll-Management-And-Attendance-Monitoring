<?php
include 'db/conn.php';
include 'db/checker.php';
include 'db/system_utils.php';

$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    header('Location: ../landing.php');
    exit();
}

$username = '';
$errors = [];
$successMessage = '';

$stmt = $conn->prepare('SELECT username, password_hash FROM account WHERE account_id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    die('Account not found.');
}

$username = $user['username'] ?? '';
$storedHash = $user['password_hash'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_security'])) {
    $currentPassword = trim($_POST['current_password'] ?? '');
    $newPassword = trim($_POST['new_password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
        $errors[] = 'All password fields are required.';
    }

    if (!password_verify($currentPassword, $storedHash)) {
        $errors[] = 'Current password is incorrect.';
    }

    if (strlen($newPassword) < 8) {
        $errors[] = 'New password must be at least 8 characters.';
    }

    if ($newPassword !== $confirmPassword) {
        $errors[] = 'Password confirmation does not match.';
    }

    if (empty($errors)) {
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $updateStmt = $conn->prepare('UPDATE account SET password_hash = ? WHERE account_id = ?');
        $updateStmt->bind_param('si', $newHash, $userId);

        if ($updateStmt->execute()) {
            $successMessage = 'Password updated successfully.';
            logActivity($conn, (int) $userId, 'update', 'account_security', (int) $userId, 'Updated account password.');
            $storedHash = $newHash;
        } else {
            $errors[] = 'Unable to update password.';
        }

        $updateStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Security Settings</title>
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <style>
        .security-card {
            max-width: 640px;
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 8px 16px rgba(16, 31, 58, 0.06);
        }

        .security-card form {
            display: grid;
            gap: 12px;
        }

        .alert {
            border-radius: 10px;
            padding: 10px 12px;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .alert-success {
            background: #e8f8ef;
            border: 1px solid #b6e3c8;
            color: #1f7b45;
        }

        .alert-error {
            background: #ffecec;
            border: 1px solid #f2c0c0;
            color: #9a2b2b;
        }

        .actions {
            margin-top: 6px;
            display: flex;
            gap: 10px;
            justify-content: flex-end;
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
                <h1>Security Settings</h1>
                <ul class="breadcrumb">
                    <li><a href="settings.php">Settings</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Security</a></li>
                </ul>
            </div>
        </div>

        <div class="container">
            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($successMessage); ?></div>
            <?php endif; ?>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endforeach; ?>

            <div class="security-card">
                <form method="POST">
                    <input type="hidden" name="update_security" value="1">
                    <label>Current Password</label>
                    <input type="password" name="current_password" required>

                    <label>New Password</label>
                    <input type="password" name="new_password" required>

                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" required>

                    <div class="actions">
                        <a class="btn-secondary" href="settings.php">Back to Settings</a>
                        <button type="submit">Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
