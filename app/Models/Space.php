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
 * Space — CRUD + reviews for study spaces.
 */
class Space {
    private PDO $db;

    public function __construct() {


        $this->db = Database::getInstance();
    }

    /**
     * Get all active spaces with optional filters; server-side pagination.
     * $filters: ['type'=>string, 'min_capacity'=>int, 'search'=>string]
     * Returns ['spaces'=>array, 'total'=>int]
     */
    public function getAll(array $filters = [], int $page = 1, int $perPage = 10): array {
        $where  = ["s.status = 'active'"];
        $params = [];

        if (!empty($filters['type'])) {
            $where[]  = 's.type = ?';
            $params[] = $filters['type'];
        }

        if (!empty($filters['min_capacity'])) {
            $where[]  = 's.capacity >= ?';
            $params[] = (int) $filters['min_capacity'];
        }

        if (!empty($filters['search'])) {
            $where[]  = '(s.name LIKE ? OR s.equipment LIKE ?)';
            $term     = '%' . $filters['search'] . '%';
            $params[] = $term;
            $params[] = $term;
        }

        $whereSQL = 'WHERE ' . implode(' AND ', $where);

        // Total count
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM spaces s $whereSQL");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Paginated results
        $offset   = ($page - 1) * $perPage;
        $dataStmt = $this->db->prepare(
            "SELECT s.* FROM spaces s $whereSQL ORDER BY s.name ASC LIMIT ? OFFSET ?"
        );
        // Bind typed so MySQL gets integers
        $i = 1;
        foreach ($params as $p) {
            $dataStmt->bindValue($i++, $p);
        }
        $dataStmt->bindValue($i++, $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue($i,   $offset,  PDO::PARAM_INT);
        $dataStmt->execute();
        $spaces = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

        return ['spaces' => $spaces, 'total' => $total];
    }

    /**
     * Get single space by id.
     */
    public function getById(int $id): array|false {
        $stmt = $this->db->prepare('SELECT * FROM spaces WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Create new space (admin only — caller enforces role).
     * Returns new id on success, false on failure.
     */
    public function create(array $data): int|false {
        $stmt = $this->db->prepare(
            'INSERT INTO spaces (name, type, capacity, equipment, description, image, status)
             VALUES (:name, :type, :capacity, :equipment, :description, :image, :status)'
        );
        $ok = $stmt->execute([
            ':name'        => $data['name'],
            ':type'        => $data['type'],
            ':capacity'    => (int) ($data['capacity'] ?? 1),
            ':equipment'   => $data['equipment']   ?? null,
            ':description' => $data['description'] ?? null,
            ':image'       => $data['image']        ?? null,
            ':status'      => $data['status']       ?? 'active',
        ]);
        return $ok ? (int) $this->db->lastInsertId() : false;
    }

    /**
     * Update space. Returns true on success.
     */
    public function update(int $id, array $data): bool {
        $fields = [];
        $params = [];

        $allowed = ['name', 'type', 'capacity', 'equipment', 'description', 'image', 'status'];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "$col = ?";
                $params[] = $data[$col];
            }
        }

        if (empty($fields)) {
            return false;
        }

        $params[] = $id;
        $stmt = $this->db->prepare(
            'UPDATE spaces SET ' . implode(', ', $fields) . ' WHERE id = ?'
        );
        return $stmt->execute($params);
    }

    /**
     * Delete space (soft or hard — per spec: hard delete).
     */
    public function delete(int $id): bool {
        $stmt = $this->db->prepare('DELETE FROM spaces WHERE id = ?');
        return $stmt->execute([$id]);
    }

    /**
     * Get average rating for a space (0.0 if no reviews).
     */
    public function getAverageRating(int $spaceId): float {
        $stmt = $this->db->prepare(
            'SELECT AVG(rating) FROM reviews WHERE space_id = ?'
        );
        $stmt->execute([$spaceId]);
        $avg = $stmt->fetchColumn();
        return $avg !== null ? (float) number_format((float) $avg, 1) : 0.0;
    }

    /**
     * Add a review (student — caller enforces role).
     */
    public function addReview(int $userId, int $spaceId, int $rating, string $comment): bool {
        $stmt = $this->db->prepare(
            'INSERT INTO reviews (user_id, space_id, rating, comment) VALUES (?, ?, ?, ?)'
        );
        return $stmt->execute([$userId, $spaceId, $rating, $comment]);
    }

    /**
     * Get all reviews for a space (newest first), with reviewer name.
     */
    public function getReviews(int $spaceId): array {
        $stmt = $this->db->prepare(
            'SELECT r.*, u.name AS reviewer_name
               FROM reviews r
               JOIN users u ON u.id = r.user_id
              WHERE r.space_id = ?
           ORDER BY r.created_at DESC'
        );
        $stmt->execute([$spaceId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
