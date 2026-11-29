<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Slot.php';
require_once __DIR__ . '/../classes/Reservation.php';

header('Content-Type: application/json');

// Auth check
if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// GET only
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

// Validate space_id
if (!isset($_GET['space_id']) || !is_numeric($_GET['space_id'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'space_id is required and must be a positive integer.']);
    exit;
}
$spaceId = (int) $_GET['space_id'];
if ($spaceId < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'space_id must be a positive integer.']);
    exit;
}

// Validate date
if (empty($_GET['date'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'date is required (format: YYYY-MM-DD).']);
    exit;
}
$dateStr = trim($_GET['date']);
$date    = DateTime::createFromFormat('Y-m-d', $dateStr);
if ($date === false || $date->format('Y-m-d') !== $dateStr) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid date format. Use YYYY-MM-DD.']);
    exit;
}
$today = new DateTime('today');
if ($date < $today) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Date must be today or a future date.']);
    exit;
}

// Fetch all slots
$slotModel   = new Slot();
$allSlots    = $slotModel->getAll();

// Fetch booked slot ids for this space + date
$reservationModel = new Reservation();
$bookedSlotIds    = $reservationModel->getBookedSlots($spaceId, $dateStr);
$bookedSet        = array_flip(array_map('intval', $bookedSlotIds));

// Build response slots
$slots = [];
foreach ($allSlots as $slot) {
    $slots[] = [
        'id'         => (int) $slot['id'],
        'start_time' => $slot['start_time'],
        'end_time'   => $slot['end_time'],
        'available'  => !isset($bookedSet[(int) $slot['id']]),
    ];
}

echo json_encode([
    'ok'       => true,
    'space_id' => $spaceId,
    'date'     => $dateStr,
    'slots'    => $slots,
]);
