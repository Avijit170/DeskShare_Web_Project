<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Reservation.php';

header('Content-Type: application/json');

// Auth check
if (!Auth::isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

// Decode JSON body
$body = json_decode(file_get_contents('php://input'), true);

if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON body.']);
    exit;
}

// CSRF check (supports X-CSRF-Token header or body csrf_token)
Auth::startSession();
$csrfHeader  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$csrfBody    = $body['csrf_token'] ?? '';
$clientToken = !empty($csrfHeader) ? $csrfHeader : $csrfBody;
$csrfSession = $_SESSION['csrf_token'] ?? '';

if (empty($clientToken) || empty($csrfSession) || !hash_equals($csrfSession, $clientToken)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid or missing CSRF token.']);
    exit;
}

// Validate space_id
if (!isset($body['space_id']) || !is_numeric($body['space_id'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'space_id is required and must be a positive integer.']);
    exit;
}
$spaceId = (int) $body['space_id'];
if ($spaceId < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'space_id must be a positive integer.']);
    exit;
}

// Validate slot_id
if (!isset($body['slot_id']) || !is_numeric($body['slot_id'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'slot_id is required and must be a positive integer.']);
    exit;
}
$slotId = (int) $body['slot_id'];
if ($slotId < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'slot_id must be a positive integer.']);
    exit;
}

// Validate booking_date
if (empty($body['booking_date'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'booking_date is required (format: YYYY-MM-DD).']);
    exit;
}
$bookingDate = trim($body['booking_date']);
$date        = DateTime::createFromFormat('Y-m-d', $bookingDate);
if ($date === false || $date->format('Y-m-d') !== $bookingDate) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid booking_date format. Use YYYY-MM-DD.']);
    exit;
}
$today = new DateTime('today');
if ($date < $today) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'booking_date must be today or a future date.']);
    exit;
}

// Attempt to create reservation
try {
    $reservationModel = new Reservation();
    $newId = $reservationModel->create(Auth::userId(), $spaceId, $slotId, $bookingDate);
    echo json_encode([
        'ok'             => true,
        'reservation_id' => $newId,
        'message'        => 'Booking submitted! Awaiting admin approval.',
    ]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
