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

// Validate reservation_id
if (!isset($body['reservation_id']) || !is_numeric($body['reservation_id'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'reservation_id is required and must be a positive integer.']);
    exit;
}
$reservationId = (int) $body['reservation_id'];
if ($reservationId < 1) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'reservation_id must be a positive integer.']);
    exit;
}

// Attempt cancellation
try {
    $reservationModel = new Reservation();
    $reservationModel->cancel($reservationId, Auth::userId(), Auth::userRole());
    echo json_encode(['ok' => true, 'message' => 'Reservation cancelled successfully.']);
} catch (Exception $e) {
    $msg = $e->getMessage();
    if (stripos($msg, 'not found') !== false) {
        http_response_code(404);
    } elseif (stripos($msg, 'unauthorized') !== false) {
        http_response_code(403);
    } else {
        http_response_code(403);
    }
    echo json_encode(['ok' => false, 'error' => $msg]);
}
