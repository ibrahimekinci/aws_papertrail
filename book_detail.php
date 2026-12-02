<?php

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';

// Simple validation for the ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/models/BookModel.php';
require_once __DIR__ . '/models/ReviewModel.php';
require_once __DIR__ . '/includes/shop_helpers.php';

$bookId = (int)$_GET['id'];
$bookModel = new BookModel($db);
$reviewModel = new ReviewModel($db);

$book = null;
$authors = [];
$reviews = [];
$error = '';
$success = '';

try {
    $userId = $_SESSION['user_id'] ?? 0;
    $book = $bookModel->getBookDetail($bookId, $userId);
    
    // Fallback if book doesn't exist
    if (!$book) {
        header("Location: index.php");
        exit;
    }

    $authors = $bookModel->getAuthorsForBook($bookId);
    $reviews = $reviewModel->getReviewsForBook($bookId);

    // Calculate the average rating manually
    $totalRating = 0;
    $reviewCount = count($reviews);
    foreach ($reviews as $rev) {
        $totalRating += (int)$rev['rating'];
    }
    $avgRating = $reviewCount > 0 ? ($totalRating / $reviewCount) : 0;

} catch (Exception $e) {
    $error = "We had some trouble loading the book details.";
}

// NOTE: Review submission is now handled via AJAX (see assets/js/ajax_reviews.js)

$pageTitle = $book['title'] ?? 'Book Details';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Categories', 'url' => 'index.php'],
    ['label' => htmlspecialchars($book['category_name'] ?? 'Uncategorized', ENT_QUOTES, 'UTF-8'), 'url' => 'index.php?category=' . $book['category_id']],
    ['label' => htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8'), 'url' => '#', 'active' => true]
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="row mt-4 mb-5">
    <?php if (!empty($error)): ?>
    <div class="col-12">
        <div class="alert alert-danger shadow-sm">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['flash_success'])): ?>
    <div class="col-12">
        <div class="alert alert-success shadow-sm">
            <?= htmlspecialchars($_SESSION['flash_success'], ENT_QUOTES, 'UTF-8')?>
        </div>
    </div>
    <?php unset($_SESSION['flash_success']); endif; ?>

    <!-- Cover Image & Rating Summary -->
    <div class="col-md-4 mb-4 text-center">
        <?php $cover = !empty($book['cover_image_url']) ? htmlspecialchars($book['cover_image_url'], ENT_QUOTES, 'UTF-8') : 'https://via.placeholder.com/400x600?text=No+Cover'; ?>
        <img src="<?= $cover?>" class="img-fluid rounded shadow mb-3 detail-cover" alt="Cover"
            style="max-height: 500px; object-fit: cover; width: 100%;">

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body p-3">
                <h4 class="mb-1 text-warning">
                    <?= str_repeat('★', round($avgRating)) . str_repeat('☆', 5 - round($avgRating))?>
                </h4>
                <p class="text-muted small font-weight-bold mb-0">
                    <?= number_format($avgRating, 1)?> Avg Rating &middot;
                    <?= $reviewCount?> Reviews
                </p>
            </div>
        </div>

        <?php if (!isset($_SESSION['user_id'])): ?>
        <a href="login.php" class="btn btn-outline-primary btn-block font-weight-bold shadow-sm py-2">🤍 Login to Add Favourite</a>
        <?php else: ?>
        <button type="button" class="fav-btn btn <?= !empty($book['is_favorited']) ? 'btn-outline-danger' : 'btn-outline-primary' ?> btn-block font-weight-bold shadow-sm py-2" data-book-id="<?= $bookId?>">
            <?= !empty($book['is_favorited']) ? '❤️ Remove from Favourites' : '🤍 Add to Favourites' ?>
        </button>
        <?php endif; ?>

        <?php if (is_admin()): ?>
        <a href="admin_book_edit.php?id=<?= $bookId?>" class="btn btn-outline-primary btn-block font-weight-bold shadow-sm py-2 mt-2">
            Edit Book
        </a>
        <form action="delete_book.php" method="POST" class="mt-2"
            onsubmit="return confirm('Permanently delete this book? This action cannot be undone.');">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">
            <input type="hidden" name="book_id" value="<?= $bookId?>">
            <button type="submit" class="btn btn-danger btn-block font-weight-bold shadow-sm py-2">
                Delete Book
            </button>
        </form>
        <?php endif; ?>
    </div>

    <!-- Main Content -->
    <div class="col-md-8">
        <h2 class="font-weight-bold mb-2 text-dark">
            <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8')?>
        </h2>

        <h5 class="text-muted mb-3 pb-3 border-bottom">
            By
            <?php if (!empty($authors)): ?>
                <?= implode(', ', array_map(function ($a) { return htmlspecialchars($a['full_name'], ENT_QUOTES, 'UTF-8'); }, $authors))?>
            <?php else: ?>
                Unknown Author
            <?php endif; ?>
        </h5>

        <?php
        $stock = (int)($book['stock'] ?? 0);
        $maxQty = max(1, min(20, $stock));
        ?>
        <div class="buy-box mb-4">
            <div>
                <p class="mb-0 text-muted small text-uppercase font-weight-bold">Price</p>
                <span class="price price-lg"><?= format_price($book['price'] ?? 0)?></span>
                <small class="text-muted ml-1">AUD</small>
                <div class="mt-1"><?= stock_badge($stock)?></div>
            </div>
            <?php if (!isset($_SESSION['user_id'])): ?>
            <a href="login.php" class="btn btn-primary btn-lg">Login to buy</a>
            <?php elseif (!is_admin()): ?>
                <?php if ($stock > 0): ?>
            <form action="cart_action.php" method="POST" class="add-to-cart-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="book_id" value="<?= $bookId?>">
                <label for="add-qty" class="sr-only">Quantity</label>
                <input type="number" id="add-qty" name="quantity" value="1" min="1" max="<?= $maxQty?>"
                    class="form-control qty-input" required>
                <button type="submit" class="btn btn-primary btn-lg">Add to cart</button>
            </form>
                <?php else: ?>
            <button type="button" class="btn btn-secondary btn-lg" disabled>Out of stock</button>
                <?php endif; ?>
            <?php else: ?>
            <span class="text-muted small"><?= $stock?> in stock</span>
            <?php endif; ?>
        </div>

        <div class="row mb-4 book-facts">
            <div class="col-6 col-md-4">
                <p class="mb-1 text-muted small text-uppercase font-weight-bold">Category</p>
                <p class="font-weight-bold"><span class="badge badge-primary px-3 py-2">
                        <?= htmlspecialchars($book['category_name'] ?? 'Uncategorized', ENT_QUOTES, 'UTF-8')?>
                    </span></p>
            </div>
            <div class="col-6 col-md-4">
                <p class="mb-1 text-muted small text-uppercase font-weight-bold">Publisher</p>
                <p class="font-weight-bold"><?= htmlspecialchars((string)($book['publisher'] ?? '') !== '' ? $book['publisher'] : 'N/A', ENT_QUOTES, 'UTF-8')?></p>
            </div>
            <div class="col-6 col-md-4">
                <p class="mb-1 text-muted small text-uppercase font-weight-bold">Edition</p>
                <p class="font-weight-bold"><?= htmlspecialchars((string)($book['edition'] ?? '') !== '' ? $book['edition'] : 'N/A', ENT_QUOTES, 'UTF-8')?></p>
            </div>
            <div class="col-6 col-md-4">
                <p class="mb-1 text-muted small text-uppercase font-weight-bold">Publication Year</p>
                <p class="font-weight-bold"><?= !empty($book['publication_year']) ? (int)$book['publication_year'] : 'N/A'?></p>
            </div>
            <div class="col-6 col-md-4">
                <p class="mb-1 text-muted small text-uppercase font-weight-bold">ISBN</p>
                <p class="font-weight-bold"><?= htmlspecialchars($book['isbn'] ?? 'N/A', ENT_QUOTES, 'UTF-8')?></p>
            </div>
        </div>

        <h5 class="font-weight-bold mt-4 mb-3">Description</h5>
        <div class="bg-white p-4 rounded shadow-sm border-0 text-justify text-muted"
            style="line-height: 1.8; font-size: 1.05rem;">
            <?= nl2br(htmlspecialchars($book['description'] ?? 'No description provided.', ENT_QUOTES, 'UTF-8'))?>
        </div>
    </div>
