<?php

require_once __DIR__ . '/BaseModel.php';

class BookModel extends BaseModel
{
    protected string $table = 'books';

    public const DEFAULT_PRICE = 29.95;
    public const MIN_PRICE = 0.01;
    public const MAX_PRICE = 9999.00;

    public function create(array $data)
    {
        $sql = "INSERT INTO books (title, description, cover_image_url, category_id, publication_year, isbn, price, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
        $stmt = $this->db->prepare($sql);
        if (!$stmt)
            throw new Exception("Prepare failed: " . $this->db->error);

        $price = isset($data['price']) ? (float)$data['price'] : self::DEFAULT_PRICE;
        $stmt->bind_param("sssissd",
            $data['title'], $data['description'], $data['cover_image_url'],
            $data['category_id'], $data['publication_year'], $data['isbn'], $price
        );
        $stmt->execute();
        return $stmt->insert_id;
    }

    public function update(int $id, array $data): bool
    {
        return false;
    }

    public function getPromotedBooks(int $limit = 4): array
    {
        try {
            // load basic info
            $sql = "SELECT b.id, b.title, b.cover_image_url, b.description, b.price,
                           GROUP_CONCAT(DISTINCT a.full_name SEPARATOR ', ') as author_name,
                           IFNULL(AVG(r.rating), 0) as avg_rating,
                           COUNT(DISTINCT r.id) as review_count
                    FROM books b
                    JOIN promoted_books pb ON b.id = pb.book_id
                    LEFT JOIN book_authors ba ON b.id = ba.book_id
                    LEFT JOIN authors a ON ba.author_id = a.id AND a.is_deleted = 0
                    LEFT JOIN reviews r ON b.id = r.book_id AND r.is_deleted = 0
                    WHERE b.is_deleted = 0
                    GROUP BY b.id, b.title, b.cover_image_url, b.description, b.price, pb.display_order
                    ORDER BY pb.display_order ASC
                    LIMIT ?";
            $stmt = $this->db->prepare($sql);
            if (!$stmt)
                throw new Exception("Prepare failed: " . $this->db->error);

            $stmt->bind_param("i", $limit);
            $stmt->execute();
            $result = $stmt->get_result();

            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            return $data;
        }
        catch (Exception $e) {
            Logger::error("BookModel getPromotedBooks", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function getAllCategories(): array
    {
        try {
            $sql = "SELECT id, name FROM categories WHERE is_deleted = 0 ORDER BY name ASC";
            $res = $this->db->query($sql);
            $cats = [];
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $cats[] = $r;
                }
            }
            return $cats;
        }
        catch (Exception $e) {
            Logger::error("BookModel getAllCategories", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function getBooksFiltered(string $query = '', int $categoryId = 0, string $sort = 'Top Rated', int $userId = 0): array
    {
        $data = ['total' => 0, 'books' => []];
        try {
            $where = "b.is_deleted = 0";

            if (!empty($query)) {
                $where .= " AND (b.title LIKE ? OR a.full_name LIKE ? OR b.isbn LIKE ?)";
            }
            if ($categoryId > 0) {
                $where .= " AND b.category_id = ?";
            }

            $joins = "FROM books b
                      LEFT JOIN book_authors ba ON b.id = ba.book_id
                      LEFT JOIN authors a ON ba.author_id = a.id AND a.is_deleted = 0
                      LEFT JOIN reviews r ON b.id = r.book_id AND r.is_deleted = 0";

            $orderClause = "ORDER BY b.created_at DESC";
            if ($sort === 'Top Rated') {
                $orderClause = "ORDER BY avg_rating DESC, review_count DESC";
            }
            elseif ($sort === 'A-Z') {
                $orderClause = "ORDER BY b.title ASC";
            }

            $favoritedSelect = $userId > 0 ? ", (SELECT COUNT(*) FROM favorites f WHERE f.book_id = b.id AND f.user_id = $userId AND f.is_deleted = 0) as is_favorited" : ", 0 as is_favorited";

            $sqlBooks = "SELECT b.id, b.title, b.cover_image_url, b.description, b.publication_year, b.price,
                                GROUP_CONCAT(DISTINCT a.full_name SEPARATOR ', ') as author_name,
                                IFNULL(AVG(r.rating), 0) as avg_rating,
                                COUNT(DISTINCT r.id) as review_count
                                $favoritedSelect
                         $joins
                         WHERE $where
                         GROUP BY b.id, b.title, b.cover_image_url, b.description, b.publication_year, b.price
                         $orderClause";

            $stmtB = $this->db->prepare($sqlBooks);
            if (!$stmtB)
                throw new Exception("Prepare failed on distinct data query: " . $this->db->error);

            if (!empty($query) && $categoryId > 0) {
                $qStr = '%' . $query . '%';
                $stmtB->bind_param("sssi", $qStr, $qStr, $qStr, $categoryId);
            }
            elseif (!empty($query)) {
                $qStr = '%' . $query . '%';
                $stmtB->bind_param("sss", $qStr, $qStr, $qStr);
            }
            elseif ($categoryId > 0) {
                $stmtB->bind_param("i", $categoryId);
            }

            $stmtB->execute();
            $resB = $stmtB->get_result();
            while ($rowB = $resB->fetch_assoc()) {
                $data['books'][] = $rowB;
            }

            $data['total'] = count($data['books']);
            return $data;
        }
        catch (Exception $e) {
            Logger::error("BookModel getBooksFiltered", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function getBookDetail(int $bookId, int $userId = 0): ?array
    {
        try {
            $favoritedSelect = $userId > 0 ? ", (SELECT COUNT(*) FROM favorites f WHERE f.book_id = b.id AND f.user_id = $userId AND f.is_deleted = 0) as is_favorited" : ", 0 as is_favorited";

            $sql = "SELECT b.*, c.name AS category_name $favoritedSelect
                    FROM books b
                    LEFT JOIN categories c ON b.category_id = c.id AND c.is_deleted = 0
                    WHERE b.id = ? AND b.is_deleted = 0 LIMIT 1";
            $stmt = $this->db->prepare($sql);
            if (!$stmt)
                throw new Exception("Prepare failed: " . $this->db->error);

            $stmt->bind_param("i", $bookId);
            $stmt->execute();
            $result = $stmt->get_result();
            return $result->fetch_assoc() ?: null;
        }
        catch (Exception $e) {
            Logger::error("BookModel getBookDetail", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function getAuthorsForBook(int $bookId): array
    {
        try {
            $sql = "SELECT a.* 
                    FROM authors a
                    JOIN book_authors ba ON a.id = ba.author_id
                    WHERE ba.book_id = ? AND a.is_deleted = 0
                    ORDER BY ba.display_order ASC";
            $stmt = $this->db->prepare($sql);
            if (!$stmt)
                throw new Exception("Prepare failed: " . $this->db->error);

            $stmt->bind_param("i", $bookId);
            $stmt->execute();
            $result = $stmt->get_result();

            $data = [];
            while ($row = $result->fetch_assoc()) {
                $data[] = $row;
            }
            return $data;
        }
        catch (Exception $e) {
            Logger::error("BookModel getAuthorsForBook", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function getAllAuthors(): array
    {
        try {
            $sql = "SELECT id, full_name FROM authors WHERE is_deleted = 0 ORDER BY full_name ASC";
            $res = $this->db->query($sql);
            $authors = [];
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $authors[] = $row;
                }
            }
            return $authors;
        }
        catch (Exception $e) {
            Logger::error("BookModel getAllAuthors", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function isbnExists(string $isbn): bool
    {
        try {
            $sql = "SELECT 1 FROM books WHERE isbn = ? LIMIT 1";
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("s", $isbn);
            $stmt->execute();
            $res = $stmt->get_result();
            $exists = $res && $res->fetch_row() !== null;
            $stmt->close();
            return $exists;
        }
        catch (Exception $e) {
            Logger::error("BookModel isbnExists", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Inserts a new book and links existing and/or newly created authors inside a transaction.
     *
     * @param array{title:string, description:?string, cover_image_url:?string, category_id:?int, publication_year:?int, isbn:?string, price?:float} $data
     * @param int[] $authorIds
     */
    public function createBookWithAuthors(array $data, array $authorIds = [], string $newAuthorName = ''): int
    {
        $title = trim((string)($data['title'] ?? ''));
        $description = isset($data['description']) && trim((string)$data['description']) !== ''
            ? trim((string)$data['description'])
            : null;
        $coverUrl = isset($data['cover_image_url']) && trim((string)$data['cover_image_url']) !== ''
            ? trim((string)$data['cover_image_url'])
            : null;
        $categoryId = isset($data['category_id']) && (int)$data['category_id'] > 0
            ? (int)$data['category_id']
            : null;
        $pubYear = isset($data['publication_year']) && (int)$data['publication_year'] > 0
            ? (int)$data['publication_year']
            : null;
        $isbn = isset($data['isbn']) && trim((string)$data['isbn']) !== ''
            ? trim((string)$data['isbn'])
            : null;
        $price = isset($data['price']) ? round((float)$data['price'], 2) : self::DEFAULT_PRICE;
        if ($price < self::MIN_PRICE || $price > self::MAX_PRICE) {
            throw new InvalidArgumentException('Price must be between 0.01 and 9999.');
        }
        $newAuthor = trim($newAuthorName);

        $this->db->begin_transaction();
        try {
            $sqlBook = "INSERT INTO books (title, description, cover_image_url, category_id, publication_year, isbn, price, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
            $stmtBook = $this->db->prepare($sqlBook);
            if (!$stmtBook) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtBook->bind_param("sssiisd", $title, $description, $coverUrl, $categoryId, $pubYear, $isbn, $price);
            $stmtBook->execute();
            $bookId = (int)$stmtBook->insert_id;
            $stmtBook->close();

            $resolvedAuthorIds = [];
            foreach ($authorIds as $aid) {
                $aidInt = (int)$aid;
                if ($aidInt > 0 && !in_array($aidInt, $resolvedAuthorIds, true)) {
                    $resolvedAuthorIds[] = $aidInt;
                }
            }

            if ($newAuthor !== '') {
                $stmtFindAuthor = $this->db->prepare(
                    "SELECT id FROM authors WHERE LOWER(full_name) = LOWER(?) AND is_deleted = 0 LIMIT 1"
                );
                if (!$stmtFindAuthor) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $stmtFindAuthor->bind_param("s", $newAuthor);
                $stmtFindAuthor->execute();
                $resAuthor = $stmtFindAuthor->get_result();
                $existingAuthor = $resAuthor ? $resAuthor->fetch_assoc() : null;
                $stmtFindAuthor->close();

                if ($existingAuthor) {
                    $newAuthorId = (int)$existingAuthor['id'];
                } else {
                    $stmtAddAuthor = $this->db->prepare(
                        "INSERT INTO authors (full_name, created_at, updated_at) VALUES (?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
                    );
                    if (!$stmtAddAuthor) {
                        throw new Exception("Prepare failed: " . $this->db->error);
                    }
                    $stmtAddAuthor->bind_param("s", $newAuthor);
                    $stmtAddAuthor->execute();
                    $newAuthorId = (int)$stmtAddAuthor->insert_id;
                    $stmtAddAuthor->close();
                }

                if ($newAuthorId > 0 && !in_array($newAuthorId, $resolvedAuthorIds, true)) {
                    $resolvedAuthorIds[] = $newAuthorId;
                }
            }

            if (!empty($resolvedAuthorIds)) {
                $stmtLink = $this->db->prepare(
                    "INSERT INTO book_authors (book_id, author_id, display_order) VALUES (?, ?, ?)"
                );
                if (!$stmtLink) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $order = 1;
                foreach ($resolvedAuthorIds as $aid) {
                    $stmtLink->bind_param("iii", $bookId, $aid, $order);
                    $stmtLink->execute();
                    $order++;
                }
                $stmtLink->close();
            }

            $this->db->commit();
            return $bookId;
        }
        catch (Throwable $e) {
            $this->db->rollback();
            Logger::error("BookModel createBookWithAuthors", $e);
            throw $e;
        }
    }

    /**
     * Permanently deletes a book and dependent rows inside a transaction.
     * Returns the deleted book metadata (including cover_image_url) or null if not found.
     *
     * @return array{id:int, title:string, cover_image_url:?string}|null
     */
    public function deleteBookHard(int $bookId): ?array
    {
        try {
            $stmtGet = $this->db->prepare("SELECT id, title, cover_image_url FROM books WHERE id = ? LIMIT 1");
            if (!$stmtGet) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtGet->bind_param("i", $bookId);
            $stmtGet->execute();
            $res = $stmtGet->get_result();
            $book = $res ? $res->fetch_assoc() : null;
            $stmtGet->close();

            if (!$book) {
                return null;
            }

            $this->db->begin_transaction();
            try {
                foreach (['book_authors', 'favorites', 'reviews', 'promoted_books'] as $childTable) {
                    $stmtChild = $this->db->prepare("DELETE FROM {$childTable} WHERE book_id = ?");
                    if (!$stmtChild) {
                        throw new Exception("Prepare failed: " . $this->db->error);
                    }
                    $stmtChild->bind_param("i", $bookId);
                    $stmtChild->execute();
                    $stmtChild->close();
                }

                $stmtBook = $this->db->prepare("DELETE FROM books WHERE id = ?");
                if (!$stmtBook) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $stmtBook->bind_param("i", $bookId);
                $stmtBook->execute();
                $stmtBook->close();

                $this->db->commit();
                return [
                    'id' => (int)$book['id'],
                    'title' => (string)$book['title'],
                    'cover_image_url' => $book['cover_image_url'] !== null ? (string)$book['cover_image_url'] : null,
                ];
            }
            catch (Throwable $e) {
                $this->db->rollback();
                throw $e;
            }
        }
        catch (Throwable $e) {
            Logger::error("BookModel deleteBookHard", $e);
            throw new Exception("A database error occurred while deleting the book.");
        }
    }
}