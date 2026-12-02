<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';

// Must be logged in.
if (!isset($_SESSION['user_id'])) {
    $_SESSION['flash_error'] = 'Please log in to use your cart.';
    header('Location: login.php');
    exit;
}

// POST only.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: text/plain; charset=utf-8');
    echo "405 Method Not Allowed\n";
    exit;
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "403 Forbidden: Invalid CSRF token.\n";
    exit;
}

// Admin accounts manage the shop; they do not buy from it.
if (is_admin()) {
    $_SESSION['flash_error'] = 'Admin accounts cannot place orders.';
    header('Location: admin_orders.php');
    exit;
}

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/models/CartModel.php';

$userId = (int)$_SESSION['user_id'];
$action = (string)($_POST['action'] ?? '');
$bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
$quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;

if ($bookId <= 0 || !in_array($action, ['add', 'update', 'remove'], true)) {
    $_SESSION['flash_error'] = 'Invalid cart request.';
    header('Location: cart.php');
    exit;
}

$cartModel = new CartModel($db);
$redirect = 'cart.php';

try {
    switch ($action) {
        case 'add':
            $redirect = 'book_detail.php?id=' . $bookId;
            $requested = max(1, $quantity);
            $before = $cartModel->getQuantity($userId, $bookId);
            try {
                $after = $cartModel->add($userId, $bookId, $requested);
            } catch (DomainException $e) {
                $_SESSION['flash_error'] = $e->getMessage();
                break;
            }
            if ($after === 0) {
                $_SESSION['flash_error'] = 'That book is no longer available.';
                $redirect = 'index.php';
            } elseif ($after === $before) {
                $_SESSION['flash_error'] = 'You already have the most copies of this book we can sell you (' . $after . ') in your cart.';
            } elseif ($after < $before + $requested) {
                $_SESSION['flash_success'] = 'Added to cart. We set the quantity to ' . $after . ', the most we can sell you right now.';
            } else {
                $_SESSION['flash_success'] = 'Added to your cart.';
            }
            break;

        case 'update':
            $stored = $cartModel->setQuantity($userId, $bookId, $quantity);
            if ($stored === 0) {
                $_SESSION['flash_success'] = 'Item removed from your cart.';
            } elseif ($stored < $quantity) {
                $_SESSION['flash_error'] = 'We can only sell you ' . $stored . ' of this book right now, so we set it to ' . $stored . '.';
            } else {
                $_SESSION['flash_success'] = 'Cart updated.';
            }
            break;

        case 'remove':
            $cartModel->remove($userId, $bookId);
            $_SESSION['flash_success'] = 'Item removed from your cart.';
            break;
    }
} catch (Throwable $e) {
    Logger::error('cart_action.php ' . $action . ' failed', $e);
    $_SESSION['flash_error'] = 'We could not update your cart. Please try again.';
}

header('Location: ' . $redirect);
exit;
