<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_ACTIVE) {
    return;
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/DbSessionHandler.php';

$isHttps = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
    || (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.cookie_secure', $isHttps ? '1' : '0');

session_set_save_handler(new DbSessionHandler($db), true);
session_start();

// If the logged-in account was deactivated (or removed) since login, end the session.
if (isset($_SESSION['user_id'])) {
    try {
        $stmtActive = $db->prepare('SELECT role FROM users WHERE id = ? AND is_deleted = 0 LIMIT 1');
        $activeUserId = (int)$_SESSION['user_id'];
        $stmtActive->bind_param('i', $activeUserId);
        $stmtActive->execute();
        $activeRow = $stmtActive->get_result()->fetch_assoc();
        $stmtActive->close();

        if (!$activeRow) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['flash_error'] = 'Your account is no longer active. Please contact Paper Trail Books support.';
        } else {
            $_SESSION['role'] = $activeRow['role'] === 'admin' ? 'admin' : 'customer';
        }
    } catch (Throwable $e) {
        Logger::error('session_init active-account check failed', $e);
    }
}
