<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/shop_helpers.php';
require_once __DIR__ . '/models/BookModel.php';

$search = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) {
    $search = mb_substr($search, 0, 100);
}

$books = [];
$error = '';
try {
    $books = (new BookModel($db))->getAllForAdmin($search);
} catch (Exception $e) {
    $error = 'Unable to load books.';
}

$outOfStock = count(array_filter($books, static fn($b) => (int)$b['stock'] <= 0));

$pageTitle = 'Manage Books (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Manage Books', 'url' => 'admin_books.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head d-flex flex-wrap justify-content-between align-items-center">
    <div class="mb-2">
        <h1 class="page-title">Books</h1>
        <p class="text-muted mb-0">
            <?= count($books)?> <?= count($books) === 1 ? 'book' : 'books'?><?= $search !== '' ? ' matching "' . htmlspecialchars($search, ENT_QUOTES, 'UTF-8') . '"' : ''?>
            <?php if ($outOfStock > 0): ?> &middot; <span class="text-danger font-weight-bold"><?= $outOfStock?> out of stock</span><?php endif; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap mb-2">
        <form action="admin_books.php" method="GET" class="form-inline mr-2 mb-2" role="search">
            <label for="book-search" class="sr-only">Search books</label>
            <input type="search" id="book-search" name="q" class="form-control form-control-sm mr-1" placeholder="Title, author or ISBN"
                value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8')?>">
            <button type="submit" class="btn btn-sm btn-outline-secondary">Search</button>
        </form>
        <a href="admin.php" class="btn btn-sm btn-warning font-weight-bold text-dark mb-2">+ Add Book</a>
    </div>
</div>

<?php if ($error !== ''): ?>
<div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div>
<?php endif; ?>

<?php if (empty($books) && $error === ''): ?>
<div class="empty-state card">
    <div class="card-body text-center">
        <h2 class="h5 font-weight-bold mb-2"><?= $search !== '' ? 'No books match your search' : 'No books yet'?></h2>
        <a href="admin.php" class="btn btn-primary mt-2">Add a book</a>
    </div>
</div>
<?php elseif (!empty($books)): ?>
<div class="card admin-table">
    <div class="table-responsive">
        <table class="table mb-0">
            <thead>
                <tr>
                    <th scope="col">Book</th>
                    <th scope="col">Category</th>
                    <th scope="col" class="text-right">Price</th>
                    <th scope="col">Stock</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($books as $b):
                    $id = (int)$b['id'];
                    $cover = !empty($b['cover_image_url']) ? $b['cover_image_url'] : 'https://via.placeholder.com/60x80?text=No+Cover';
                ?>
                <tr>
                    <td data-label="Book">
                        <div class="d-flex align-items-start">
                            <img src="<?= htmlspecialchars($cover, ENT_QUOTES, 'UTF-8')?>" alt="" class="admin-thumb mr-3" loading="lazy">
                            <div>
                                <a href="book_detail.php?id=<?= $id?>" class="font-weight-bold text-dark"><?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8')?></a>
                                <div class="small text-muted"><?= htmlspecialchars($b['author_name'] ?? 'Unknown author', ENT_QUOTES, 'UTF-8')?></div>
                                <div class="small text-muted">
                                    <?= htmlspecialchars(implode(' · ', array_filter([
                                        $b['publisher'] ?? '',
                                        !empty($b['edition']) ? $b['edition'] . ' ed.' : '',
                                        !empty($b['isbn']) ? 'ISBN ' . $b['isbn'] : '',
                                    ])), ENT_QUOTES, 'UTF-8')?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td data-label="Category"><?= htmlspecialchars($b['category_name'] ?? 'Uncategorized', ENT_QUOTES, 'UTF-8')?></td>
                    <td data-label="Price" class="text-right"><span class="price"><?= format_price($b['price'])?></span></td>
                    <td data-label="Stock"><?= (int)$b['stock']?> <?= stock_badge($b['stock'])?></td>
                    <td data-label="Actions" class="text-nowrap">
                        <a href="admin_book_edit.php?id=<?= $id?>" class="btn btn-sm btn-primary">Edit</a>
                        <form action="delete_book.php" method="POST" class="d-inline"
                            onsubmit="return confirm('Permanently delete this book? This cannot be undone.');">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">
                            <input type="hidden" name="book_id" value="<?= $id?>">
                            <input type="hidden" name="return" value="admin_books">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
