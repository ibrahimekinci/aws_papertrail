<?php

declare(strict_types=1);

/**
 * Container startup database bootstrapper for Paper Trail Books.
 *
 * - Waits cleanly for MySQL reachability
 * - Acquires a MySQL advisory lock (GET_LOCK) across ECS Fargate tasks
 * - Auto-initializes schema + seed data if tables do not exist
 * - Preserves existing data when DB_FORCE_REINIT is not strictly "true"
 * - Drops and re-imports schema + seed data only when DB_FORCE_REINIT="true"
 * - Ensures users.role, php_sessions table, and optional seeded admin account exist
 * - Ensures shop schema (books.price, cart_items, orders, order_items) exists
 * - Ensures customer phone/address and book publisher/edition/stock columns exist
 */

$dbConfigPath = '/var/www/html/includes/db_config.php';
if (!is_file($dbConfigPath)) {
    $dbConfigPath = __DIR__ . '/../includes/db_config.php';
}
require_once $dbConfigPath;

function log_bootstrap(string $level, string $message): void
{
    $ts = gmdate('Y-m-d\TH:i:s\Z');
    fwrite(STDERR, "[$ts] [db_bootstrap] $level: $message" . PHP_EOL);
}

function get_core_tables(): array
{
    return [
        'authors',
        'books',
        'book_authors',
        'categories',
        'favorites',
        'promoted_books',
        'reviews',
        'users',
        'user_credentials',
    ];
}

/**
 * Shop tables are created by ensure_shop_tables(), not by the SQL seed, so they are
 * not part of the "core tables" completeness check. Child tables come first so the
 * drop order is safe on its own.
 */
function get_shop_tables(): array
{
    return [
        'order_items',
        'orders',
        'cart_items',
    ];
}

function column_exists(mysqli $mysqli, string $dbName, string $table, string $column): bool
{
    $stmt = $mysqli->prepare(
        'SELECT 1 FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ? LIMIT 1'
    );
    $stmt->bind_param('sss', $dbName, $table, $column);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res && $res->fetch_row() !== null;
    $stmt->close();

    return $exists;
}

/**
 * Idempotent shop migration, safe to run on every container start:
 * - adds books.price once and gives existing books demo prices only at that moment,
 *   so prices an admin sets later are never overwritten
 * - creates cart_items, orders and order_items (with foreign keys) if they are missing
 */
