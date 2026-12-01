<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/auth.php';
require_admin();

require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/Logger.php';
require_once __DIR__ . '/models/CategoryModel.php';

$categoryModel = new CategoryModel($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "403 Forbidden: Invalid CSRF token.\n";
        exit;
    }

    $action = (string)($_POST['action'] ?? '');
    $id = isset($_POST['category_id']) ? (int)$_POST['category_id'] : 0;
    $name = trim((string)($_POST['name'] ?? ''));
    $adminId = (int)($_SESSION['user_id'] ?? 0);

    try {
        if (in_array($action, ['add', 'rename'], true)) {
            $len = mb_strlen($name);
            if ($len < 2 || $len > CategoryModel::MAX_NAME) {
                throw new DomainException('Category names must be 2 to ' . CategoryModel::MAX_NAME . ' characters.');
            }
        }

        switch ($action) {
            case 'add':
                $newId = $categoryModel->create(['name' => $name]);
                Logger::info('Admin added category ID: ' . $newId . ' (User ID: ' . $adminId . ')');
                $_SESSION['flash_success'] = 'Added the "' . $name . '" category.';
                break;
            case 'rename':
                if ($id <= 0) {
                    throw new DomainException('Invalid category.');
                }
                $categoryModel->update($id, ['name' => $name]);
                Logger::info('Admin renamed category ID: ' . $id . ' (User ID: ' . $adminId . ')');
                $_SESSION['flash_success'] = 'Category renamed to "' . $name . '".';
                break;
            case 'delete':
                if ($id <= 0 || !$categoryModel->deleteIfUnused($id)) {
                    throw new DomainException('That category was not found.');
                }
                Logger::info('Admin deleted category ID: ' . $id . ' (User ID: ' . $adminId . ')');
                $_SESSION['flash_success'] = 'Category deleted.';
                break;
            default:
                throw new DomainException('Invalid request.');
        }
    } catch (DomainException $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    } catch (Throwable $e) {
        Logger::error('admin_categories.php ' . $action . ' failed', $e);
        $_SESSION['flash_error'] = 'Could not save the category. Please try again.';
    }

    header('Location: admin_categories.php');
    exit;
}

$categories = [];
$error = '';
try {
    $categories = $categoryModel->getAllWithBookCounts();
} catch (Exception $e) {
    $error = 'Unable to load categories.';
}

$pageTitle = 'Manage Categories (Admin)';
$breadcrumbs = [
    ['label' => 'Home', 'url' => 'index.php'],
    ['label' => 'Manage Categories', 'url' => 'admin_categories.php', 'active' => true],
];

require_once __DIR__ . '/includes/header.php';
$csrf = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
?>

<div class="page-head">
    <h1 class="page-title">Categories</h1>
    <p class="text-muted mb-0">Customers browse books by these categories on the home page.</p>
</div>

<?php if ($error !== ''): ?>
<div class="alert alert-danger shadow-sm border-0"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8')?></div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8 mb-4">
        <div class="card admin-table">
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Books</th>
                            <th scope="col"><span class="sr-only">Delete</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): $cid = (int)$cat['id']; $count = (int)$cat['book_count']; ?>
                        <tr>
                            <td data-label="Name">
                                <form action="admin_categories.php" method="POST" class="inline-edit">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf?>">
                                    <input type="hidden" name="action" value="rename">
                                    <input type="hidden" name="category_id" value="<?= $cid?>">
                                    <label for="cat-<?= $cid?>" class="sr-only">Name for <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8')?></label>
                                    <input type="text" id="cat-<?= $cid?>" name="name" class="form-control form-control-sm" required
                                        minlength="2" maxlength="<?= CategoryModel::MAX_NAME?>"
                                        value="<?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8')?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Rename</button>
                                </form>
                            </td>
                            <td data-label="Books">
                                <a href="index.php?category=<?= $cid?>"><?= $count?> <?= $count === 1 ? 'book' : 'books'?></a>
                            </td>
                            <td data-label="Delete" class="text-nowrap">
                                <?php if ($count === 0): ?>
                                <form action="admin_categories.php" method="POST" class="d-inline"
                                    onsubmit="return confirm('Delete this category?');">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="category_id" value="<?= $cid?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                                <?php else: ?>
                                <span class="small text-muted">In use</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($categories) && $error === ''): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">No categories yet. Add one on the right.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-body">
                <h2 class="h5 font-weight-bold mb-3">Add a category</h2>
                <form action="admin_categories.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrf?>">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group">
                        <label for="new-category" class="font-weight-bold">Name</label>
                        <input type="text" id="new-category" name="name" class="form-control" required
                            minlength="2" maxlength="<?= CategoryModel::MAX_NAME?>" placeholder="e.g. Game Development">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Add category</button>
                </form>
                <p class="small text-muted mt-3 mb-0">A category can only be deleted when no books use it. Move its books first from the book's Edit page.</p>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
