<?php

declare(strict_types=1);

/**
 * MySQL-backed PHP session handler using mysqli for stateless ECS Fargate tasks.
 */
final class DbSessionHandler implements SessionHandlerInterface
{
    public function __construct(private mysqli $db)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT payload FROM php_sessions WHERE session_id = ? AND expires_at > ?'
            );
            $now = time();
            $stmt->bind_param('si', $id, $now);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$row || !isset($row['payload'])) {
                return '';
            }

            return (string)$row['payload'];
        } catch (Throwable $e) {
            Logger::error('Session read failed', $e);
            return false;
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $ttl = max(60, (int)ini_get('session.gc_maxlifetime'));
            $expiresAt = time() + $ttl;

            $stmt = $this->db->prepare(
                'INSERT INTO php_sessions (session_id, payload, expires_at) VALUES (?, ?, ?) '
                . 'ON DUPLICATE KEY UPDATE payload = VALUES(payload), expires_at = VALUES(expires_at)'
            );
            $stmt->bind_param('ssi', $id, $data, $expiresAt);
            $ok = $stmt->execute();
            $stmt->close();

            return $ok;
        } catch (Throwable $e) {
            Logger::error('Session write failed', $e);
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->db->prepare('DELETE FROM php_sessions WHERE session_id = ?');
            $stmt->bind_param('s', $id);
            $ok = $stmt->execute();
            $stmt->close();

            return $ok;
        } catch (Throwable $e) {
            Logger::error('Session destroy failed', $e);
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->db->prepare('DELETE FROM php_sessions WHERE expires_at <= ?');
            $now = time();
            $stmt->bind_param('i', $now);
            $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();

            return $deleted;
        } catch (Throwable $e) {
            Logger::error('Session gc failed', $e);
            return false;
        }
    }
}
