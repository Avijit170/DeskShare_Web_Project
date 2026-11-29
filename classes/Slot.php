<?php
/**
 * Slot — read-only access to time slots.
 */
class Slot {
    private PDO $db;

    public function __construct() {
        require_once __DIR__ . '/../includes/config.php';
        require_once __DIR__ . '/Database.php';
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
