<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/includes/shop_helpers.php';
require_once __DIR__ . '/models/OrderModel.php';

$orderModel = new OrderModel($db);

$filter = (string)($_GET['status'] ?? '');
if (!in_array($filter, OrderModel::STATUSES, true)) {
    $filter = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden: Invalid CSRF token.\n";
        exit;
    }

    $orderId = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;
    $status = (string)($_POST['status'] ?? '');

    try {
        if ($orderModel->updateStatus($orderId, $status)) {
            Logger::info('Admin set order ID ' . $orderId . ' to ' . $status . ' (User ID: ' . ($_SESSION['user_id'] ?? 0) . ')');
            $_SESSION['flash_success'] = 'Order #' . $orderId . ' is now ' . $status . '.';
        } else {
            $_SESSION['flash_error'] = 'That order or status is not valid.';
        }
    } catch (DomainException $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    } catch (Throwable $e) {
        Logger::error('admin_orders.php status update failed', $e);
        $_SESSION['flash_error'] = 'Could not update the order status.';
    }

    header('Location: admin_orders.php' . ($filter !== '' ? '?status=' . urlencode($filter) : ''));
    exit;
}

$orders = [];
$error = '';
try {
    $orders = $orderModel->getAllWithCustomers($filter);
} catch (Exception $e) {
    $error = 'Unable to load orders.';
}

$pageTitle = 'Manage Orders (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Manage Orders', 'url' => 'admin_orders.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head d-flex flex-wrap justify-content-between align-items-center">
    <h1 class="page-title mb-2">Orders</h1>
    <nav class="status-filter mb-2" aria-label="Filter orders by status">
        <a href="admin_orders.php" class="btn btn-sm <?= $filter === '' ? 'btn-dark' : 'btn-outline-secondary'?>">All</a>
        <?php foreach (OrderModel::STATUSES as $s): ?>
        <a href="admin_orders.php?status=<?= urlencode($s)?>"
            class="btn btn-sm <?= $filter === $s ? 'btn-dark' : 'btn-outline-secondary'?>"><?= htmlspecialchars(ucfirst($s), ENT_QUOTES, 'UTF-8')?></a>
        <?php endforeach; ?>
    </nav>
</div>

<?php if ($error !== ''): ?>
<div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div>
<?php endif; ?>

<?php if (empty($orders) && $error === ''): ?>
<div class="empty-state card">
    <div class="card-body text-center">
        <h2 class="h5 font-weight-bold mb-2">No orders<?= $filter !== '' ? ' with this status' : ' yet'?></h2>
        <p class="text-muted mb-0">Orders show up here as soon as a customer checks out.</p>
    </div>
</div>
<?php else: ?>
<div class="card admin-orders">
    <div class="table-responsive">
        <table class="table mb-0">
            <thead>
                <tr>
                    <th scope="col">Order</th>
                    <th scope="col">Customer</th>
                    <th scope="col">Items</th>
                    <th scope="col" class="text-right">Total</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order): $oid = (int)$order['id']; ?>
                <tr>
                    <td data-label="Order">
                        <strong>#<?= $oid?></strong><br>
                        <small class="text-muted"><?= htmlspecialchars(date('j M Y, g:i a', strtotime((string)$order['created_at'])), ENT_QUOTES, 'UTF-8')?></small>
                    </td>
                    <td data-label="Customer">
                        <strong><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8')?></strong><br>
                        <small class="text-muted"><?= htmlspecialchars($order['account_email'], ENT_QUOTES, 'UTF-8')?></small><br>
                        <small class="text-muted"><?= nl2br(htmlspecialchars($order['address'], ENT_QUOTES, 'UTF-8'))?></small>
                    </td>
                    <td data-label="Items">
                        <ul class="list-unstyled mb-0 small">
                            <?php foreach ($order['items'] as $item): ?>
                            <li><?= (int)$item['quantity']?> &times; <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8')?>
                                <span class="text-muted">(<?= format_price($item['unit_price'])?>)</span></li>
                            <?php endforeach; ?>
                        </ul>
                    </td>
                    <td data-label="Total" class="text-right"><span class="price"><?= format_price($order['total'])?></span></td>
                    <td data-label="Status">
                        <div class="mb-2"><?= order_status_badge((string)$order['status'])?></div>
                        <?php if ($order['status'] === 'cancelled'): ?>
                        <small class="text-muted">Cancelled orders are final. Stock was returned.</small>
                        <?php else: ?>
                        <form action="admin_orders.php<?= $filter !== '' ? '?status=' . urlencode($filter) : ''?>" method="POST" class="status-form"
                            onsubmit="return this.status.value !== 'cancelled' || confirm('Cancel this order? Stock goes back on the shelf and this cannot be undone.');">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">
                            <input type="hidden" name="order_id" value="<?= $oid?>">
                            <label for="status-<?= $oid?>" class="sr-only">Status for order #<?= $oid?></label>
                            <select id="status-<?= $oid?>" name="status" class="custom-select custom-select-sm">
                                <?php foreach (OrderModel::STATUSES as $s): ?>
                                <option value="<?= htmlspecialchars($s, ENT_QUOTES, 'UTF-8')?>" <?= $order['status'] === $s ? 'selected' : ''?>>
                                    <?= htmlspecialchars(ucfirst($s), ENT_QUOTES, 'UTF-8')?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary">Save</button>
                        </form>
                        <?php endif; ?>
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
