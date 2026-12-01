<?php

require_once __DIR__ . '/BaseModel.php';

/**
 * Orders placed through the demo checkout. No payment data is ever stored.
 */
class OrderModel extends BaseModel
{
    protected string $table = 'orders';

    public const STATUSES = ['placed', 'shipped', 'completed', 'cancelled'];

    /**
     * Turns the user's cart into an order inside one transaction.
     * Prices and titles are copied from the books table at this moment; nothing
     * price-related is accepted from the browser.
     *
     * @throws DomainException when the cart is empty (message is safe to show)
     */
    public function createFromCart(int $userId, string $customerName, string $address): int
    {
        $this->db->begin_transaction();
        try {
            // Lock the cart rows so a double submit can't create two orders from one cart.
            $sql = "SELECT ci.book_id, ci.quantity, b.title, b.price, b.stock
                    FROM cart_items ci
                    JOIN books b ON b.id = ci.book_id AND b.is_deleted = 0
                    WHERE ci.user_id = ?
                    ORDER BY ci.id ASC
                    FOR UPDATE";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $lines = [];
            while ($row = $res->fetch_assoc()) {
                $lines[] = $row;
            }
            $stmt->close();

            if (empty($lines)) {
                throw new DomainException('Your cart is empty.');
            }

            // Stock rows are locked by FOR UPDATE above, so this check can't race another checkout.
            foreach ($lines as $line) {
                if ((int)$line['quantity'] > (int)$line['stock']) {
                    $left = max(0, (int)$line['stock']);
                    throw new DomainException($left === 0
                        ? '"' . $line['title'] . '" just sold out. Please remove it from your cart.'
                        : 'Only ' . $left . ' of "' . $line['title'] . '" left. Please lower the quantity in your cart.');
                }
            }

            // Work in cents to avoid floating point drift.
            $totalCents = 0;
            foreach ($lines as $line) {
                $totalCents += (int)round((float)$line['price'] * 100) * (int)$line['quantity'];
            }
            $total = number_format($totalCents / 100, 2, '.', '');

            $stmtOrder = $this->db->prepare(
                "INSERT INTO orders (user_id, customer_name, address, total, status, created_at)
                 VALUES (?, ?, ?, ?, 'placed', CURRENT_TIMESTAMP)"
            );
            if (!$stmtOrder) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtOrder->bind_param("isss", $userId, $customerName, $address, $total);
            $stmtOrder->execute();
            $orderId = (int)$stmtOrder->insert_id;
            $stmtOrder->close();

            $stmtItem = $this->db->prepare(
                "INSERT INTO order_items (order_id, book_id, title, unit_price, quantity) VALUES (?, ?, ?, ?, ?)"
            );
            if (!$stmtItem) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            foreach ($lines as $line) {
                $bookId = (int)$line['book_id'];
                $title = (string)$line['title'];
                $unitPrice = (string)$line['price'];
                $qty = (int)$line['quantity'];
                $stmtItem->bind_param("iissi", $orderId, $bookId, $title, $unitPrice, $qty);
                $stmtItem->execute();
            }
            $stmtItem->close();

            $stmtStock = $this->db->prepare("UPDATE books SET stock = stock - ? WHERE id = ?");
            if (!$stmtStock) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            foreach ($lines as $line) {
                $qty = (int)$line['quantity'];
                $bookId = (int)$line['book_id'];
                $stmtStock->bind_param("ii", $qty, $bookId);
                $stmtStock->execute();
            }
            $stmtStock->close();

            $stmtClear = $this->db->prepare("DELETE FROM cart_items WHERE user_id = ?");
            if (!$stmtClear) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtClear->bind_param("i", $userId);
            $stmtClear->execute();
            $stmtClear->close();

            $this->db->commit();
            Logger::info('Order placed ID: ' . $orderId . ' (User ID: ' . $userId . ')');
            return $orderId;
        }
        catch (DomainException $e) {
            $this->db->rollback();
            throw $e;
        }
        catch (Throwable $e) {
            $this->db->rollback();
            Logger::error("OrderModel createFromCart", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /** A customer's own orders, newest first, each with an 'items' array. */
    public function getByUser(int $userId): array
    {
        try {
            $stmt = $this->db->prepare(
                "SELECT id, customer_name, address, total, status, created_at
                 FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC"
            );
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $orders = $this->fetchAllRows($stmt);

            return $this->attachItems($orders);
        }
        catch (Exception $e) {
            Logger::error("OrderModel getByUser", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /** Every order with the customer's account name and email, newest first. */
    public function getAllWithCustomers(string $status = ''): array
    {
        try {
            $sql = "SELECT o.id, o.user_id, o.customer_name, o.address, o.total, o.status, o.created_at,
                           u.full_name AS account_name, u.email AS account_email
                    FROM orders o
                    JOIN users u ON u.id = o.user_id";
            if ($status !== '' && in_array($status, self::STATUSES, true)) {
                $stmt = $this->db->prepare($sql . " WHERE o.status = ? ORDER BY o.created_at DESC, o.id DESC");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $stmt->bind_param("s", $status);
            } else {
                $stmt = $this->db->prepare($sql . " ORDER BY o.created_at DESC, o.id DESC");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
            }
            $stmt->execute();
            $orders = $this->fetchAllRows($stmt);

            return $this->attachItems($orders);
        }
        catch (Exception $e) {
            Logger::error("OrderModel getAllWithCustomers", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Changes an order's status. Only the four known statuses are allowed.
     * Cancelling puts the copies back in stock, and a cancelled order is final
     * (reopening it could oversell books that were since bought by someone else).
     * Returns false if the status is invalid or the order does not exist.
     *
     * @throws DomainException when trying to reopen a cancelled order (message is safe to show)
     */
    public function updateStatus(int $orderId, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true) || $orderId <= 0) {
            return false;
        }

        $this->db->begin_transaction();
        try {
            $stmtCheck = $this->db->prepare("SELECT status FROM orders WHERE id = ? LIMIT 1 FOR UPDATE");
            if (!$stmtCheck) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtCheck->bind_param("i", $orderId);
            $stmtCheck->execute();
            $res = $stmtCheck->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmtCheck->close();
            if (!$row) {
                $this->db->rollback();
                return false;
            }

            $current = (string)$row['status'];
            if ($current === $status) {
                $this->db->commit();
                return true;
            }
            if ($current === 'cancelled') {
                throw new DomainException('Order #' . $orderId . ' is cancelled and cannot be reopened.');
            }

            $stmt = $this->db->prepare("UPDATE orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("si", $status, $orderId);
            $stmt->execute();
            $stmt->close();

            if ($status === 'cancelled') {
                $stmtRestock = $this->db->prepare(
                    "UPDATE books b JOIN order_items oi ON oi.book_id = b.id
                     SET b.stock = b.stock + oi.quantity
                     WHERE oi.order_id = ?"
                );
                if (!$stmtRestock) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $stmtRestock->bind_param("i", $orderId);
                $stmtRestock->execute();
                $stmtRestock->close();
            }

            $this->db->commit();
            return true;
        }
        catch (DomainException $e) {
            $this->db->rollback();
            throw $e;
        }
        catch (Exception $e) {
            $this->db->rollback();
            Logger::error("OrderModel updateStatus", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    private function fetchAllRows(mysqli_stmt $stmt): array
    {
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }

    /** Loads order_items for the given orders in one query and nests them under 'items'. */
    private function attachItems(array $orders): array
    {
        if (empty($orders)) {
            return [];
        }

        $ids = array_map(static fn($o) => (int)$o['id'], $orders);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT order_id, book_id, title, unit_price, quantity
             FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC"
        );
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $this->db->error);
        }
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();

        $byOrder = [];
        foreach ($this->fetchAllRows($stmt) as $item) {
            $byOrder[(int)$item['order_id']][] = $item;
        }

        foreach ($orders as &$order) {
            $order['items'] = $byOrder[(int)$order['id']] ?? [];
        }
        unset($order);

        return $orders;
    }

    public function create(array $data)
    {
        return $this->createFromCart(
            (int)($data['user_id'] ?? 0),
            (string)($data['customer_name'] ?? ''),
            (string)($data['address'] ?? '')
        );
    }

    public function update(int $id, array $data): bool
    {
        return $this->updateStatus($id, (string)($data['status'] ?? ''));
    }
}
