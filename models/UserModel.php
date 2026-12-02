<?php

require_once __DIR__ . '/BaseModel.php';

class UserModel extends BaseModel
{
    protected string $table = 'users';

    public function create(array $data)
    {
        $this->db->begin_transaction();

        try {
            $phone = isset($data['phone']) && $data['phone'] !== '' ? (string)$data['phone'] : null;
            $address = isset($data['address']) && $data['address'] !== '' ? (string)$data['address'] : null;

            $sqlUsers = "INSERT INTO users (full_name, email, phone, address, role, created_at, updated_at) VALUES (?, ?, ?, ?, 'customer', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
            $stmtUsers = $this->db->prepare($sqlUsers);
            if (!$stmtUsers)
                throw new Exception("Prepare failed: " . $this->db->error);
            $stmtUsers->bind_param("ssss", $data['full_name'], $data['email'], $phone, $address);
            $stmtUsers->execute();
            $userId = $stmtUsers->insert_id;

            $sqlCreds = "INSERT INTO user_credentials (user_id, password_hash, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)";
            $stmtCreds = $this->db->prepare($sqlCreds);
            if (!$stmtCreds)
                throw new Exception("Prepare failed: " . $this->db->error);

            $hash = password_hash($data['password'], PASSWORD_DEFAULT);
            $stmtCreds->bind_param("is", $userId, $hash);
            $stmtCreds->execute();

            $this->db->commit();
            return $userId;
        }
        catch (Exception $e) {
            $this->db->rollback();
            Logger::error("UserModel Create", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function findById(int $id): ?array
    {
        try {
            $sql = "SELECT u.*, uc.password_hash
                    FROM users u
                    JOIN user_credentials uc ON u.id = uc.user_id
                    WHERE u.id = ? AND u.is_deleted = 0 LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            return $result->fetch_assoc() ?: null;
        }
        catch (Exception $e) {
            Logger::error("UserModel findById", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Updates a user's own profile details. Phone and address are only changed when present in $data.
     */
    public function update(int $id, array $data): bool
    {
        try {
            if (array_key_exists('phone', $data) || array_key_exists('address', $data)) {
                $phone = ($data['phone'] ?? '') !== '' ? (string)$data['phone'] : null;
                $address = ($data['address'] ?? '') !== '' ? (string)$data['address'] : null;
                $sql = "UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
                $stmt = $this->db->prepare($sql);
                $stmt->bind_param("ssssi", $data['full_name'], $data['email'], $phone, $address, $id);
            } else {
                $sql = "UPDATE users SET full_name = ?, email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
                $stmt = $this->db->prepare($sql);
                $stmt->bind_param("ssi", $data['full_name'], $data['email'], $id);
            }
            return $stmt->execute();
        }
        catch (Exception $e) {
            Logger::error("UserModel Update", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function updatePassword(int $userId, string $newPassword): bool
    {
        try {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $sql = "UPDATE user_credentials SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?";
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param("si", $hash, $userId);
            return $stmt->execute();
        }
        catch (Exception $e) {
            Logger::error("UserModel updatePassword", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    public function findByEmail(string $email): ?array
    {
        try {
            // verify auth hash
            $sql = "SELECT u.*, uc.password_hash
                    FROM users u
                    JOIN user_credentials uc ON u.id = uc.user_id
                    WHERE u.email = ? AND u.is_deleted = 0
                    LIMIT 1";

            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }

            $stmt->bind_param("s", $email);
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }

            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                return $row;
            }

            return null;
        }
        catch (Exception $e) {
            Logger::error("UserModel findByEmail", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * True if any account (including a deactivated one) already uses this email.
     * The email column is unique, so deactivated accounts still hold their address.
     */
    public function emailTaken(string $email, int $exceptUserId = 0): bool
    {
        try {
            $stmt = $this->db->prepare("SELECT 1 FROM users WHERE email = ? AND id <> ? LIMIT 1");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("si", $email, $exceptUserId);
            $stmt->execute();
            $res = $stmt->get_result();
            $taken = $res && $res->fetch_row() !== null;
            $stmt->close();
            return $taken;
        }
        catch (Exception $e) {
            Logger::error("UserModel emailTaken", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    // ---------- Admin: customer management ----------

    /**
     * All customer accounts (active and deactivated) with their order count and total spent.
     */
    public function getCustomers(string $search = ''): array
    {
        try {
            $sql = "SELECT u.id, u.full_name, u.email, u.phone, u.address, u.is_deleted, u.created_at,
                           COUNT(o.id) AS order_count, COALESCE(SUM(o.total), 0) AS total_spent
                    FROM users u
                    LEFT JOIN orders o ON o.user_id = u.id AND o.status <> 'cancelled'
                    WHERE u.role = 'customer'";
            if ($search !== '') {
                $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
            }
            $sql .= " GROUP BY u.id, u.full_name, u.email, u.phone, u.address, u.is_deleted, u.created_at
                      ORDER BY u.is_deleted ASC, u.created_at DESC";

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
            Logger::error("UserModel getCustomers", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /** One customer account by id, including deactivated ones. Never returns admins. */
    public function findCustomerForAdmin(int $id): ?array
    {
        try {
            $stmt = $this->db->prepare(
                "SELECT id, full_name, email, phone, address, is_deleted, created_at
                 FROM users WHERE id = ? AND role = 'customer' LIMIT 1"
            );
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            return $row ?: null;
        }
        catch (Exception $e) {
            Logger::error("UserModel findCustomerForAdmin", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /** Admin edit of a customer's details. Only touches customer accounts. */
    public function updateCustomerByAdmin(int $id, string $fullName, string $email, string $phone, string $address): bool
    {
        try {
            $phoneVal = $phone !== '' ? $phone : null;
            $addressVal = $address !== '' ? $address : null;
            $stmt = $this->db->prepare(
                "UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, updated_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND role = 'customer'"
            );
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("ssssi", $fullName, $email, $phoneVal, $addressVal, $id);
            $stmt->execute();
            $stmt->close();
            return true;
        }
        catch (Exception $e) {
            Logger::error("UserModel updateCustomerByAdmin", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }

    /**
     * Deactivates or reactivates a customer. A deactivated customer cannot log in,
     * their open sessions stop working, and their orders are kept for the records.
     */
    public function setCustomerActive(int $id, bool $active): bool
    {
        try {
            if ($active) {
                $sql = "UPDATE users SET is_deleted = 0, deleted_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND role = 'customer'";
            } else {
                $sql = "UPDATE users SET is_deleted = 1, deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND role = 'customer'";
            }
            $stmt = $this->db->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $this->db->error);
            }
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $changed = $stmt->affected_rows > 0;
            $stmt->close();
            return $changed;
        }
        catch (Exception $e) {
            Logger::error("UserModel setCustomerActive", $e);
            throw new Exception("A database error occurred. We have logged the issue.");
        }
    }
}
