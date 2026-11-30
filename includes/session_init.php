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
