<?php
namespace App\Models;

use PDO;
use DateTime;
use Exception;
use RuntimeException;
use InvalidArgumentException;
use Throwable;
use App\Core\Database;
use App\Core\Uploader;

/**
 * Reservation — booking lifecycle with anti-collision transaction logic.
 */
class Reservation {
    private PDO $db;

    public function __construct() {


        $this->db = Database::getInstance();
    }

    /**
     * Create a reservation inside a PDO transaction with SELECT … FOR UPDATE.
     *
     * Business rules:
     *   1. booking_date must be today or future (reject past dates).
     *   2. SELECT … FOR UPDATE locks the row to prevent race conditions.
     *   3. INSERT — if SQLSTATE 23000 (unique constraint violation) → throw "already booked".
     *
     * @return int  New reservation id.
     * @throws Exception with user-friendly message.
     */
    public function create(int $userId, int $spaceId, int $slotId, string $bookingDate): int {
        // 1. Validate date is not in the past
        $today = new DateTime('today');
        $date  = DateTime::createFromFormat('Y-m-d', $bookingDate);
        if ($date === false || $date < $today) {
            throw new Exception('Booking date must be today or a future date.');
        }

        // 2. Begin transaction
        $this->db->beginTransaction();
        try {
            // 3. Lock existing booking row (if any) to prevent race conditions
            $lock = $this->db->prepare(
                'SELECT id FROM reservations
                  WHERE space_id = ? AND slot_id = ? AND booking_date = ?
                  FOR UPDATE'
            );
            $lock->execute([$spaceId, $slotId, $bookingDate]);

            // 4. If a row is found, the slot is already taken
            if ($lock->fetch()) {
                $this->db->rollBack();
                throw new Exception('This slot is already booked. Please choose another.');
            }

            // 5. Insert new reservation
            $ins = $this->db->prepare(
                'INSERT INTO reservations (user_id, space_id, slot_id, booking_date)
                 VALUES (?, ?, ?, ?)'
            );
            $ins->execute([$userId, $spaceId, $slotId, $bookingDate]);

            // 7. Commit and return new id
            $newId = (int) $this->db->lastInsertId();
            $this->db->commit();
            return $newId;

        } catch (PDOException $e) {
            $this->db->rollBack();
            // 6. Unique constraint violation
            if ($e->getCode() === '23000') {
                throw new Exception('This slot is already booked. Please choose another.');
            }
            throw $e;
        } catch (Exception $e) {
            // 8. Rollback on any other exception and rethrow
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel a reservation. Only the owner or an admin may cancel.
     * Per spec: cancelling DELETES the row (frees the unique key slot).
     *
     * @throws Exception if not found, unauthorized, or already in a terminal state.
     */
    public function cancel(int $reservationId, int $actingUserId, string $actingUserRole): void {
        // 1. Fetch reservation
        $stmt = $this->db->prepare('SELECT * FROM reservations WHERE id = ?');
        $stmt->execute([$reservationId]);
        $reservation = $stmt->fetch(PDO::FETCH_ASSOC);

        // 2. Not found
        if (!$reservation) {
            throw new Exception('Reservation not found.');
        }

        // 3. Authorization check
        if ($actingUserRole !== 'admin' && (int) $reservation['user_id'] !== $actingUserId) {
            throw new Exception('Unauthorized.');
        }

        // 4. Only cancellable if still pending or approved
        if (!in_array($reservation['status'], ['pending', 'approved'], true)) {
            throw new Exception('This reservation cannot be cancelled (already ' . $reservation['status'] . ').');
        }

        // 5. Delete the row to free the unique key slot
        $del = $this->db->prepare('DELETE FROM reservations WHERE id = ?');
        $del->execute([$reservationId]);
    }

    /**
     * Set status (approve or reject). Admin only — caller enforces role.
     * Per spec: rejecting / cancelling DELETES the row (frees the slot).
     */
    public function setStatus(int $reservationId, string $newStatus): void {
        if ($newStatus === 'approved') {
            $stmt = $this->db->prepare(
                "UPDATE reservations SET status = 'approved' WHERE id = ?"
            );
            $stmt->execute([$reservationId]);
        } elseif (in_array($newStatus, ['rejected', 'cancelled'], true)) {
            // Delete frees the unique (space_id, slot_id, booking_date) key
            $stmt = $this->db->prepare('DELETE FROM reservations WHERE id = ?');
            $stmt->execute([$reservationId]);
        } else {
            throw new Exception("Invalid status: $newStatus");
        }
    }

    /**
     * Get all reservations for a user (student dashboard).
     * JOINs space name/type and slot times. ORDER BY booking_date DESC, created_at DESC.
     */
    public function getByUser(int $userId): array {
        $stmt = $this->db->prepare(
            'SELECT r.*,
                    sp.name  AS space_name,
                    sp.type  AS space_type,
                    sl.start_time,
                    sl.end_time
               FROM reservations r
               JOIN spaces sp ON sp.id = r.space_id
               JOIN slots  sl ON sl.id = r.slot_id
              WHERE r.user_id = ?
           ORDER BY r.booking_date DESC, r.created_at DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all reservations (admin dashboard) with optional filters.
     * $filters: ['status'=>string, 'space_id'=>int, 'date'=>string]
     */
    public function getAll(array $filters = []): array {
        $where  = [];
        $params = [];

        if (!empty($filters['status'])) {
            $where[]  = 'r.status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['space_id'])) {
            $where[]  = 'r.space_id = ?';
            $params[] = (int) $filters['space_id'];
        }

        if (!empty($filters['date'])) {
            $where[]  = 'r.booking_date = ?';
            $params[] = $filters['date'];
        }

        $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->db->prepare(
            "SELECT r.*,
                    u.name  AS student_name,
                    sp.name AS space_name,
                    sp.type AS space_type,
                    sl.start_time,
                    sl.end_time
               FROM reservations r
               JOIN users  u  ON u.id  = r.user_id
               JOIN spaces sp ON sp.id = r.space_id
               JOIN slots  sl ON sl.id = r.slot_id
             $whereSQL
           ORDER BY r.created_at DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get booked slot ids for a given space + date (for availability display).
     * Returns array of slot_ids already booked (pending or approved).
     */
    public function getBookedSlots(int $spaceId, string $date): array {
        $stmt = $this->db->prepare(
            "SELECT slot_id FROM reservations
              WHERE space_id    = ?
                AND booking_date = ?
                AND status IN ('pending','approved')"
        );
        $stmt->execute([$spaceId, $date]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Analytics for admin dashboard.
     * Returns:
     *   active_bookings   int    — approved reservations
     *   pending_approvals int    — pending reservations
     *   busiest_slot      string — e.g. "09:00–11:00"
     *   most_booked_space string — space name
     */
    public function getAnalytics(): array {
        // Active (approved) bookings
        $activeStmt = $this->db->query(
            "SELECT COUNT(*) FROM reservations WHERE status = 'approved'"
        );
        $activeBookings = (int) $activeStmt->fetchColumn();

        // Pending approvals
        $pendingStmt = $this->db->query(
            "SELECT COUNT(*) FROM reservations WHERE status = 'pending'"
        );
        $pendingApprovals = (int) $pendingStmt->fetchColumn();

        // Busiest slot
        $slotStmt = $this->db->query(
            'SELECT sl.start_time, sl.end_time, COUNT(*) AS cnt
               FROM reservations r
               JOIN slots sl ON sl.id = r.slot_id
           GROUP BY r.slot_id
           ORDER BY cnt DESC
              LIMIT 1'
        );
        $slotRow     = $slotStmt->fetch(PDO::FETCH_ASSOC);
        $busiestSlot = $slotRow
            ? substr($slotRow['start_time'], 0, 5) . ' - ' . substr($slotRow['end_time'], 0, 5)
            : 'N/A';

        // Most booked space
        $spaceStmt = $this->db->query(
            'SELECT sp.name, COUNT(*) AS cnt
               FROM reservations r
               JOIN spaces sp ON sp.id = r.space_id
           GROUP BY r.space_id
           ORDER BY cnt DESC
              LIMIT 1'
        );
        $spaceRow       = $spaceStmt->fetch(PDO::FETCH_ASSOC);
        $mostBookedSpace = $spaceRow ? $spaceRow['name'] : 'N/A';

        return [
            'active_bookings'   => $activeBookings,
            'pending_approvals' => $pendingApprovals,
            'busiest_slot'      => $busiestSlot,
            'most_booked_space' => $mostBookedSpace,
        ];
    }
}