</div>

<hr class="my-5">

<!-- Community Reviews Section -->
<div class="row justify-content-center">
    <div class="col-md-10">
        <h4 class="font-weight-bold mb-4 text-center">Community Reviews</h4>

        <!-- Review Form -->
        <div class="card shadow-sm border-0 mb-5">
            <div class="card-header bg-primary text-white font-weight-bold">
                Leave a Review
            </div>
            <div class="card-body p-4 bg-light">
                <?php if (isset($_SESSION['user_id'])): ?>
                <form id="review-form" data-book-id="<?= $bookId?>">
                    <div class="form-group">
                        <label class="font-weight-bold text-secondary">Star Rating</label>
                        <select name="rating" class="form-control custom-select w-25 shadow-sm" required>
                            <option value="5" selected>5 Stars - Excellent</option>
                            <option value="4">4 Stars - Very Good</option>
                            <option value="3">3 Stars - Good</option>
                            <option value="2">2 Stars - Fair</option>
                            <option value="1">1 Star - Poor</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="font-weight-bold text-secondary">Your Comment</label>
                        <textarea name="review_text" class="form-control shadow-sm border-0" rows="4"
                            placeholder="Share your thoughts about this book..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary font-weight-bold shadow-sm px-4">Submit Review</button>
                </form>
                <?php else: ?>
                <div class="text-center py-4">
                    <p class="text-muted">Please log in or sign up to leave a review for this book.</p>
                    <a href="login.php" class="btn btn-primary shadow-sm font-weight-bold">Login to Review</a>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Review List Container -->
        <div id="review-list">
        <?php if (empty($reviews)): ?>
            <div class="alert alert-secondary text-center border-0 shadow-sm py-4">
                No reviews yet. Be the first to share your thoughts!
            </div>
        <?php else: ?>
            <div class="list-group shadow-sm">
                <?php foreach ($reviews as $review): ?>
                <div class="list-group-item list-group-item-action border-0 mb-2 rounded pt-4 pb-4">
                    <div class="d-flex w-100 justify-content-between align-items-center mb-2">
                        <h6 class="mb-0 font-weight-bold text-primary">
                            <span class="badge badge-pill badge-primary mr-2" style="font-size: 1.1em;">👤</span>
                            <?= htmlspecialchars($review['reviewer_name'], ENT_QUOTES, 'UTF-8')?>
                        </h6>
                        <small class="text-muted font-italic"><?= date('M j, Y', strtotime($review['created_at']))?></small>
                    </div>
                    <div class="mb-2 text-warning" style="font-size: 1.2rem;">
                        <?= str_repeat('★', (int)$review['rating']) . str_repeat('☆', 5 - (int)$review['rating']); ?>
                    </div>
                    <p class="mb-0 text-muted" style="line-height: 1.6;">
                        <?= nl2br(htmlspecialchars($review['review_text'], ENT_QUOTES, 'UTF-8'))?>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>