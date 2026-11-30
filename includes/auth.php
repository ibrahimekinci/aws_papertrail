<?php

declare(strict_types=1);

/**
 * Session-bound CSRF token and role-based authorization helpers.
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }

    $expected = $_SESSION['csrf_token'] ?? null;
    if (!is_string($expected) || $expected === '') {
        return false;
    }

    return hash_equals($expected, $token);
}

function is_admin(): bool
{
    return isset($_SESSION['user_id']) && (($_SESSION['role'] ?? '') === 'admin');
}

function require_admin(): void
{
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }

    if (!is_admin()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden: Administrator access required.\n";
        exit;
    }
}
