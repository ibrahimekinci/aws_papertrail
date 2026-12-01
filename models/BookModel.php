<?php

require_once __DIR__ . '/BaseModel.php';

class BookModel extends BaseModel
{
    protected string $table = 'books';

    public const DEFAULT_PRICE = 29.95;
    public const MIN_PRICE = 0.01;
    public const MAX_PRICE = 9999.00;
    public const DEFAULT_STOCK = 10;
    public const MAX_STOCK = 99999;
    public const LOW_STOCK = 3;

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

            $sqlBooks = "SELECT b.id, b.title, b.cover_image_url, b.description, b.publication_year, b.price, b.stock,
                                GROUP_CONCAT(DISTINCT a.full_name SEPARATOR ', ') as author_name,
                                IFNULL(AVG(r.rating), 0) as avg_rating,
                                COUNT(DISTINCT r.id) as review_count
                                $favoritedSelect
                         $joins
                         WHERE $where
                         GROUP BY b.id, b.title, b.cover_image_url, b.description, b.publication_year, b.price, b.stock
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
     * Cleans and checks the editable book fields shared by add and edit.
     *
     * @return array{title:string, description:?string, category_id:?int, publication_year:?int, isbn:?string,
     *               publisher:?string, edition:?string, price:float, stock:int}
     */
    private function normalizeBookData(array $data): array
    {
        $optional = static function ($value): ?string {
            $value = trim((string)($value ?? ''));
            return $value !== '' ? $value : null;
        };

        $price = isset($data['price']) ? round((float)$data['price'], 2) : self::DEFAULT_PRICE;
        if ($price < self::MIN_PRICE || $price > self::MAX_PRICE) {
            throw new InvalidArgumentException('Price must be between 0.01 and 9999.');
        }
        $stock = isset($data['stock']) ? (int)$data['stock'] : self::DEFAULT_STOCK;
        if ($stock < 0 || $stock > self::MAX_STOCK) {
            throw new InvalidArgumentException('Stock must be between 0 and ' . self::MAX_STOCK . '.');
        }

        return [
            'title' => trim((string)($data['title'] ?? '')),
            'description' => $optional($data['description'] ?? null),
            'category_id' => isset($data['category_id']) && (int)$data['category_id'] > 0 ? (int)$data['category_id'] : null,
            'publication_year' => isset($data['publication_year']) && (int)$data['publication_year'] > 0 ? (int)$data['publication_year'] : null,
            'isbn' => $optional($data['isbn'] ?? null),
            'publisher' => $optional($data['publisher'] ?? null),
            'edition' => $optional($data['edition'] ?? null),
            'price' => $price,
            'stock' => $stock,
        ];
    }