function ensure_shop_tables(mysqli $mysqli, string $dbName): void
{
    if (!column_exists($mysqli, $dbName, 'books', 'price')) {
        $mysqli->query(
            "ALTER TABLE `books` ADD COLUMN `price` decimal(8,2) NOT NULL DEFAULT '29.95' AFTER `isbn`"
        );
        // Spread demo prices across the catalogue so the shop doesn't look flat.
        $mysqli->query(
            'UPDATE `books` SET `price` = ELT((`id` % 8) + 1, 24.95, 29.95, 34.95, 39.95, 44.95, 49.95, 54.95, 19.95)'
        );
        log_bootstrap('INFO', 'Added books.price column and assigned demo prices to existing books.');
    }

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS `cart_items` ('
        . ' `id` int NOT NULL AUTO_INCREMENT,'
        . ' `user_id` int NOT NULL,'
        . ' `book_id` int NOT NULL,'
        . ' `quantity` int NOT NULL DEFAULT 1,'
        . ' `created_at` datetime DEFAULT CURRENT_TIMESTAMP,'
        . ' `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,'
        . ' PRIMARY KEY (`id`),'
        . ' UNIQUE KEY `uq_cart_user_book` (`user_id`, `book_id`),'
        . ' KEY `idx_cart_book` (`book_id`),'
        . ' CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,'
        . ' CONSTRAINT `fk_cart_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE,'
        . ' CONSTRAINT `chk_cart_quantity` CHECK (`quantity` BETWEEN 1 AND 20)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS `orders` ('
        . ' `id` int NOT NULL AUTO_INCREMENT,'
        . ' `user_id` int NOT NULL,'
        . ' `customer_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,'
        . ' `address` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,'
        . ' `total` decimal(10,2) NOT NULL,'
        . " `status` enum('placed','shipped','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'placed',"
        . ' `created_at` datetime DEFAULT CURRENT_TIMESTAMP,'
        . ' `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,'
        . ' PRIMARY KEY (`id`),'
        . ' KEY `idx_orders_user` (`user_id`),'
        . ' KEY `idx_orders_status` (`status`),'
        . ' CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // order_items keeps its own title/unit_price snapshot, so deleting a book later
    // only nulls book_id and the order history stays intact.
    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS `order_items` ('
        . ' `id` int NOT NULL AUTO_INCREMENT,'
        . ' `order_id` int NOT NULL,'
        . ' `book_id` int DEFAULT NULL,'
        . ' `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,'
        . ' `unit_price` decimal(8,2) NOT NULL,'
        . ' `quantity` int NOT NULL,'
        . ' PRIMARY KEY (`id`),'
        . ' KEY `idx_order_items_order` (`order_id`),'
        . ' KEY `idx_order_items_book` (`book_id`),'
        . ' CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,'
        . ' CONSTRAINT `fk_order_items_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE SET NULL'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

/**
 * Idempotent columns from the scenario that the original seed schema lacked:
 * customer contact number and shipping address, and book publisher, edition and stock.
 * Existing rows get NULL contact details, NULL publisher/edition and a demo stock of 10.
 */
function ensure_customer_and_catalog_columns(mysqli $mysqli, string $dbName): void
{
    $columns = [
        ['users', 'phone', "ALTER TABLE `users` ADD COLUMN `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `email`"],
        ['users', 'address', "ALTER TABLE `users` ADD COLUMN `address` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `phone`"],
        ['books', 'publisher', "ALTER TABLE `books` ADD COLUMN `publisher` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `isbn`"],
        ['books', 'edition', "ALTER TABLE `books` ADD COLUMN `edition` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `publisher`"],
        ['books', 'stock', "ALTER TABLE `books` ADD COLUMN `stock` int NOT NULL DEFAULT 10 AFTER `price`"],
    ];

    foreach ($columns as [$table, $column, $ddl]) {
        if (!column_exists($mysqli, $dbName, $table, $column)) {
            $mysqli->query($ddl);
            log_bootstrap('INFO', "Added missing {$table}.{$column} column.");
        }
    }
}

function ensure_sessions_table(mysqli $mysqli): void
{
    $mysqli->query(
        'CREATE TABLE IF NOT EXISTS `php_sessions` ('
        . ' `session_id` varchar(128) NOT NULL,'
        . ' `payload` longblob NOT NULL,'
        . ' `expires_at` bigint unsigned NOT NULL,'
        . ' PRIMARY KEY (`session_id`),'
        . ' KEY `idx_expires_at` (`expires_at`)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensure_users_role_column(mysqli $mysqli, string $dbName): void
{
    $stmt = $mysqli->prepare(
        'SELECT 1 FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND column_name = ? LIMIT 1'
    );
    $table = 'users';
    $col = 'role';
    $stmt->bind_param('sss', $dbName, $table, $col);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res && $res->fetch_row() !== null;
    $stmt->close();

    if (!$exists) {
        $mysqli->query(
            "ALTER TABLE `users` ADD COLUMN `role` enum('customer','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'customer' AFTER `email`"
        );
        log_bootstrap('INFO', 'Added missing users.role column.');
    }
}

function ensure_admin_user(mysqli $mysqli): void
{
    $adminEmail = env_str('ADMIN_SEED_EMAIL', '');
    $adminPasswordRaw = getenv('ADMIN_SEED_PASSWORD');
    $adminPassword = $adminPasswordRaw === false ? '' : $adminPasswordRaw;

    if ($adminEmail === '' || $adminPassword === '') {
        log_bootstrap('INFO', 'ADMIN_SEED_EMAIL/ADMIN_SEED_PASSWORD not configured; skipping admin seed.');
        return;
    }

    if (filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('ADMIN_SEED_EMAIL is not a valid email address.');
    }

    $mysqli->begin_transaction();
    try {
        $stmt = $mysqli->prepare(
            'SELECT u.id, u.role, u.is_deleted, uc.password_hash '
            . 'FROM users u '
            . 'LEFT JOIN user_credentials uc ON u.id = uc.user_id '
            . 'WHERE u.email = ? LIMIT 1'
        );
        $stmt->bind_param('s', $adminEmail);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) {
            $adminName = 'Paper Trail Admin';
            $stmtUser = $mysqli->prepare(
                "INSERT INTO users (full_name, email, role, created_at, updated_at) VALUES (?, ?, 'admin', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
            );
            $stmtUser->bind_param('ss', $adminName, $adminEmail);
            $stmtUser->execute();
            $adminId = (int)$stmtUser->insert_id;
            $stmtUser->close();

            $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
            $stmtCred = $mysqli->prepare(
                'INSERT INTO user_credentials (user_id, password_hash, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)'
            );
            $stmtCred->bind_param('is', $adminId, $hash);
            $stmtCred->execute();
            $stmtCred->close();

            $mysqli->commit();
            log_bootstrap('INFO', "Seeded admin account (email={$adminEmail}).");
            return;
        }

        $adminId = (int)$row['id'];
        if (($row['role'] ?? '') !== 'admin' || (int)($row['is_deleted'] ?? 0) !== 0) {
            $stmtUpd = $mysqli->prepare(
                "UPDATE users SET role = 'admin', is_deleted = 0, deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            );
            $stmtUpd->bind_param('i', $adminId);
            $stmtUpd->execute();
            $stmtUpd->close();
        }

        $existingHash = $row['password_hash'] ?? null;
        if (!is_string($existingHash) || $existingHash === '' || !password_verify($adminPassword, $existingHash)) {
            $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
            $stmtCred = $mysqli->prepare(
                'INSERT INTO user_credentials (user_id, password_hash, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP) '
                . 'ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), updated_at = CURRENT_TIMESTAMP'
            );
            $stmtCred->bind_param('is', $adminId, $hash);
            $stmtCred->execute();
            $stmtCred->close();
        }

        $mysqli->commit();
        log_bootstrap('INFO', "Verified seeded admin account (email={$adminEmail}).");
    } catch (Throwable $e) {
        $mysqli->rollback();
        throw $e;
    }
}

function get_existing_core_tables(mysqli $mysqli, string $dbName, array $coreTables): array
{
    $placeholders = implode(',', array_fill(0, count($coreTables), '?'));
    $sql = "SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema = ? AND table_name IN ($placeholders)";
    $stmt = $mysqli->prepare($sql);
    $types = 's' . str_repeat('s', count($coreTables));
    $params = array_merge([$dbName], $coreTables);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $existing = [];
    while ($row = $res->fetch_assoc()) {
        $existing[] = (string)$row['TABLE_NAME'];
    }
    $stmt->close();

    return $existing;
}

function drop_application_tables(mysqli $mysqli, array $coreTables): void
{
    $tablesToDrop = array_merge(get_shop_tables(), $coreTables, ['php_sessions']);
    $mysqli->query('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($tablesToDrop as $table) {
            $mysqli->query("DROP TABLE IF EXISTS `$table`");
        }
    } finally {
        $mysqli->query('SET FOREIGN_KEY_CHECKS = 1');
    }
}

function import_sql_file(mysqli $mysqli, string $sqlPath): void
{
    if (!is_file($sqlPath) || !is_readable($sqlPath)) {
        throw new RuntimeException("SQL seed file is missing or unreadable: $sqlPath");
    }

    $sql = file_get_contents($sqlPath);
    if ($sql === false || trim($sql) === '') {
        throw new RuntimeException("SQL seed file is empty or could not be read: $sqlPath");
    }

    $mysqli->query('SET FOREIGN_KEY_CHECKS = 0');
    try {
        if (!$mysqli->multi_query($sql)) {
            throw new RuntimeException('Failed starting multi_query import: ' . $mysqli->error);
        }

        do {
            if ($result = $mysqli->store_result()) {
                $result->free();
            }
        } while ($mysqli->more_results() && $mysqli->next_result());

        if ($mysqli->errno !== 0) {
            throw new RuntimeException('SQL import failed: ' . $mysqli->error);
        }
    } finally {
        $mysqli->query('SET FOREIGN_KEY_CHECKS = 1');
    }
}

$cfg = getDbConfig();
if ($cfg['host'] === '') {
    log_bootstrap('WARN', 'DB_HOST is not set; skipping database bootstrap.');
    exit(0);
}

if ($cfg['name'] === '' || preg_match('/^[A-Za-z0-9_]+$/', $cfg['name']) !== 1) {
    log_bootstrap('ERROR', 'Invalid DB_NAME format. Only alphanumeric characters and underscores are permitted.');
    exit(1);
}

$forceReinit = strtolower(trim(env_str('DB_FORCE_REINIT', 'false'))) === 'true';
$maxAttempts = max(1, (int)env_str('DB_WAIT_MAX_ATTEMPTS', '30'));
$waitSeconds = max(1, (int)env_str('DB_WAIT_INTERVAL_SECONDS', '2'));
$lockTimeout = max(5, (int)env_str('DB_LOCK_TIMEOUT_SECONDS', '60'));

$sqlPath = env_str('DB_INIT_SQL_PATH', '/usr/local/share/papertrail/papertrail.sql');
if (!is_file($sqlPath)) {
    $sqlPath = __DIR__ . '/../init_db/papertrail.sql';
}

$sslSummary = $cfg['ssl_ca'] !== ''
    ? ($cfg['ssl_verify'] ? 'TLS(VERIFY_IDENTITY)' : 'TLS(NO_VERIFY)')
    : 'plaintext';

log_bootstrap('INFO', sprintf(
    'Starting DB bootstrap (host=%s, port=%d, db=%s, user=%s, transport=%s, force_reinit=%s).',
    $cfg['host'],
    $cfg['port'],
    $cfg['name'],
    $cfg['user'],
    $sslSummary,
    $forceReinit ? 'true' : 'false'
));

$mysqli = null;
for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
    try {
        $mysqli = openMysqliConnection(null, 5, false);
        break;
    } catch (Throwable $e) {
        if ($attempt === $maxAttempts) {
            log_bootstrap('ERROR', "MySQL unreachable after $maxAttempts attempts: " . $e->getMessage());
            exit(1);
        }
        log_bootstrap('INFO', "Waiting for MySQL ($attempt/$maxAttempts): " . $e->getMessage());
        sleep($waitSeconds);
    }
}

if (!$mysqli instanceof mysqli) {
    log_bootstrap('ERROR', 'Failed to obtain MySQL connection handle.');
    exit(1);
}

$lockName = 'papertrail_bootstrap_' . substr(hash('sha256', $cfg['name']), 0, 16);
$lockAcquired = false;

try {
    $stmtLock = $mysqli->prepare('SELECT GET_LOCK(?, ?)');
    $stmtLock->bind_param('si', $lockName, $lockTimeout);
    $stmtLock->execute();
    $resLock = $stmtLock->get_result();
    $rowLock = $resLock ? $resLock->fetch_row() : null;
    $stmtLock->close();

    if (!$rowLock || (int)$rowLock[0] !== 1) {
        throw new RuntimeException("Timed out waiting for MySQL advisory lock '$lockName'.");
    }
    $lockAcquired = true;

    try {
        $mysqli->select_db($cfg['name']);
    } catch (Throwable) {
        log_bootstrap('INFO', "Database '{$cfg['name']}' not selected directly; creating if permitted.");
        $mysqli->query(
            "CREATE DATABASE IF NOT EXISTS `{$cfg['name']}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        $mysqli->select_db($cfg['name']);
    }

    $coreTables = get_core_tables();
    $existingTables = get_existing_core_tables($mysqli, $cfg['name'], $coreTables);
    $existingCount = count($existingTables);
    $expectedCount = count($coreTables);

    if ($forceReinit) {
        log_bootstrap('WARN', 'DB_FORCE_REINIT=true detected! Dropping existing application tables and re-importing schema and seed data.');
        drop_application_tables($mysqli, $coreTables);
        import_sql_file($mysqli, $sqlPath);
        ensure_sessions_table($mysqli);
        ensure_users_role_column($mysqli, $cfg['name']);
        ensure_shop_tables($mysqli, $cfg['name']);
        ensure_customer_and_catalog_columns($mysqli, $cfg['name']);
        ensure_admin_user($mysqli);
        log_bootstrap('WARN', 'Database force re-initialization completed cleanly.');
    } elseif ($existingCount === 0) {
        log_bootstrap('INFO', "Database '{$cfg['name']}' has no application tables. Importing schema and seed data...");
        import_sql_file($mysqli, $sqlPath);
        ensure_sessions_table($mysqli);
        ensure_users_role_column($mysqli, $cfg['name']);
        ensure_shop_tables($mysqli, $cfg['name']);
        ensure_customer_and_catalog_columns($mysqli, $cfg['name']);
        ensure_admin_user($mysqli);
        log_bootstrap('INFO', 'Initial schema import, seed data load, and php_sessions setup completed.');
    } elseif ($existingCount === $expectedCount) {
        ensure_sessions_table($mysqli);
        ensure_users_role_column($mysqli, $cfg['name']);
        ensure_shop_tables($mysqli, $cfg['name']);
        ensure_customer_and_catalog_columns($mysqli, $cfg['name']);
        ensure_admin_user($mysqli);
        log_bootstrap('INFO', "Database '{$cfg['name']}' is already initialized (DB_FORCE_REINIT=false). Existing data preserved; php_sessions verified.");
    } else {
        $missing = array_diff($coreTables, $existingTables);
        throw new RuntimeException(sprintf(
            "Database '%s' is partially initialized (%d/%d core tables exist; missing: %s). Refusing to overwrite while DB_FORCE_REINIT is false.",
            $cfg['name'],
            $existingCount,
            $expectedCount,
            implode(', ', $missing)
        ));
    }
} catch (Throwable $e) {
    log_bootstrap('ERROR', $e->getMessage());
    exit(1);
} finally {
    if ($lockAcquired) {
        try {
            $stmtUnlock = $mysqli->prepare('SELECT RELEASE_LOCK(?)');
            $stmtUnlock->bind_param('s', $lockName);
            $stmtUnlock->execute();
            $stmtUnlock->close();
        } catch (Throwable $unlockErr) {
            log_bootstrap('WARN', 'Failed releasing MySQL advisory lock: ' . $unlockErr->getMessage());
        }
    }
    $mysqli->close();
}

exit(0);
