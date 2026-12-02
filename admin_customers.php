<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/includes/shop_helpers.php';
require_once __DIR__ . '/models/UserModel.php';

$userModel = new UserModel($db);

$search = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) {
    $search = mb_substr($search, 0, 100);
}

// Deactivate / reactivate
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden: Invalid CSRF token.\n";
        exit;
    }

    $customerId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $action = (string)($_POST['action'] ?? '');

    try {
        if (!in_array($action, ['deactivate', 'reactivate'], true) || $customerId <= 0) {
            $_SESSION['flash_error'] = 'Invalid request.';
        } elseif ($userModel->setCustomerActive($customerId, $action === 'reactivate')) {
            Logger::info('Admin ' . $action . 'd customer ID: ' . $customerId . ' (User ID: ' . ($_SESSION['user_id'] ?? 0) . ')');
            $_SESSION['flash_success'] = $action === 'reactivate'
                ? 'Customer reactivated. They can log in again.'
                : 'Customer deactivated. They can no longer log in. Their orders are kept.';
        } else {
            $_SESSION['flash_error'] = 'That customer was not found or is already ' . ($action === 'reactivate' ? 'active' : 'deactivated') . '.';
        }
    } catch (Throwable $e) {
        Logger::error('admin_customers.php ' . $action . ' failed', $e);
        $_SESSION['flash_error'] = 'Could not update the customer. Please try again.';
    }

    header('Location: admin_customers.php' . ($search !== '' ? '?q=' . urlencode($search) : ''));
    exit;
}

$customers = [];
$error = '';
try {
    $customers = $userModel->getCustomers($search);
} catch (Exception $e) {
    $error = 'Unable to load customers.';
}

$pageTitle = 'Manage Customers (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Manage Customers', 'url' => 'admin_customers.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
$csrf = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
?>

<div class="page-head d-flex flex-wrap justify-content-between align-items-center">
    <div class="mb-2">
        <h1 class="page-title">Customers</h1>
        <p class="text-muted mb-0"><?= count($customers)?> <?= count($customers) === 1 ? 'account' : 'accounts'?><?= $search !== '' ? ' matching "' . htmlspecialchars($search, ENT_QUOTES, 'UTF-8') . '"' : ''?></p>
    </div>
    <form action="admin_customers.php" method="GET" class="form-inline mb-2" role="search">
        <label for="customer-search" class="sr-only">Search customers</label>
        <input type="search" id="customer-search" name="q" class="form-control form-control-sm mr-1" placeholder="Name, email or phone"
            value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8')?>">
        <button type="submit" class="btn btn-sm btn-outline-secondary">Search</button>
    </form>
</div>

<?php if ($error !== ''): ?>
<div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div>
<?php endif; ?>

<?php if (empty($customers) && $error === ''): ?>
<div class="empty-state card">
    <div class="card-body text-center">
        <h2 class="h5 font-weight-bold mb-0"><?= $search !== '' ? 'No customers match your search' : 'No customers yet'?></h2>
    </div>
</div>
<?php elseif (!empty($customers)): ?>
<div class="card admin-table">
    <div class="table-responsive">
        <table class="table mb-0">
            <thead>
                <tr>
                    <th scope="col">Customer</th>
                    <th scope="col">Contact</th>
                    <th scope="col">Orders</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $c): $cid = (int)$c['id']; $active = (int)$c['is_deleted'] === 0; ?>
                <tr class="<?= $active ? '' : 'row-inactive'?>">
                    <td data-label="Customer">
                        <strong><?= htmlspecialchars($c['full_name'], ENT_QUOTES, 'UTF-8')?></strong>
                        <div class="small text-muted">Joined <?= htmlspecialchars(date('j M Y', strtotime((string)$c['created_at'])), ENT_QUOTES, 'UTF-8')?></div>
                    </td>
                    <td data-label="Contact" class="small">
                        <div><?= htmlspecialchars($c['email'], ENT_QUOTES, 'UTF-8')?></div>
                        <div><?= htmlspecialchars((string)($c['phone'] ?? '') !== '' ? $c['phone'] : 'No phone yet', ENT_QUOTES, 'UTF-8')?></div>
                        <div class="text-muted"><?= htmlspecialchars((string)($c['address'] ?? '') !== '' ? $c['address'] : 'No address yet', ENT_QUOTES, 'UTF-8')?></div>
                    </td>
                    <td data-label="Orders">
                        <?= (int)$c['order_count']?>
                        <div class="small text-muted"><?= format_price($c['total_spent'])?> spent</div>
                    </td>
                    <td data-label="Status">
                        <?php if ($active): ?>
                        <span class="badge badge-status badge-status-completed">Active</span>
                        <?php else: ?>
                        <span class="badge badge-status badge-status-cancelled">Deactivated</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Actions" class="text-nowrap">
                        <a href="admin_customer_edit.php?id=<?= $cid?>" class="btn btn-sm btn-primary">Edit</a>
                        <form action="admin_customers.php<?= $search !== '' ? '?q=' . urlencode($search) : ''?>" method="POST" class="d-inline"
                            <?= $active ? 'onsubmit="return confirm(\'Deactivate this customer? They will be logged out and unable to log in.\');"' : ''?>>
                            <input type="hidden" name="csrf_token" value="<?= $csrf?>">
                            <input type="hidden" name="user_id" value="<?= $cid?>">
                            <input type="hidden" name="action" value="<?= $active ? 'deactivate' : 'reactivate'?>">
                            <button type="submit" class="btn btn-sm <?= $active ? 'btn-outline-danger' : 'btn-outline-success'?>">
                                <?= $active ? 'Deactivate' : 'Reactivate'?>
                            </button>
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
