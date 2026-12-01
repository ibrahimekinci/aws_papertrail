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

$bookModel = new BookModel($db);
$categories = [];
$authors = [];
$error = '';
$successMessage = '';
$createdBookId = null;
$form = book_form_defaults();

try {
    $categories = $bookModel->getAllCategories();
    $authors = $bookModel->getAllAuthors();
} catch (Exception $e) {
    $error = 'Unable to load categories or authors.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Invalid or expired security token. Please refresh and try again.';
    } else {
        $form = book_form_from_post($_POST);
        $error = book_form_validate($form, $bookModel);

        if ($error === '') {
            $uploadedCoverUrl = null;
            try {
                if (book_form_has_cover_upload()) {
                    $uploadedCoverUrl = storeUploadedCover($_FILES['cover_image']);
                }

                $data = book_form_to_data($form);
                $data['cover_image_url'] = $uploadedCoverUrl;
                $createdBookId = $bookModel->createBookWithAuthors($data, $form['author_ids'], $form['new_author']);

                Logger::info('Admin added book ID: ' . $createdBookId . ' (User ID: ' . ($_SESSION['user_id'] ?? 0) . ')');
                $successMessage = 'Book "' . $form['title'] . '" was added to the catalog.';

                // Refresh authors list in case a new author was created, and reset form inputs.
                $authors = $bookModel->getAllAuthors();
                $form = book_form_defaults();
            } catch (Throwable $e) {
                if ($uploadedCoverUrl !== null) {
                    deleteUploadedCover($uploadedCoverUrl);
                }
                Logger::error('admin.php book creation failed', $e);
                $error = book_form_error_message($e);
            }
        }
    }
}

$pageTitle = 'Add Book (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Manage Books', 'url' => 'admin_books.php'],
    ['label' => 'Add Book', 'url' => 'admin.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center mt-4 mb-5">
    <div class="col-md-10 col-lg-9">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 class="font-weight-bold text-dark mb-0">Add New Book</h3>
            <a href="admin_books.php" class="btn btn-outline-secondary btn-sm font-weight-bold">All Books</a>
        </div>

        <?php if ($error !== ''): ?>
        <div class="alert alert-danger shadow-sm border-0">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?>
        </div>
        <?php endif; ?>

        <?php if ($successMessage !== '' && $createdBookId !== null): ?>
        <div class="alert alert-success shadow-sm border-0">
            <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8')?>
            <a href="book_detail.php?id=<?= (int)$createdBookId?>" class="alert-link ml-2">View Book Details &rarr;</a>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-dark text-white font-weight-bold">
                Book Details &amp; Cover Upload
            </div>
            <div class="card-body p-4">
                <form action="admin.php" method="POST" enctype="multipart/form-data">
                    <?php $currentCover = null; require __DIR__ . '/includes/book_form_fields.php'; ?>

                    <button type="submit" class="btn btn-primary btn-lg font-weight-bold shadow-sm px-5">
                        Add Book
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
