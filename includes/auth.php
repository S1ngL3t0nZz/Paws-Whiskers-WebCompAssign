<?php
/**
 * Session and authentication helper functions.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin(): bool
{
    return isLoggedIn() && isset($_SESSION['system_role']) && $_SESSION['system_role'] === 'Admin';
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        if (!empty($_SERVER['REQUEST_URI'])) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        }
        header('Location: login.php');
        exit;
    }
}

function requireCustomer(): void
{
    requireLogin();
    if (isAdmin()) {
        header('Location: admin.php');
        exit;
    }
}

function requireAdmin(): void
{
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
    if (!isAdmin()) {
        header('Location: dashboard.php');
        exit;
    }
}

function redirectIfLoggedIn(): void
{
    if (isLoggedIn()) {
        header('Location: ' . (isAdmin() ? 'admin.php' : 'dashboard.php'));
        exit;
    }
}
