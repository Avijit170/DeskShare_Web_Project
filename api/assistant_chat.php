<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/CampusAssistant.php';

header('Content-Type: application/json');

Auth::startSession();

if (!isset($_SESSION['assistant_history']) || !is_array($_SESSION['assistant_history'])) {
    $_SESSION['assistant_history'] = [];
}

$assistant = new CampusAssistant();

// GET: return current session chat history and default suggestions
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'ok'          => true,
        'history'     => $_SESSION['assistant_history'],
        'suggestions' => $assistant->defaultSuggestions(),
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON body.']);
    exit;
}

// CSRF validation (supports X-CSRF-Token header or body csrf_token)
$csrfHeader  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$csrfBody    = $body['csrf_token'] ?? '';
$clientToken = !empty($csrfHeader) ? $csrfHeader : $csrfBody;
$csrfSession = $_SESSION['csrf_token'] ?? '';

if (empty($clientToken) || empty($csrfSession) || !hash_equals($csrfSession, $clientToken)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid or missing CSRF token.']);
    exit;
}

$action = $body['action'] ?? 'send';

if ($action === 'clear') {
    $_SESSION['assistant_history'] = [];
    echo json_encode([
        'ok'          => true,
        'history'     => [],
        'suggestions' => $assistant->defaultSuggestions(),
    ]);
    exit;
}

$message = trim((string) ($body['message'] ?? ''));
if ($message === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Please enter a message.']);
    exit;
}

if (mb_strlen($message, 'UTF-8') > 1500) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Message is too long (max 1500 characters).']);
    exit;
}

$userContext = null;
if (Auth::isLoggedIn()) {
    $userContext = [
        'id'   => Auth::userId(),
        'name' => $_SESSION['user_name'] ?? 'Student',
        'role' => Auth::userRole() ?? 'student',
    ];
}

$result = $assistant->reply($message, $_SESSION['assistant_history'], $userContext);

$_SESSION['assistant_history'][] = [
    'role'    => 'user',
    'content' => $message,
    'time'    => date('H:i'),
];
$_SESSION['assistant_history'][] = [
    'role'    => 'assistant',
    'content' => $result['reply'],
    'time'    => date('H:i'),
];
$_SESSION['assistant_history'] = CampusAssistant::trimHistory($_SESSION['assistant_history']);

echo json_encode([
    'ok'          => true,
    'reply'       => $result['reply'],
    'mode'        => $result['mode'],
    'suggestions' => $result['suggestions'],
    'history'     => $_SESSION['assistant_history'],
]);
