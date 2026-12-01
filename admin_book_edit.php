<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/models/BookModel.php';
require_once __DIR__ . '/includes/book_form.php';

$bookId = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$bookModel = new BookModel($db);

$book = null;
try {
    $book = $bookId > 0 ? $bookModel->getBookDetail($bookId) : null;
} catch (Exception $e) {
    $book = null;
}
if (!$book) {
    $_SESSION['flash_error'] = 'That book could not be found.';
    header('Location: admin_books.php');
    exit;
}

$error = '';
$categories = [];
$authors = [];
try {
    $categories = $bookModel->getAllCategories();
    $authors = $bookModel->getAllAuthors();
    $form = book_form_from_book($book, $bookModel->getAuthorsForBook($bookId));
} catch (Exception $e) {
    $error = 'Unable to load this book for editing.';
    $form = book_form_defaults();
}
$currentCover = $book['cover_image_url'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden: Invalid CSRF token.\n";
        exit;
    }

    $form = book_form_from_post($_POST);
    $error = book_form_validate($form, $bookModel, $bookId);

    if ($error === '') {
        $newCoverUrl = null;
        try {
            if (book_form_has_cover_upload()) {
                $newCoverUrl = storeUploadedCover($_FILES['cover_image']);
            }

            $bookModel->updateBookWithAuthors($bookId, book_form_to_data($form), $form['author_ids'], $form['new_author'], $newCoverUrl);

            // The old uploaded cover is no longer referenced; built-in covers are left alone by deleteUploadedCover().
            if ($newCoverUrl !== null && !empty($currentCover)) {
                deleteUploadedCover($currentCover);
            }

            Logger::info('Admin edited book ID: ' . $bookId . ' (User ID: ' . ($_SESSION['user_id'] ?? 0) . ')');
            $_SESSION['flash_success'] = 'Saved changes to "' . $form['title'] . '".';
            header('Location: book_detail.php?id=' . $bookId);
            exit;
        } catch (Throwable $e) {
            if ($newCoverUrl !== null) {
                deleteUploadedCover($newCoverUrl);
            }
            Logger::error('admin_book_edit.php update failed', $e);
            $error = book_form_error_message($e);
        }
    }
}

$pageTitle = 'Edit Book (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Manage Books', 'url' => 'admin_books.php'],
    ['label' => 'Edit Book', 'url' => 'admin_book_edit.php?id=' . $bookId, 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center mt-4 mb-5">
    <div class="col-md-10 col-lg-9">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <h3 class="font-weight-bold text-dark mb-2">Edit Book</h3>
            <div class="mb-2">
                <a href="book_detail.php?id=<?= $bookId?>" class="btn btn-outline-secondary btn-sm font-weight-bold">View Book</a>
                <a href="admin_books.php" class="btn btn-outline-secondary btn-sm font-weight-bold">All Books</a>
            </div>
        </div>

        <?php if ($error !== ''): ?>
        <div class="alert alert-danger shadow-sm border-0">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-dark text-white font-weight-bold">
                <?= htmlspecialchars((string)$book['title'], ENT_QUOTES, 'UTF-8')?>
            </div>
            <div class="card-body p-4">
                <form action="admin_book_edit.php?id=<?= $bookId?>" method="POST" enctype="multipart/form-data">
                    <?php require __DIR__ . '/includes/book_form_fields.php'; ?>

                    <button type="submit" class="btn btn-primary btn-lg font-weight-bold shadow-sm px-5">
                        Save Changes
                    </button>
                    <a href="book_detail.php?id=<?= $bookId?>" class="btn btn-link">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
