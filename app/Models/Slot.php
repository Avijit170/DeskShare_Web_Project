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
 * Slot — read-only access to time slots.
 */
class Slot {
    private PDO $db;

    public function __construct() {


        $this->db = Database::getInstance();
    }

    /**
     * Get all slots ordered by start time.
     */
    public function getAll(): array {
        $stmt = $this->db->query('SELECT * FROM slots ORDER BY start_time ASC');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get a single slot by id.
     */
    public function getById(int $id): array|false {
        $stmt = $this->db->prepare('SELECT * FROM slots WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
