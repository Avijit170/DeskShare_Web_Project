<?php
namespace App\Models;

use PDO;
use Exception;
use RuntimeException;
use InvalidArgumentException;
use Throwable;
use App\Core\Database;
use App\Core\Uploader;

/**
 * User — DeskShare user model.
 * Handles all user-related database operations.
 */
class User {
    private PDO $db;

    public function __construct() {


        $this->db = Database::getInstance();
    }

    /**
     * Find a user by email address.
     *
     * @param string $email
     * @return array|false  Row array on success, false if not found.
     */
    public function findByEmail(string $email): array|false {
        $stmt = $this->db->prepare(
            'SELECT id, name, email, password_hash, role, avatar, created_at
               FROM users
              WHERE email = :email
              LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Find a user by primary key.
     *
     * @param int $id
     * @return array|false  Row array on success, false if not found.
     */
    public function findById(int $id): array|false {
        $stmt = $this->db->prepare(
            'SELECT id, name, email, password_hash, role, avatar, created_at
               FROM users
              WHERE id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Create a new user account.
     *
     * @param string $name
     * @param string $email
     * @param string $password  Plain-text password; hashed internally.
     * @param string $role      'student' (default) or 'admin'.
     * @return int|false        New user ID on success, false on failure.
     */
    public function create(string $name, string $email, string $password, string $role = 'student'): int|false {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare(
            'INSERT INTO users (name, email, password_hash, role)
             VALUES (:name, :email, :hash, :role)'
        );
        $ok = $stmt->execute([
            ':name'  => $name,
            ':email' => $email,
            ':hash'  => $hash,
            ':role'  => $role,
        ]);
        if (!$ok) {
            return false;
        }
        $newId = (int) $this->db->lastInsertId();
        return $newId > 0 ? $newId : false;
    }

    /**
     * Update a user's display name and optionally their avatar path.
     *
     * @param int         $id
     * @param string      $name
     * @param string|null $avatar  Relative path to uploaded avatar, or null to leave unchanged.
     * @return bool
     */
    public function updateProfile(int $id, string $name, ?string $avatar = null): bool {
        if ($avatar !== null) {
            $stmt = $this->db->prepare(
                'UPDATE users SET name = :name, avatar = :avatar WHERE id = :id'
            );
            return $stmt->execute([':name' => $name, ':avatar' => $avatar, ':id' => $id]);
        }
        $stmt = $this->db->prepare(
            'UPDATE users SET name = :name WHERE id = :id'
        );
        return $stmt->execute([':name' => $name, ':id' => $id]);
    }

    /**
     * Change a user's password after verifying the old one.
     *
     * @param int    $id
     * @param string $oldPassword  Plain-text current password.
     * @param string $newPassword  Plain-text new password.
     * @return bool  False if the old password does not match or user not found.
     */
    public function changePassword(int $id, string $oldPassword, string $newPassword): bool {
        $user = $this->findById($id);
        if (!$user) {
            return false;
        }
        if (!password_verify($oldPassword, $user['password_hash'])) {
            return false;
        }
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare(
            'UPDATE users SET password_hash = :hash WHERE id = :id'
        );
        return $stmt->execute([':hash' => $newHash, ':id' => $id]);
    }
}
