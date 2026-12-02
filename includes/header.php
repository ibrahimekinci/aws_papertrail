<?php

require_once __DIR__ . '/auth.php';

// Cart badge count for logged-in customers. A failure here must never break the page.
$headerCartCount = 0;
if (isset($_SESSION['user_id']) && !is_admin() && isset($db) && $db instanceof mysqli) {
    try {
        require_once __DIR__ . '/../models/CartModel.php';
        $headerCartCount = (new CartModel($db))->countItems((int)$_SESSION['user_id']);
    } catch (Throwable $e) {
        $headerCartCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= htmlspecialchars(isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' | Paper Trail Books' : 'Paper Trail Books', ENT_QUOTES, 'UTF-8')?>
    </title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%230F172A'/%3E%3Cpath d='M7 8.5C7 7.67 7.67 7 8.5 7H15v18H8.5A1.5 1.5 0 0 1 7 23.5v-15Zm10-1.5h6.5c.83 0 1.5.67 1.5 1.5v15a1.5 1.5 0 0 1-1.5 1.5H17V7Z' fill='%23F59E0B'/%3E%3C/svg%3E" type="image/svg+xml">
    <!-- bs -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">

</head>

<body>

    <!-- nav -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark fixed-top shadow-sm">
        <div class="container">
            <a class="navbar-brand font-weight-bold d-inline-flex align-items-center" href="index.php">
                <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none"
                    stroke="#F59E0B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mr-2"
                    aria-hidden="true">
                    <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                    <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                </svg>
                <span>Paper Trail Books</span>
            </a>

            <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainNav">
                <!-- search -->
                <form class="form-inline mx-auto my-2 my-lg-0 w-50" action="search_results.php" method="GET">
                    <div class="input-group w-100">
                        <input class="form-control" name="q" type="search"
                            placeholder="Search by title, author, or ISBN..." aria-label="Search"
                            value="<?= isset($_GET['q']) ? htmlspecialchars($_GET['q'], ENT_QUOTES, 'UTF-8') : ''?>"
                            required>
                        <div class="input-group-append">
                            <button class="btn btn-primary px-4" type="submit">Search</button>
                        </div>
                    </div>
                </form>

                <!-- profile dropdown -->
                <ul class="navbar-nav ml-auto align-items-lg-center">
                    <?php if (isset($_SESSION['user_id'])): ?>
                    <?php if (is_admin()): ?>
                    <li class="nav-item dropdown mr-lg-2 my-1 my-lg-0">
                        <a class="btn btn-outline-light btn-sm font-weight-bold dropdown-toggle" href="#" id="manageDropdown"
                            role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">Manage</a>
                        <div class="dropdown-menu dropdown-menu-right" aria-labelledby="manageDropdown">
                            <a class="dropdown-item" href="admin_books.php">Books</a>
                            <a class="dropdown-item" href="admin_categories.php">Categories</a>
                            <a class="dropdown-item" href="admin_customers.php">Customers</a>
                            <a class="dropdown-item" href="admin_orders.php">Orders</a>
                        </div>
                    </li>
                    <li class="nav-item mr-lg-2 my-1 my-lg-0">
                        <a class="btn btn-warning btn-sm font-weight-bold text-dark" href="admin.php">+ Add Book</a>
                    </li>
                    <?php else: ?>
                    <li class="nav-item mr-lg-2 my-1 my-lg-0">
                        <a class="btn btn-outline-light btn-sm font-weight-bold nav-cart" href="cart.php"
                            aria-label="Cart, <?= (int)$headerCartCount?> <?= (int)$headerCartCount === 1 ? 'item' : 'items'?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"></path>
                            </svg>
                            <span>Cart</span>
                            <?php if ($headerCartCount > 0): ?>
                            <span class="badge badge-pill badge-cart" aria-hidden="true"><?= (int)$headerCartCount?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <?php endif; ?>

                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle text-white font-weight-bold" href="#" id="accountDropdown"
                            role="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            Hello,
                            <?= htmlspecialchars($_SESSION['full_name'] ?? 'User', ENT_QUOTES, 'UTF-8')?>
                        </a>
                        <div class="dropdown-menu dropdown-menu-right" aria-labelledby="accountDropdown">
                            <a class="dropdown-item" href="profile.php">Profile</a>
                            <?php if (is_admin()): ?>
                            <a class="dropdown-item" href="admin_books.php">Manage Books</a>
                            <a class="dropdown-item" href="admin_orders.php">Manage Orders</a>
                            <?php else: ?>
                            <a class="dropdown-item" href="orders.php">My Orders</a>
                            <?php endif; ?>
                            <a class="dropdown-item" href="favorites.php">My Favourites</a>
                            <a class="dropdown-item" href="my_reviews.php">My Reviews</a>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item text-danger" href="logout.php">Logout</a>
                        </div>
                    </li>
                    <?php
else: ?>

                    <li class="nav-item">
                        <a class="btn btn-outline-light font-weight-bold mt-1" href="login.php">Login / Sign Up</a>
                    </li>
                    <?php
endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- breadcrumbs -->
        <?php if (!empty($breadcrumbs)): ?>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <?php foreach ($breadcrumbs as $crumb): ?>
                <?php if (isset($crumb['active']) && $crumb['active']): ?>
                <li class="breadcrumb-item active" aria-current="page">
                    <?= htmlspecialchars($crumb['label'], ENT_QUOTES, 'UTF-8')?>
                </li>
                <?php
        else: ?>
                <li class="breadcrumb-item">
                    <a href="<?= htmlspecialchars($crumb['url'], ENT_QUOTES, 'UTF-8')?>">
                        <?= htmlspecialchars($crumb['label'], ENT_QUOTES, 'UTF-8')?>
                    </a>
                </li>
                <?php
        endif; ?>
                <?php
    endforeach; ?>
            </ol>
        </nav>
        <?php
endif; ?>

        <!-- flash -->
        <?php if (isset($_SESSION['flash_success'])): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <?= htmlspecialchars($_SESSION['flash_success'], ENT_QUOTES, 'UTF-8')?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <?php unset($_SESSION['flash_success']); ?>
        <?php
endif; ?>

        <?php if (isset($_SESSION['flash_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8')?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <?php unset($_SESSION['flash_error']); ?>
        <?php
endif; ?>

        <!-- content -->