    /**
     * Turns selected author ids plus an optional new author name into a list of author ids.
     * A new name that matches an existing author (case-insensitive) reuses that author.
     * Must run inside the caller's transaction.
     *
     * @param int[] $authorIds
     * @return int[]
     */
    private function resolveAuthorIds(array $authorIds, string $newAuthorName): array
    {
        $resolved = [];
        foreach ($authorIds as $aid) {
            $aidInt = (int)$aid;
            if ($aidInt > 0 && !in_array($aidInt, $resolved, true)) {
                $resolved[] = $aidInt;
            }
        }

        $newAuthor = trim($newAuthorName);
        if ($newAuthor === '') {
            return $resolved;
        }

        $stmtFind = $this->db->prepare("SELECT id FROM authors WHERE LOWER(full_name) = LOWER(?) AND is_deleted = 0 LIMIT 1");
        if (!$stmtFind) {
            throw new Exception("Prepare failed: " . $this->db->error);
        }
        $stmtFind->bind_param("s", $newAuthor);
        $stmtFind->execute();
        $res = $stmtFind->get_result();
        $existing = $res ? $res->fetch_assoc() : null;
        $stmtFind->close();

        if ($existing) {
            $newAuthorId = (int)$existing['id'];
        } else {
            $stmtAdd = $this->db->prepare("INSERT INTO authors (full_name, created_at, updated_at) VALUES (?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            if (!$stmtAdd) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtAdd->bind_param("s", $newAuthor);
            $stmtAdd->execute();
            $newAuthorId = (int)$stmtAdd->insert_id;
            $stmtAdd->close();
        }

        if ($newAuthorId > 0 && !in_array($newAuthorId, $resolved, true)) {
            $resolved[] = $newAuthorId;
        }
        return $resolved;
    }

    /** Replaces a book's author links with the given ids, in order. Must run inside a transaction. */
    private function replaceAuthorLinks(int $bookId, array $authorIds): void
    {
        $stmtDel = $this->db->prepare("DELETE FROM book_authors WHERE book_id = ?");
        if (!$stmtDel) {
            throw new Exception("Prepare failed: " . $this->db->error);
        }
        $stmtDel->bind_param("i", $bookId);
        $stmtDel->execute();
        $stmtDel->close();

        if (empty($authorIds)) {
            return;
        }
        $stmtLink = $this->db->prepare("INSERT INTO book_authors (book_id, author_id, display_order) VALUES (?, ?, ?)");
        if (!$stmtLink) {
            throw new Exception("Prepare failed: " . $this->db->error);
        }
        $order = 1;
        foreach ($authorIds as $aid) {
            $stmtLink->bind_param("iii", $bookId, $aid, $order);
            $stmtLink->execute();
            $order++;
        }
        $stmtLink->close();
    }

    /**
     * Inserts a new book and links existing and/or newly created authors inside a transaction.
     *
     * @param array $data title, description, cover_image_url, category_id, publication_year, isbn,
     *                    publisher, edition, price, stock
     * @param int[] $authorIds
     */
    public function createBookWithAuthors(array $data, array $authorIds = [], string $newAuthorName = ''): int
    {
        $d = $this->normalizeBookData($data);
        $coverUrl = isset($data['cover_image_url']) && trim((string)$data['cover_image_url']) !== ''
            ? trim((string)$data['cover_image_url'])
            : null;

        $this->db->begin_transaction();
        try {
            $sqlBook = "INSERT INTO books (title, description, cover_image_url, category_id, publication_year, isbn, publisher, edition, price, stock, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
            $stmtBook = $this->db->prepare($sqlBook);
            if (!$stmtBook) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmtBook->bind_param("sssiisssdi",
                $d['title'], $d['description'], $coverUrl, $d['category_id'], $d['publication_year'],
                $d['isbn'], $d['publisher'], $d['edition'], $d['price'], $d['stock']
            );
            $stmtBook->execute();
            $bookId = (int)$stmtBook->insert_id;
            $stmtBook->close();

            $this->replaceAuthorLinks($bookId, $this->resolveAuthorIds($authorIds, $newAuthorName));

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
     * Updates an existing book's details and authors in one transaction.
     * Pass $newCoverUrl only when a new cover was uploaded; null keeps the current cover.
     *
     * @param int[] $authorIds
     */
    public function updateBookWithAuthors(int $bookId, array $data, array $authorIds = [], string $newAuthorName = '', ?string $newCoverUrl = null): bool
    {
        $d = $this->normalizeBookData($data);

        $this->db->begin_transaction();
        try {
            if ($newCoverUrl !== null) {
                $stmt = $this->db->prepare(
                    "UPDATE books SET title = ?, description = ?, category_id = ?, publication_year = ?, isbn = ?,
                            publisher = ?, edition = ?, price = ?, stock = ?, cover_image_url = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND is_deleted = 0"
                );
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $stmt->bind_param("ssiisssdisi",
                    $d['title'], $d['description'], $d['category_id'], $d['publication_year'], $d['isbn'],
                    $d['publisher'], $d['edition'], $d['price'], $d['stock'], $newCoverUrl, $bookId
                );
            } else {
                $stmt = $this->db->prepare(
                    "UPDATE books SET title = ?, description = ?, category_id = ?, publication_year = ?, isbn = ?,
                            publisher = ?, edition = ?, price = ?, stock = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND is_deleted = 0"
                );
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $this->db->error);
                }
                $stmt->bind_param("ssiisssdii",
                    $d['title'], $d['description'], $d['category_id'], $d['publication_year'], $d['isbn'],
                    $d['publisher'], $d['edition'], $d['price'], $d['stock'], $bookId
                );
            }
            $stmt->execute();
            $stmt->close();

            $this->replaceAuthorLinks($bookId, $this->resolveAuthorIds($authorIds, $newAuthorName));

            $this->db->commit();
            return true;
        }
        catch (Throwable $e) {
            $this->db->rollback();
            Logger::error("BookModel updateBookWithAuthors", $e);
            throw $e;
        }
    }

    /** ISBN check for edits: true if another book already uses this ISBN. */
    public function isbnTakenByOther(string $isbn, int $bookId): bool
    {
        try {
            $stmt = $this->db->prepare("SELECT 1 FROM books WHERE isbn = ? AND id <> ? LIMIT 1");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("si", $isbn, $bookId);
            $stmt->execute();
            $res = $stmt->get_result();
            $taken = $res && $res->fetch_row() !== null;
            $stmt->close();
            return $taken;
        }
        catch (Exception $e) {
            Logger::error("BookModel isbnTakenByOther", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /** Every book for the admin list, with category, authors and stock. */
    public function getAllForAdmin(string $search = ''): array
    {
        try {
            $sql = "SELECT b.id, b.title, b.isbn, b.price, b.stock, b.publisher, b.edition, b.cover_image_url,
                           c.name AS category_name,
                           GROUP_CONCAT(DISTINCT a.full_name ORDER BY ba.display_order SEPARATOR ', ') AS author_name
                    FROM books b
                    LEFT JOIN categories c ON c.id = b.category_id AND c.is_deleted = 0
                    LEFT JOIN book_authors ba ON ba.book_id = b.id
                    LEFT JOIN authors a ON a.id = ba.author_id AND a.is_deleted = 0
                    WHERE b.is_deleted = 0";
            if ($search !== '') {
                $sql .= " AND (b.title LIKE ? OR b.isbn LIKE ? OR a.full_name LIKE ?)";
            }
            $sql .= " GROUP BY b.id, b.title, b.isbn, b.price, b.stock, b.publisher, b.edition, b.cover_image_url, c.name
                      ORDER BY b.title ASC";

            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $stmt->bind_param("sss", $like, $like, $like);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $rows = [];
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
            $stmt->close();
            return $rows;
        }
        catch (Exception $e) {
            Logger::error("BookModel getAllForAdmin", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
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