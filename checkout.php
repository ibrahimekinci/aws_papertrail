<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    $_SESSION['flash_error'] = 'Please log in to check out.';
    header('Location: login.php');
    exit;
}

if (is_admin()) {
    $_SESSION['flash_error'] = 'Admin accounts cannot place orders.';
    header('Location: admin_orders.php');
    exit;
}

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/includes/shop_helpers.php';
require_once __DIR__ . '/models/CartModel.php';
require_once __DIR__ . '/models/OrderModel.php';
require_once __DIR__ . '/models/UserModel.php';

$userId = (int)$_SESSION['user_id'];
$cartModel = new CartModel($db);
$orderModel = new OrderModel($db);

// Start from the details saved on the customer's profile.
$savedAddress = '';
try {
    $profile = (new UserModel($db))->findById($userId);
    $savedAddress = (string)($profile['address'] ?? '');
} catch (Exception $e) {
    $savedAddress = '';
}

$errors = [];
$form = [
    'customer_name' => (string)($_SESSION['full_name'] ?? ''),
    'address' => $savedAddress,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $errors['form'] = 'Your session expired. Please refresh the page and try again.';
    } else {
        $form['customer_name'] = trim((string)($_POST['customer_name'] ?? ''));
        $form['address'] = trim((string)($_POST['address'] ?? ''));

        $nameLen = mb_strlen($form['customer_name']);
        if ($nameLen < 2 || $nameLen > 100) {
            $errors['customer_name'] = 'Please enter your full name (2 to 100 characters).';
        }

        $addressLen = mb_strlen($form['address']);
        if ($addressLen < 10 || $addressLen > 500) {
            $errors['address'] = 'Please enter a full delivery address (10 to 500 characters).';
        }

        if (empty($errors)) {
            try {
                $orderId = $orderModel->createFromCart($userId, $form['customer_name'], $form['address']);
                $_SESSION['flash_success'] = 'Thanks! Order #' . $orderId . ' has been placed. No payment was taken, this is a demo.';
                header('Location: orders.php');
                exit;
            } catch (DomainException $e) {
                $_SESSION['flash_error'] = $e->getMessage();
                header('Location: cart.php');
                exit;
            } catch (Throwable $e) {
                Logger::error('checkout.php order failed', $e);
                $errors['form'] = 'We could not place your order. Please try again.';
            }
        }
    }
}

$items = [];
try {
    $items = $cartModel->getItems($userId);
} catch (Exception $e) {
    $errors['form'] = $errors['form'] ?? 'We could not load your cart right now.';
}

if (empty($items) && empty($errors['form'])) {
    $_SESSION['flash_error'] = 'Your cart is empty. Add a book before checking out.';
    header('Location: cart.php');
    exit;
}

$subtotal = 0.0;
$copies = 0;
foreach ($items as $item) {
    $subtotal += (float)$item['line_total'];
    $copies += (int)$item['quantity'];
}

$pageTitle = 'Checkout';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Cart', 'url' => 'cart.php'],
    ['label' => 'Checkout', 'url' => 'checkout.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1 class="page-title">Checkout</h1>
</div>

<?php if (!empty($errors['form'])): ?>
<div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($errors['form'], ENT_QUOTES, 'UTF-8')?></div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-7 mb-4">
        <div class="notice-demo mb-4" role="note">
            <strong>Payment is simulated.</strong>
            This is a demo shop. We do not collect any card details and no money is charged.
            A real shop would hand payment to a hosted provider such as Stripe, so card numbers never touch this server.
        </div>

        <div class="card">
            <div class="card-body p-4">
                <h2 class="h5 font-weight-bold mb-3">Delivery details</h2>
                <form action="checkout.php" method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8')?>">

                    <div class="form-group">
                        <label for="customer_name" class="font-weight-bold">Full name</label>
                        <input type="text" id="customer_name" name="customer_name" maxlength="100" required autocomplete="name"
                            class="form-control <?= isset($errors['customer_name']) ? 'is-invalid' : ''?>"
                            <?= isset($errors['customer_name']) ? 'aria-describedby="customer_name_error"' : ''?>
                            value="<?= htmlspecialchars($form['customer_name'], ENT_QUOTES, 'UTF-8')?>">
                        <?php if (isset($errors['customer_name'])): ?>
                        <div id="customer_name_error" class="invalid-feedback"><?= htmlspecialchars($errors['customer_name'], ENT_QUOTES, 'UTF-8')?></div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="address" class="font-weight-bold">Delivery address</label>
                        <textarea id="address" name="address" rows="4" maxlength="500" required autocomplete="street-address"
                            class="form-control <?= isset($errors['address']) ? 'is-invalid' : ''?>"
                            placeholder="Street, suburb, state, postcode"
                            <?= isset($errors['address']) ? 'aria-describedby="address_error"' : ''?>><?= htmlspecialchars($form['address'], ENT_QUOTES, 'UTF-8')?></textarea>
                        <?php if (isset($errors['address'])): ?>
                        <div id="address_error" class="invalid-feedback"><?= htmlspecialchars($errors['address'], ENT_QUOTES, 'UTF-8')?></div>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg btn-block">Place order (<?= format_price($subtotal)?>)</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <aside class="card summary-card" aria-labelledby="summary-heading">
            <div class="card-body">
                <h2 id="summary-heading" class="h5 font-weight-bold mb-3">Order summary</h2>
                <ul class="list-unstyled summary-items">
                    <?php foreach ($items as $item): ?>
                    <li>
                        <span><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8')?> <span class="text-muted">&times; <?= (int)$item['quantity']?></span></span>
                        <span><?= format_price($item['line_total'])?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <dl class="summary-list">
                    <div><dt>Items (<?= $copies?>)</dt><dd><?= format_price($subtotal)?></dd></div>
                    <div><dt>Delivery</dt><dd>Free</dd></div>
                    <div class="summary-total"><dt>Total</dt><dd><?= format_price($subtotal)?></dd></div>
                </dl>
                <a href="cart.php" class="btn btn-link px-0">&larr; Edit cart</a>
            </div>
        </aside>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
