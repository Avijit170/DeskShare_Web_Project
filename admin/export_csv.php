<?php
// ─────────────────────────────────────────────────────────────
// admin/export_csv.php — Export all reservations to CSV
// ─────────────────────────────────────────────────────────────
error_reporting(E_ALL & ~E_DEPRECATED);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';

Auth::startSession();
Auth::requireAdmin();

$db = Database::getInstance();

// Query all reservations with full joins
$sql = "SELECT r.id AS reservation_id,
               u.name AS student_name,
               u.email AS student_email,
               sp.name AS space_name,
               sp.type AS space_type,
               r.booking_date,
               sl.start_time,
               sl.end_time,
               r.status,
               r.created_at
          FROM reservations r
          JOIN users u ON u.id = r.user_id
          JOIN spaces sp ON sp.id = r.space_id
          JOIN slots sl ON sl.id = r.slot_id
         ORDER BY r.booking_date DESC, r.created_at DESC";

$stmt = $db->query($sql);
$reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Send CSV headers
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="deskshare_reservations_' . date('Y-m-d_His') . '.csv"');
header('Pragma: no-cache');
header('Expires: 0');

// Open PHP output stream
$out = fopen('php://output', 'w');

// Write UTF-8 BOM for Excel / Unicode support (including Bengali)
fwrite($out, "\xEF\xBB\xBF");

// Write header row
fputcsv($out, [
    'Reservation ID',
    'Student Name',
    'Student Email',
    'Space Name',
    'Space Type',
    'Date',
    'Time Slot',
    'Status',
    'Booked At',
], ',', '"', '\\');

// Write data rows
foreach ($reservations as $row) {
    $timeSlot = substr($row['start_time'], 0, 5) . ' - ' . substr($row['end_time'], 0, 5);
    fputcsv($out, [
        $row['reservation_id'],
        $row['student_name'],
        $row['student_email'],
        $row['space_name'],
        ucfirst($row['space_type']),
        $row['booking_date'],
        $timeSlot,
        ucfirst($row['status']),
        $row['created_at'],
    ], ',', '"', '\\');
}

fclose($out);
exit;
