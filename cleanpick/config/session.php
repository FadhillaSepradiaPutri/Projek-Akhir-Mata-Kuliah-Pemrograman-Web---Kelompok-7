<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function base_url(string $path = ''): string
{
    $base = '/cleanpick';
    return $base . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function require_login(): void
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        header('Location: ' . base_url('auth/login.php'));
        exit;
    }
}

function require_role(array $allowed_roles): void
{
    require_login();
    if (!in_array($_SESSION['role'], $allowed_roles, true)) {
        switch ($_SESSION['role']) {
            case 'admin':
                header('Location: ' . base_url('admin/dashboard.php'));
                break;
            case 'courier':
                header('Location: ' . base_url('courier/dashboard.php'));
                break;
            default:
                header('Location: ' . base_url('customer/dashboard.php'));
                break;
        }
        exit;
    }
}