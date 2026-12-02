<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/includes/shop_helpers.php';
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/models/UserModel.php';
require_once __DIR__ . '/models/OrderModel.php';

$customerId = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$userModel = new UserModel($db);

$customer = null;
try {
    $customer = $customerId > 0 ? $userModel->findCustomerForAdmin($customerId) : null;
} catch (Exception $e) {
    $customer = null;
}
if (!$customer) {
    $_SESSION['flash_error'] = 'That customer could not be found.';
    header('Location: admin_customers.php');
    exit;
}

$error = '';
$form = [
    'full_name' => (string)$customer['full_name'],
    'email' => (string)$customer['email'],
    'phone' => (string)($customer['phone'] ?? ''),
    'address' => (string)($customer['address'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden: Invalid CSRF token.\n";
        exit;
    }

    foreach (array_keys($form) as $field) {
        $form[$field] = trim((string)($_POST[$field] ?? ''));
    }

    // Phone and address may be blank for older accounts made before these fields existed.
    $error = validate_full_name($form['full_name']);
    if ($error === '') {
        $error = validate_email_address($form['email']);
    }
    if ($error === '' && $form['phone'] !== '') {
        $error = validate_phone($form['phone']);
    }
    if ($error === '' && $form['address'] !== '') {
        $error = validate_address($form['address']);
    }

    if ($error === '') {
        try {
            if ($userModel->emailTaken($form['email'], $customerId)) {
                $error = 'Another account already uses this email address.';
            } else {
                $userModel->updateCustomerByAdmin($customerId, $form['full_name'], $form['email'], $form['phone'], $form['address']);
                Logger::info('Admin edited customer ID: ' . $customerId . ' (User ID: ' . ($_SESSION['user_id'] ?? 0) . ')');
                $_SESSION['flash_success'] = 'Saved changes to ' . $form['full_name'] . '.';
                header('Location: admin_customers.php');
                exit;
            }
        } catch (Throwable $e) {
            Logger::error('admin_customer_edit.php update failed', $e);
            $error = 'Could not save the customer. Please try again.';
        }
    }
}

$orders = [];
try {
    $orders = (new OrderModel($db))->getByUser($customerId);
} catch (Exception $e) {
    $orders = [];
}

$pageTitle = 'Edit Customer (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Manage Customers', 'url' => 'admin_customers.php'],
    ['label' => 'Edit Customer', 'url' => 'admin_customer_edit.php?id=' . $customerId, 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>

<div class="page-head d-flex flex-wrap justify-content-between align-items-center">
    <div class="mb-2">
        <h1 class="page-title"><?= $e($customer['full_name'])?></h1>
        <p class="text-muted mb-0">
            Customer since <?= $e(date('j M Y', strtotime((string)$customer['created_at'])))?>
            <?php if ((int)$customer['is_deleted'] === 1): ?> &middot; <span class="text-danger font-weight-bold">Deactivated</span><?php endif; ?>
        </p>
    </div>
    <a href="admin_customers.php" class="btn btn-sm btn-outline-secondary mb-2">All Customers</a>
</div>

<?php if ($error !== ''): ?>
<div class="alert alert-danger shadow-sm border-0"><?= $e($error)?></div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-6 mb-4">
        <div class="card">
            <div class="card-body p-4">
                <h2 class="h5 font-weight-bold mb-3">Details</h2>
                <form action="admin_customer_edit.php?id=<?= $customerId?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $e(csrf_token())?>">
                    <div class="form-group">
                        <label for="full_name" class="font-weight-bold">Full name</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" required maxlength="100" value="<?= $e($form['full_name'])?>">
                    </div>
                    <div class="form-group">
                        <label for="email" class="font-weight-bold">Email</label>
                        <input type="email" id="email" name="email" class="form-control" required maxlength="100" value="<?= $e($form['email'])?>">
                    </div>
                    <div class="form-group">
                        <label for="phone" class="font-weight-bold">Contact number</label>
                        <input type="tel" id="phone" name="phone" class="form-control" maxlength="25" placeholder="e.g. 0412 345 678" value="<?= $e($form['phone'])?>">
                    </div>
                    <div class="form-group">
                        <label for="address" class="font-weight-bold">Shipping address</label>
                        <textarea id="address" name="address" class="form-control" rows="3" maxlength="500" placeholder="Street, suburb, state, postcode"><?= $e($form['address'])?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Save changes</button>
                    <a href="admin_customers.php" class="btn btn-link">Cancel</a>
                </form>
                <p class="small text-muted mt-3 mb-0">Admins can't see or change passwords. Customers change their own password on their profile page.</p>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <h2 class="h5 font-weight-bold mb-3">Orders (<?= count($orders)?>)</h2>
        <?php if (empty($orders)): ?>
        <p class="text-muted">No orders yet.</p>
        <?php endif; ?>
        <?php foreach ($orders as $order): ?>
        <div class="card mb-2">
            <div class="card-body py-3 d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <strong>Order #<?= (int)$order['id']?></strong>
                    <div class="small text-muted"><?= $e(date('j M Y', strtotime((string)$order['created_at'])))?> &middot; <?= count($order['items'])?> <?= count($order['items']) === 1 ? 'line' : 'lines'?></div>
                </div>
                <div class="text-right">
                    <?= order_status_badge((string)$order['status'])?>
                    <div class="price small mt-1"><?= format_price($order['total'])?></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if (!empty($orders)): ?>
        <a href="admin_orders.php" class="small">Manage these in Orders &rarr;</a>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
