<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    $_SESSION['flash_error'] = 'Please log in to view your cart.';
    header('Location: login.php');
    exit;
}

if (is_admin()) {
    $_SESSION['flash_error'] = 'Admin accounts do not have a cart.';
    header('Location: admin_orders.php');
    exit;
}

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/shop_helpers.php';
require_once __DIR__ . '/models/CartModel.php';

$cartModel = new CartModel($db);
$items = [];
$error = '';

try {
    $items = $cartModel->getItems((int)$_SESSION['user_id']);
} catch (Exception $e) {
    $error = 'We could not load your cart right now.';
}

$subtotal = 0.0;
$copies = 0;
foreach ($items as $item) {
    $subtotal += (float)$item['line_total'];
    $copies += (int)$item['quantity'];
}

$pageTitle = 'Your Cart';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Cart', 'url' => 'cart.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1 class="page-title">Your cart</h1>
    <?php if (!empty($items)): ?>
    <p class="text-muted mb-0"><?= $copies?> <?= $copies === 1 ? 'book' : 'books'?> ready to go</p>
    <?php endif; ?>
</div>

<?php if ($error !== ''): ?>
<div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div>
<?php endif; ?>

<?php if (empty($items) && $error === ''): ?>
<div class="empty-state card">
    <div class="card-body text-center">
        <h2 class="h5 font-weight-bold mb-2">Your cart is empty</h2>
        <p class="text-muted mb-4">Find a book you like and press "Add to cart".</p>
        <a href="index.php" class="btn btn-primary">Browse books</a>
    </div>
</div>
<?php elseif (!empty($items)): ?>
<div class="row">
    <div class="col-lg-8 mb-4">
        <div class="card cart-card">
            <ul class="list-unstyled mb-0">
                <?php foreach ($items as $item):
                    $bookId = (int)$item['book_id'];
                    $cover = !empty($item['cover_image_url']) ? $item['cover_image_url'] : 'https://via.placeholder.com/120x160?text=No+Cover';
                ?>
                <li class="cart-line">
                    <a href="book_detail.php?id=<?= $bookId?>" class="cart-line-cover">
                        <img src="<?= htmlspecialchars($cover, ENT_QUOTES, 'UTF-8')?>" alt="" loading="lazy">
                    </a>
                    <div class="cart-line-body">
                        <a href="book_detail.php?id=<?= $bookId?>" class="cart-line-title">
                            <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8')?>
                        </a>
                        <div class="text-muted small"><?= format_price($item['price'])?> each</div>
                        <?php if ((int)$item['quantity'] > (int)$item['stock']): ?>
                        <div class="small text-danger font-weight-bold mt-1">Only <?= max(0, (int)$item['stock'])?> left. Please lower the quantity before checkout.</div>
                        <?php endif; ?>

                        <div class="cart-line-actions">
                            <form action="cart_action.php" method="POST" class="qty-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="book_id" value="<?= $bookId?>">
                                <label for="qty-<?= $bookId?>" class="sr-only">Quantity for <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8')?></label>
                                <input type="number" id="qty-<?= $bookId?>" name="quantity" class="form-control form-control-sm qty-input"
                                    min="1" max="<?= max(1, min(CartModel::MAX_PER_BOOK, (int)$item['stock']))?>" value="<?= (int)$item['quantity']?>" required>
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Update</button>
                            </form>
                            <form action="cart_action.php" method="POST">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="book_id" value="<?= $bookId?>">
                                <button type="submit" class="btn btn-sm btn-link text-danger px-1">Remove</button>
                            </form>
                        </div>
                    </div>
                    <div class="cart-line-total price"><?= format_price($item['line_total'])?></div>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <a href="index.php" class="btn btn-link px-0 mt-2">&larr; Keep shopping</a>
    </div>

    <div class="col-lg-4">
        <aside class="card summary-card" aria-labelledby="summary-heading">
            <div class="card-body">
                <h2 id="summary-heading" class="h5 font-weight-bold mb-3">Order summary</h2>
                <dl class="summary-list">
                    <div><dt>Items (<?= $copies?>)</dt><dd><?= format_price($subtotal)?></dd></div>
                    <div><dt>Delivery</dt><dd>Free</dd></div>
                    <div class="summary-total"><dt>Total</dt><dd><?= format_price($subtotal)?></dd></div>
                </dl>
                <a href="checkout.php" class="btn btn-primary btn-block btn-lg">Go to checkout</a>
                <p class="small text-muted mt-3 mb-0">Prices are in AUD. Payment is simulated in this demo.</p>
            </div>
        </aside>
    </div>
</div>
<?php endif; ?>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
