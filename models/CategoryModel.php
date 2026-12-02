<?php

require_once __DIR__ . '/BaseModel.php';

/**
 * Book categories for the admin "Categories" page.
 * Names are unique (case-insensitive under utf8mb4_unicode_ci).
 */
class CategoryModel extends BaseModel
{
    protected string $table = 'categories';

    public const MAX_NAME = 100;

    /** Active categories with how many books use each one. */
    public function getAllWithBookCounts(): array
    {
        try {
            $sql = "SELECT c.id, c.name, COUNT(b.id) AS book_count
                    FROM categories c
                    LEFT JOIN books b ON b.category_id = c.id AND b.is_deleted = 0
                    WHERE c.is_deleted = 0
                    GROUP BY c.id, c.name
                    ORDER BY c.name ASC";
            $res = $this->db->query($sql);
            if (!$res) {
                throw new Exception("Query failed: " . $this->db->error);
            }
            $rows = [];
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
            return $rows;
        }
        catch (Exception $e) {
            Logger::error("CategoryModel getAllWithBookCounts", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Adds a category. If a previously deleted category had this name, it is brought back.
     *
     * @throws DomainException when an active category already has this name
     */
    public function create(array $data)
    {
        $name = trim((string)($data['name'] ?? ''));
        try {
            $existing = $this->findByName($name);
            if ($existing && (int)$existing['is_deleted'] === 0) {
                throw new DomainException('A category called "' . $existing['name'] . '" already exists.');
            }
            if ($existing) {
                $stmt = $this->db->prepare("UPDATE categories SET name = ?, is_deleted = 0, deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $id = (int)$existing['id'];
                $stmt->bind_param("si", $name, $id);
                $stmt->execute();
                $stmt->close();
                return $id;
            }

            $stmt = $this->db->prepare("INSERT INTO categories (name, created_at, updated_at) VALUES (?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("s", $name);
            $stmt->execute();
            $id = (int)$stmt->insert_id;
            $stmt->close();
            return $id;
        }
        catch (DomainException $e) {
            throw $e;
        }
        catch (Exception $e) {
            Logger::error("CategoryModel create", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Renames a category.
     *
     * @throws DomainException when another category already has this name
     */
    public function update(int $id, array $data): bool
    {
        $name = trim((string)($data['name'] ?? ''));
        try {
            $existing = $this->findByName($name);
            if ($existing && (int)$existing['id'] !== $id) {
                if ((int)$existing['is_deleted'] === 0) {
                    throw new DomainException('A category called "' . $existing['name'] . '" already exists.');
                }
                // A deleted category is holding this name; free it up.
                $stmtFree = $this->db->prepare("DELETE FROM categories WHERE id = ? AND is_deleted = 1");
                $oldId = (int)$existing['id'];
                $stmtFree->bind_param("i", $oldId);
                $stmtFree->execute();
                $stmtFree->close();
            }

            $stmt = $this->db->prepare("UPDATE categories SET name = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND is_deleted = 0");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("si", $name, $id);
            $stmt->execute();
            $stmt->close();
            return true;
        }
        catch (DomainException $e) {
            throw $e;
        }
        catch (Exception $e) {
            Logger::error("CategoryModel update", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Deletes a category that no books use.
     *
     * @throws DomainException when books still use it (message is safe to show)
     */
    public function deleteIfUnused(int $id): bool
    {
        try {
            $stmtCount = $this->db->prepare("SELECT COUNT(*) AS n FROM books WHERE category_id = ? AND is_deleted = 0");
            if (!$stmtCount) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtCount->bind_param("i", $id);
            $stmtCount->execute();
            $n = (int)$stmtCount->get_result()->fetch_assoc()['n'];
            $stmtCount->close();

            if ($n > 0) {
                throw new DomainException('This category still has ' . $n . ' ' . ($n === 1 ? 'book' : 'books') . '. Move ' . ($n === 1 ? 'it' : 'them') . ' to another category first.');
            }

            $stmt = $this->db->prepare("DELETE FROM categories WHERE id = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $deleted = $stmt->affected_rows > 0;
            $stmt->close();
            return $deleted;
        }
        catch (DomainException $e) {
            throw $e;
        }
        catch (Exception $e) {
            Logger::error("CategoryModel deleteIfUnused", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    private function findByName(string $name): ?array
    {
        $stmt = $this->db->prepare("SELECT id, name, is_deleted FROM categories WHERE name = ? LIMIT 1");
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $this->db->error);
        }
        $stmt->bind_param("s", $name);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}
