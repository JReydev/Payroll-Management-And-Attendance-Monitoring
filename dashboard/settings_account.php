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
$profileImage = 'user.png';
$errors = [];
$successMessage = '';

$columnCheck = $conn->query("SHOW COLUMNS FROM account LIKE 'profile_image'");
$hasProfileImageColumn = $columnCheck && $columnCheck->num_rows > 0;
if (!$hasProfileImageColumn) {
    $alter = $conn->query('ALTER TABLE account ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL');
    if ($alter) {
        $hasProfileImageColumn = true;
    }
}

$sql = $hasProfileImageColumn
    ? 'SELECT full_name, username, address, cellphone, email, role, profile_image FROM account WHERE account_id = ?'
    : 'SELECT full_name, username, address, cellphone, email, role FROM account WHERE account_id = ?';
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$user) {
    die('Account not found.');
}

$username = $user['username'] ?? '';
if ($hasProfileImageColumn && !empty($user['profile_image'])) {
    $profileImage = $user['profile_image'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_account'])) {
    $fullName = trim($_POST['full_name'] ?? '');
    $newUsername = trim($_POST['username'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $cellphone = trim($_POST['cellphone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($fullName === '' || $newUsername === '' || $address === '' || $cellphone === '' || $email === '') {
        $errors[] = 'All fields except password are required.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format.';
    }

    $uploadedImagePath = $profileImage;
    if (isset($_FILES['profile_image']) && ($_FILES['profile_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Failed to upload image.';
        } else {
            $tmpPath = $_FILES['profile_image']['tmp_name'];
            $fileInfo = @getimagesize($tmpPath);
            if ($fileInfo === false) {
                $errors[] = 'Uploaded file is not a valid image.';
            } else {
                $allowedMime = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                $mime = $fileInfo['mime'] ?? '';
                if (!isset($allowedMime[$mime])) {
                    $errors[] = 'Allowed image formats are JPG, PNG, and WEBP.';
                } else {
                    $uploadDir = __DIR__ . '/uploads/profile_images';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0777, true);
                    }

                    if (!is_dir($uploadDir)) {
                        $errors[] = 'Unable to create profile image folder.';
                    } else {
                        $ext = $allowedMime[$mime];
                        $fileName = 'profile_' . (int) $userId . '_' . time() . '.' . $ext;
                        $targetPath = $uploadDir . '/' . $fileName;
                        if (!move_uploaded_file($tmpPath, $targetPath)) {
                            $errors[] = 'Unable to save uploaded image.';
                        } else {
                            $uploadedImagePath = 'uploads/profile_images/' . $fileName;
                        }
                    }
                }
            }
        }
    }

    if (empty($errors)) {
        if ($hasProfileImageColumn) {
            if ($password !== '') {
                $passwordHash = password_hash($password, PASSWORD_BCRYPT);
                $sql = 'UPDATE account SET full_name = ?, username = ?, address = ?, cellphone = ?, email = ?, password_hash = ?, profile_image = ? WHERE account_id = ?';
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('sssssssi', $fullName, $newUsername, $address, $cellphone, $email, $passwordHash, $uploadedImagePath, $userId);
            } else {
                $sql = 'UPDATE account SET full_name = ?, username = ?, address = ?, cellphone = ?, email = ?, profile_image = ? WHERE account_id = ?';
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('ssssssi', $fullName, $newUsername, $address, $cellphone, $email, $uploadedImagePath, $userId);
            }
        } else {
            if ($password !== '') {
                $passwordHash = password_hash($password, PASSWORD_BCRYPT);
                $sql = 'UPDATE account SET full_name = ?, username = ?, address = ?, cellphone = ?, email = ?, password_hash = ? WHERE account_id = ?';
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('ssssssi', $fullName, $newUsername, $address, $cellphone, $email, $passwordHash, $userId);
            } else {
                $sql = 'UPDATE account SET full_name = ?, username = ?, address = ?, cellphone = ?, email = ? WHERE account_id = ?';
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('sssssi', $fullName, $newUsername, $address, $cellphone, $email, $userId);
            }
        }

        if ($stmt->execute()) {
            $successMessage = 'Account settings updated successfully.';
            logActivity($conn, (int) $userId, 'update', 'account', (int) $userId, 'Updated account settings.');

            $sql = $hasProfileImageColumn
                ? 'SELECT full_name, username, address, cellphone, email, role, profile_image FROM account WHERE account_id = ?'
                : 'SELECT full_name, username, address, cellphone, email, role FROM account WHERE account_id = ?';
            $refreshStmt = $conn->prepare($sql);
            $refreshStmt->bind_param('i', $userId);
            $refreshStmt->execute();
            $refreshResult = $refreshStmt->get_result();
            $user = $refreshResult ? $refreshResult->fetch_assoc() : $user;
            $refreshStmt->close();

            $username = $user['username'] ?? $username;
            if ($hasProfileImageColumn && !empty($user['profile_image'])) {
                $profileImage = $user['profile_image'];
            }
        } else {
            $errors[] = 'Unable to update account settings.';
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Settings</title>
    <link href='https://unpkg.com/boxicons@2.0.9/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="style.css">
    <style>
        .settings-layout {
            display: grid;
            grid-template-columns: 260px 1fr;
            gap: 16px;
            margin-top: 16px;
        }

        .side-card,
        .main-card {
            background: #fff;
            border: 1px solid #d9e6f7;
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 8px 16px rgba(16, 31, 58, 0.06);
        }

        .profile-preview {
            text-align: center;
        }

        .profile-preview img {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #d8e8ff;
            background: #f1f6ff;
        }

        .profile-preview h3 {
            margin-top: 10px;
            color: #18335f;
            font-size: 18px;
        }

        .settings-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(220px, 1fr));
            gap: 12px;
        }

        .settings-form .full {
            grid-column: 1 / -1;
        }

        .field label {
            display: block;
            margin-bottom: 6px;
            font-size: 13px;
            color: #486086;
            font-weight: 700;
        }

        .field input {
            width: 100%;
        }

        .actions {
            margin-top: 12px;
            display: flex;
            gap: 10px;
            justify-content: flex-end;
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

        @media (max-width: 900px) {
            .settings-layout {
                grid-template-columns: 1fr;
            }

            .settings-form {
                grid-template-columns: 1fr;
            }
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
        <a href="#" class="profile"><img src="<?php echo htmlspecialchars($profileImage ?: 'user.png'); ?>"></a>
    </nav>

    <main>
        <div class="head-title">
            <div class="left">
                <h1>Account Settings</h1>
                <ul class="breadcrumb">
                    <li><a href="settings.php">Settings</a></li>
                    <li><i class='bx bx-chevron-right'></i></li>
                    <li><a class="active" href="#">Account</a></li>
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

            <div class="settings-layout">
                <aside class="side-card">
                    <div class="profile-preview">
                        <img src="<?php echo htmlspecialchars($profileImage ?: 'user.png'); ?>" alt="Profile Image">
                        <h3><?php echo htmlspecialchars($user['full_name'] ?? ''); ?></h3>
                        <p><?php echo htmlspecialchars($user['role'] ?? ''); ?></p>
                    </div>
                </aside>

                <section class="main-card">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="update_account" value="1">

                        <div class="settings-form">
                            <div class="field">
                                <label>Full Name</label>
                                <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" required>
                            </div>
                            <div class="field">
                                <label>Username</label>
                                <input type="text" name="username" value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" required>
                            </div>
                            <div class="field">
                                <label>Address</label>
                                <input type="text" name="address" value="<?php echo htmlspecialchars($user['address'] ?? ''); ?>" required>
                            </div>
                            <div class="field">
                                <label>Cellphone</label>
                                <input type="text" name="cellphone" value="<?php echo htmlspecialchars($user['cellphone'] ?? ''); ?>" required>
                            </div>
                            <div class="field">
                                <label>Email</label>
                                <input type="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required>
                            </div>
                            <div class="field">
                                <label>New Password (Optional)</label>
                                <input type="password" name="password" placeholder="Leave blank to keep current password">
                            </div>
                            <div class="field full">
                                <label>Profile Image (JPG, PNG, WEBP)</label>
                                <input type="file" name="profile_image" accept="image/jpeg,image/png,image/webp">
                            </div>
                        </div>

                        <div class="actions">
                            <a class="btn-secondary" href="settings.php">Back to Settings</a>
                            <button type="submit">Save Changes</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </main>
</section>

<script src="script.js"></script>
</body>
</html>
