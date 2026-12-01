<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/models/BookModel.php';

$bookModel = new BookModel($db);
$categories = [];
$authors = [];
$error = '';
$successMessage = '';
$createdBookId = null;

$form = [
    'title' => '',
    'description' => '',
    'category_id' => '',
    'author_id' => '',
    'new_author' => '',
    'publication_year' => '',
    'isbn' => '',
    'price' => number_format(BookModel::DEFAULT_PRICE, 2, '.', ''),
];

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
        $form['title'] = trim((string)($_POST['title'] ?? ''));
        $form['description'] = trim((string)($_POST['description'] ?? ''));
        $form['category_id'] = trim((string)($_POST['category_id'] ?? ''));
        $form['author_id'] = trim((string)($_POST['author_id'] ?? ''));
        $form['new_author'] = trim((string)($_POST['new_author'] ?? ''));
        $form['publication_year'] = trim((string)($_POST['publication_year'] ?? ''));
        $form['isbn'] = trim((string)($_POST['isbn'] ?? ''));
        $form['price'] = trim((string)($_POST['price'] ?? ''));

        $priceValid = preg_match('/^\d{1,4}(\.\d{1,2})?$/', $form['price']) === 1
            && (float)$form['price'] >= BookModel::MIN_PRICE
            && (float)$form['price'] <= BookModel::MAX_PRICE;

        $authorId = $form['author_id'] !== '' ? (int)$form['author_id'] : 0;
        $categoryId = $form['category_id'] !== '' ? (int)$form['category_id'] : 0;

        if ($form['title'] === '') {
            $error = 'Book title is required.';
        } elseif (strlen($form['title']) > 255) {
            $error = 'Book title must be 255 characters or fewer.';
        } elseif ($authorId <= 0 && $form['new_author'] === '') {
            $error = 'Please select an existing author or enter a new author name.';
        } elseif (strlen($form['new_author']) > 255) {
            $error = 'Author name must be 255 characters or fewer.';
        } elseif ($form['isbn'] !== '' && strlen($form['isbn']) > 20) {
            $error = 'ISBN must be 20 characters or fewer.';
        } elseif ($form['publication_year'] !== '' && (!ctype_digit($form['publication_year']) || (int)$form['publication_year'] < 1450 || (int)$form['publication_year'] > 2100)) {
            $error = 'Publication year must be a valid year between 1450 and 2100.';
        } elseif (!$priceValid) {
            $error = 'Price must be a number between 0.01 and 9999 (up to 2 decimal places).';
        } elseif ($form['isbn'] !== '' && $bookModel->isbnExists($form['isbn'])) {
            $error = 'A book with this ISBN already exists.';
        } else {
            $uploadedCoverUrl = null;
            try {
                if (isset($_FILES['cover_image']) && is_array($_FILES['cover_image']) && ($_FILES['cover_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $uploadedCoverUrl = storeUploadedCover($_FILES['cover_image']);
                }

                $createdBookId = $bookModel->createBookWithAuthors(
                    [
                        'title' => $form['title'],
                        'description' => $form['description'],
                        'cover_image_url' => $uploadedCoverUrl,
                        'category_id' => $categoryId > 0 ? $categoryId : null,
                        'publication_year' => $form['publication_year'] !== '' ? (int)$form['publication_year'] : null,
                        'isbn' => $form['isbn'] !== '' ? $form['isbn'] : null,
                        'price' => (float)$form['price'],
                    ],
                    $authorId > 0 ? [$authorId] : [],
                    $form['new_author']
                );

                Logger::info('Admin added book ID: ' . $createdBookId . ' (User ID: ' . ($_SESSION['user_id'] ?? 0) . ')');
                $successMessage = 'Book "' . $form['title'] . '" was added to the catalog.';

                // Refresh authors list in case a new author was created, and reset form inputs.
                $authors = $bookModel->getAllAuthors();
                $form = [
                    'title' => '',
                    'description' => '',
                    'category_id' => '',
                    'author_id' => '',
                    'new_author' => '',
                    'publication_year' => '',
                    'isbn' => '',
                    'price' => number_format(BookModel::DEFAULT_PRICE, 2, '.', ''),
                ];
            } catch (Throwable $e) {
                if ($uploadedCoverUrl !== null) {
                    deleteUploadedCover($uploadedCoverUrl);
                }
                Logger::error('admin.php book creation failed', $e);
                $error = $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Add Book (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Add Book', 'url' => 'admin.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center mt-4 mb-5">
    <div class="col-md-9 col-lg-8">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 class="font-weight-bold text-dark mb-0">Add New Book</h3>
            <a href="index.php" class="btn btn-outline-secondary btn-sm font-weight-bold">Browse Catalog</a>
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
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">

                    <div class="form-group">
                        <label for="title" class="font-weight-bold text-secondary">Book Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" id="title" maxlength="255"
                            class="form-control bg-light border-0 shadow-sm" required
                            value="<?= htmlspecialchars($form['title'], ENT_QUOTES, 'UTF-8')?>">
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="author_id" class="font-weight-bold text-secondary">Existing Author</label>
                            <select name="author_id" id="author_id" class="custom-select bg-light border-0 shadow-sm">
                                <option value="">-- Select Author (Optional if adding new) --</option>
                                <?php foreach ($authors as $author): ?>
                                <option value="<?= (int)$author['id']?>" <?= (string)$author['id'] === $form['author_id'] ? 'selected' : ''?>>
                                    <?= htmlspecialchars($author['full_name'], ENT_QUOTES, 'UTF-8')?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="new_author" class="font-weight-bold text-secondary">Or New Author Name</label>
                            <input type="text" name="new_author" id="new_author" maxlength="255"
                                class="form-control bg-light border-0 shadow-sm"
                                placeholder="e.g. Sam Newman"
                                value="<?= htmlspecialchars($form['new_author'], ENT_QUOTES, 'UTF-8')?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-3">
                            <label for="category_id" class="font-weight-bold text-secondary">Category</label>
                            <select name="category_id" id="category_id" class="custom-select bg-light border-0 shadow-sm">
                                <option value="">-- Uncategorized --</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id']?>" <?= (string)$cat['id'] === $form['category_id'] ? 'selected' : ''?>>
                                    <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8')?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="price" class="font-weight-bold text-secondary">Price (AUD) <span class="text-danger">*</span></label>
                            <div class="input-group shadow-sm">
                                <div class="input-group-prepend">
                                    <span class="input-group-text border-0">$</span>
                                </div>
                                <input type="number" name="price" id="price" min="0.01" max="9999" step="0.01"
                                    class="form-control bg-light border-0" required inputmode="decimal"
                                    value="<?= htmlspecialchars($form['price'], ENT_QUOTES, 'UTF-8')?>">
                            </div>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="publication_year" class="font-weight-bold text-secondary">Publication Year</label>
                            <input type="number" name="publication_year" id="publication_year" min="1450" max="2100"
                                class="form-control bg-light border-0 shadow-sm" placeholder="e.g. 2024"
                                value="<?= htmlspecialchars($form['publication_year'], ENT_QUOTES, 'UTF-8')?>">
                        </div>
                        <div class="form-group col-md-3">
                            <label for="isbn" class="font-weight-bold text-secondary">ISBN</label>
                            <input type="text" name="isbn" id="isbn" maxlength="20"
                                class="form-control bg-light border-0 shadow-sm" placeholder="e.g. 9781098123456"
                                value="<?= htmlspecialchars($form['isbn'], ENT_QUOTES, 'UTF-8')?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="description" class="font-weight-bold text-secondary">Description</label>
                        <textarea name="description" id="description" rows="4"
                            class="form-control bg-light border-0 shadow-sm"
                            placeholder="Brief synopsis of the book..."><?= htmlspecialchars($form['description'], ENT_QUOTES, 'UTF-8')?></textarea>
                    </div>

                    <div class="form-group mb-4">
                        <label for="cover_image" class="font-weight-bold text-secondary">Book Cover Image</label>
                        <input type="file" name="cover_image" id="cover_image"
                            accept="image/jpeg,image/png,image/webp" class="form-control-file">
                        <small class="form-text text-muted">Accepted formats: JPG, PNG, or WebP (max 2 MB). Stored in shared upload storage.</small>
                    </div>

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
