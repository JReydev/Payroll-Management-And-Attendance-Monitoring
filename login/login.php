<?php
require 'signin_signup.php';

$showLoginSuccess = isset($_GET['login']) && $_GET['login'] === 'success' && !empty($_SESSION['login_success']);
if ($showLoginSuccess) {
    unset($_SESSION['login_success']);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="styles.css">
    <title>JDO</title>
</head>

<body>
    <?php if ($showLoginSuccess): ?>
    <div id="loginSuccessModal" class="login-success-modal" aria-hidden="false">
        <div class="login-success-modal__card" role="dialog" aria-modal="true" aria-labelledby="loginSuccessTitle">
            <div class="login-success-modal__badge">Success</div>
            <h2 id="loginSuccessTitle">Login Successful</h2>
            <p>You are signed in and ready to continue to your dashboard.</p>
            <div class="login-success-modal__actions">
                <button id="continueToDashboard" type="button">Continue</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="back">
        <a href="../landing.php" class="back-btn">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
    </div>
    <div class="container" id="container">
        <div class="form-container sign-up">
            <form method="POST" action="">
                <h1>Create Account</h1>
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="text" name="full_name" placeholder="Full Name"
                    onkeydown="this.value = this.value.replace(/[^a-zA-Z.\s]/g, '').replace(/\b\w/g, char => char.toUpperCase())"
                    required>
                <input type="text" name="username" placeholder="Username" required>
                <input type="text" name="address" placeholder="Address" required>
                <input type="text" name="cellphone" placeholder="Cellphone no."
                    onkeydown="return (event.key >= '0' && event.key <= '9') || event.key === 'Backspace' || event.key === 'Tab';"
                    pattern="09\d{9}" maxlength="11" required
                    title="Please enter a valid 11-digit cellphone number starting with 09">
                <input type="email" name="email" placeholder="Email" required
                    pattern="^[a-zA-Z0-9._%+-]+@(gmail\.com|hotmail\.com|yahoo\.com)$"
                    title="Please enter an email ending with @gmail.com, @hotmail.com, or @yahoo.com">
                <input type="password" name="password" placeholder="Password" required>
                <input type="password" name="confirm_password" placeholder="Confirm Password" required>
                <div class="select-container">
                    <select class="select-box" name="role" required>
                        <option value="" disabled selected>Position</option>
                        <option value="admin" <?php echo $adminExists ? 'disabled' : ''; ?>>Admin</option>
                        <option value="secretary" <?php echo $secretaryExists ? 'disabled' : ''; ?>>Secretary</option>
                    </select>
                </div>
                <button type="submit" name="signup">Sign Up</button>
            </form>
        </div>
        <div class="form-container sign-in">
            <form method="POST" action="">
                <h1>Sign In</h1>
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <?php if (isset($_SESSION['error'])): ?>
                <div class="error-message">
                    <?php
                        echo $_SESSION['error'];
                        unset($_SESSION['error']);
                        ?>
                </div>
                <?php endif; ?>
                <input type="text" name="username" placeholder="Username" required>
                <input type="password" name="password" placeholder="Password" required>
                <button type="submit" name="signin">Sign In</button>
                <?php if (isset($_SESSION['error'])): ?>
                <p class="error"><?php echo $_SESSION['error'];
                                        unset($_SESSION['error']); ?></p>
                <?php endif; ?>
            </form>
        </div>
        <div class="toggle-container">
            <div class="toggle">
                <div class="toggle-panel toggle-left">
                    <h1>JDO GARMENTS</h1>
                    <p>Enter your personal details to use all site features</p>
                    <button class="hidden" id="login">Sign In</button>
                </div>
                <div class="toggle-panel toggle-right">
                    <h1>JDO GARMENTS</h1>
                    <p>Register with your personal details to use all site features</p>
                    <button class="hidden" id="register">Sign Up</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    const container = document.getElementById('container');
    const registerBtn = document.getElementById('register');
    const loginBtn = document.getElementById('login');

    registerBtn.addEventListener('click', () => {
        container.classList.add("active");
    });

    loginBtn.addEventListener('click', () => {
        container.classList.remove("active");
    });

    <?php if ($showLoginSuccess): ?>
    const loginSuccessModal = document.getElementById('loginSuccessModal');
    const continueToDashboard = document.getElementById('continueToDashboard');
    const dashboardUrl = '../dashboard/index.php';

    const redirectToDashboard = () => {
        window.location.href = dashboardUrl;
    };

    continueToDashboard.addEventListener('click', redirectToDashboard);

    setTimeout(redirectToDashboard, 1800);
    <?php endif; ?>
    </script>

    <style>
    .login-success-modal {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(9, 14, 30, 0.62);
        backdrop-filter: blur(2px);
        animation: fadeInOverlay 240ms ease;
    }

    .login-success-modal__card {
        width: min(92vw, 420px);
        background: linear-gradient(155deg, #ffffff 0%, #f3f8f6 100%);
        border: 1px solid rgba(36, 104, 68, 0.15);
        border-radius: 18px;
        padding: 26px 24px 22px;
        text-align: center;
        box-shadow: 0 20px 45px rgba(8, 17, 12, 0.25);
        animation: popInCard 260ms ease;
    }

    .login-success-modal__badge {
        display: inline-block;
        margin-bottom: 10px;
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: #13643d;
        background: #dff7eb;
    }

    .login-success-modal__card h2 {
        margin: 0;
        color: #0f2e1f;
        font-size: 27px;
        line-height: 1.15;
    }

    .login-success-modal__card p {
        margin: 10px 0 0;
        color: #406151;
        font-size: 15px;
    }

    .login-success-modal__actions {
        margin-top: 18px;
    }

    .login-success-modal__actions button {
        border: 0;
        border-radius: 10px;
        padding: 11px 18px;
        font-size: 14px;
        font-weight: 700;
        color: #ffffff;
        background: linear-gradient(135deg, #1f8f55, #116c3f);
        cursor: pointer;
        box-shadow: 0 10px 20px rgba(22, 109, 66, 0.28);
    }

    .login-success-modal__actions button:hover {
        filter: brightness(1.04);
    }

    @keyframes fadeInOverlay {
        from {
            opacity: 0;
        }

        to {
            opacity: 1;
        }
    }

    @keyframes popInCard {
        from {
            opacity: 0;
            transform: translateY(8px) scale(0.98);
        }

        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }
    </style>

</body>

</html>