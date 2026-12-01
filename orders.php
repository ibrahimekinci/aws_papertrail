<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    $_SESSION['flash_error'] = 'Please log in to see your orders.';
    header('Location: login.php');
    exit;
}

if (is_admin()) {
    header('Location: admin_orders.php');
    exit;
}

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/shop_helpers.php';
require_once __DIR__ . '/models/OrderModel.php';

$orderModel = new OrderModel($db);
$orders = [];
$error = '';

try {
    $orders = $orderModel->getByUser((int)$_SESSION['user_id']);
} catch (Exception $e) {
    $error = 'We could not load your orders right now.';
}

$pageTitle = 'My Orders';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'My Orders', 'url' => 'orders.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1 class="page-title">My orders</h1>
</div>

<?php if ($error !== ''): ?>
<div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div>
<?php endif; ?>

<?php if (empty($orders) && $error === ''): ?>
<div class="empty-state card">
    <div class="card-body text-center">
        <h2 class="h5 font-weight-bold mb-2">No orders yet</h2>
        <p class="text-muted mb-4">When you check out, your orders will show up here.</p>
        <a href="index.php" class="btn btn-primary">Browse books</a>
    </div>
</div>
<?php endif; ?>

<?php foreach ($orders as $order): ?>
<article class="card order-card mb-3">
    <header class="order-card-head">
        <div>
            <h2 class="h6 font-weight-bold mb-0">Order #<?= (int)$order['id']?></h2>
            <small class="text-muted"><?= htmlspecialchars(date('j M Y, g:i a', strtotime((string)$order['created_at'])), ENT_QUOTES, 'UTF-8')?></small>
        </div>
        <?= order_status_badge((string)$order['status'])?>
    </header>
    <div class="card-body">
        <ul class="list-unstyled order-items mb-3">
            <?php foreach ($order['items'] as $item): ?>
            <li>
                <span>
                    <?php if (!empty($item['book_id'])): ?>
                    <a href="book_detail.php?id=<?= (int)$item['book_id']?>"><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8')?></a>
                    <?php else: ?>
                    <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8')?>
                    <?php endif; ?>
                    <span class="text-muted">&times; <?= (int)$item['quantity']?> @ <?= format_price($item['unit_price'])?></span>
                </span>
                <span><?= format_price((float)$item['unit_price'] * (int)$item['quantity'])?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <div class="order-card-foot">
            <div class="small text-muted">
                Deliver to <?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8')?>,
                <?= htmlspecialchars($order['address'], ENT_QUOTES, 'UTF-8')?>
            </div>
            <div class="order-total">Total <span class="price"><?= format_price($order['total'])?></span></div>
        </div>
    </div>
</article>
<?php endforeach; ?>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
