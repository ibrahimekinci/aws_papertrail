<?php

require_once __DIR__ . '/BaseModel.php';

/**
 * Per-user shopping cart stored in cart_items (one row per user + book).
 * Prices are never stored here; they are always read from books at display/checkout time.
 */
class CartModel extends BaseModel
{
    protected string $table = 'cart_items';

    public const MAX_PER_BOOK = 20;

    /**
     * Adds a book to the cart. If it is already there, the quantity is added on top,
     * capped at MAX_PER_BOOK and at the copies in stock. Returns the resulting quantity,
     * or 0 if the book does not exist.
     *
     * @throws DomainException when the book is out of stock (message is safe to show)
     */
    public function add(int $userId, int $bookId, int $quantity = 1): int
    {
        $quantity = max(1, min(self::MAX_PER_BOOK, $quantity));

        try {
            $stmtBook = $this->db->prepare("SELECT stock FROM books WHERE id = ? AND is_deleted = 0 LIMIT 1");
            if (!$stmtBook) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtBook->bind_param("i", $bookId);
            $stmtBook->execute();
            $res = $stmtBook->get_result();
            $book = $res ? $res->fetch_assoc() : null;
            $stmtBook->close();

            if (!$book) {
                return 0;
            }
            $stock = (int)$book['stock'];
            if ($stock <= 0) {
                throw new DomainException('Sorry, this book is out of stock.');
            }

            $max = min(self::MAX_PER_BOOK, $stock);
            $quantity = min($quantity, $max);
            $sql = "INSERT INTO cart_items (user_id, book_id, quantity, created_at)
                    VALUES (?, ?, ?, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE quantity = LEAST(quantity + ?, ?), updated_at = CURRENT_TIMESTAMP";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("iiiii", $userId, $bookId, $quantity, $quantity, $max);
            $stmt->execute();
            $stmt->close();

            return $this->getQuantity($userId, $bookId);
        }
        catch (DomainException $e) {
            throw $e;
        }
        catch (Exception $e) {
            Logger::error("CartModel add", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function getQuantity(int $userId, int $bookId): int
    {
        try {
            $stmt = $this->db->prepare("SELECT quantity FROM cart_items WHERE user_id = ? AND book_id = ? LIMIT 1");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("ii", $userId, $bookId);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            return $row ? (int)$row['quantity'] : 0;
        }
        catch (Exception $e) {
            Logger::error("CartModel getQuantity", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Cart lines with live book data. Books that were soft-deleted are left out.
     */
    public function getItems(int $userId): array
    {
        try {
            $sql = "SELECT ci.book_id, ci.quantity, b.title, b.price, b.stock, b.cover_image_url,
                           (b.price * ci.quantity) AS line_total
                    FROM cart_items ci
                    JOIN books b ON b.id = ci.book_id AND b.is_deleted = 0
                    WHERE ci.user_id = ?
                    ORDER BY ci.created_at ASC, ci.id ASC";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res = $stmt->get_result();

            $items = [];
            while ($row = $res->fetch_assoc()) {
                $items[] = $row;
            }
            $stmt->close();
            return $items;
        }
        catch (Exception $e) {
            Logger::error("CartModel getItems", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /** Total number of copies in the cart (used for the header badge). */
    public function countItems(int $userId): int
    {
        try {
            $sql = "SELECT COALESCE(SUM(ci.quantity), 0) AS total
                    FROM cart_items ci
                    JOIN books b ON b.id = ci.book_id AND b.is_deleted = 0
                    WHERE ci.user_id = ?";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            return $row ? (int)$row['total'] : 0;
        }
        catch (Exception $e) {
            Logger::error("CartModel countItems", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Sets the quantity for a line. 0 or less removes it; anything above MAX_PER_BOOK
     * or the copies in stock is capped. Returns the stored quantity (0 when removed).
     */
    public function setQuantity(int $userId, int $bookId, int $quantity): int
    {
        if ($quantity <= 0) {
            $this->remove($userId, $bookId);
            return 0;
        }

        try {
            $stmtStock = $this->db->prepare("SELECT stock FROM books WHERE id = ? AND is_deleted = 0 LIMIT 1");
            if (!$stmtStock) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtStock->bind_param("i", $bookId);
            $stmtStock->execute();
            $resStock = $stmtStock->get_result();
            $book = $resStock ? $resStock->fetch_assoc() : null;
            $stmtStock->close();

            $stock = $book ? (int)$book['stock'] : 0;
            if ($stock <= 0) {
                // Nothing left to sell: drop the line rather than keep an unbuyable item.
                $this->remove($userId, $bookId);
                return 0;
            }
            $quantity = min(self::MAX_PER_BOOK, $stock, $quantity);
            $sql = "UPDATE cart_items SET quantity = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND book_id = ?";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("iii", $quantity, $userId, $bookId);
            $stmt->execute();
            $stmt->close();
            return $quantity;
        }
        catch (Exception $e) {
            Logger::error("CartModel setQuantity", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function remove(int $userId, int $bookId): bool
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM cart_items WHERE user_id = ? AND book_id = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("ii", $userId, $bookId);
            $stmt->execute();
            $removed = $stmt->affected_rows > 0;
            $stmt->close();
            return $removed;
        }
        catch (Exception $e) {
            Logger::error("CartModel remove", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function create(array $data)
    {
        return $this->add((int)($data['user_id'] ?? 0), (int)($data['book_id'] ?? 0), (int)($data['quantity'] ?? 1));
    }

    public function update(int $id, array $data): bool
    {
        // Cart lines are addressed by user + book, not by id; use setQuantity().
        return false;
    }
}
