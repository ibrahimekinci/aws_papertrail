<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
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

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/models/BookModel.php';

$bookId = isset($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
// Only known pages are allowed as a return target (no open redirect).
$returnTo = (($_POST['return'] ?? '') === 'admin_books') ? 'admin_books.php' : 'index.php';
if ($bookId <= 0) {
    $_SESSION['flash_error'] = 'Invalid book ID.';
    header('Location: ' . $returnTo);
    exit;
}

$bookModel = new BookModel($db);

try {
    $deletedBook = $bookModel->deleteBookHard($bookId);
    if ($deletedBook === null) {
        $_SESSION['flash_error'] = 'Book not found or already deleted.';
        header('Location: ' . $returnTo);
        exit;
    }

    deleteUploadedCover($deletedBook['cover_image_url'] ?? null);
    Logger::info('Admin deleted book ID: ' . $bookId . ' (User ID: ' . ($_SESSION['user_id'] ?? 0) . ')');
    $_SESSION['flash_success'] = 'Book "' . $deletedBook['title'] . '" has been deleted.';
} catch (Throwable $e) {
    Logger::error('delete_book.php failed', $e);
    $_SESSION['flash_error'] = 'Unable to delete the selected book.';
}

header('Location: ' . $returnTo);
exit;
