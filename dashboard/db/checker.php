<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if not logged in and trying to access the dashboard
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    if (strpos($_SERVER['PHP_SELF'], '/dashboard/') !== false) {
        header("Location: ../landing.php");
        exit();
    }
}

// Prevent logged-in users from accessing login.php
if (basename($_SERVER['PHP_SELF']) === 'login.php' && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Set role if not defined
$role = $_SESSION['role'] ?? 'guest';
?>
