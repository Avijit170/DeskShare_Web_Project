<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Space.php';

header('Content-Type: application/json');

// Auth check — return JSON 401 (not a redirect)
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

// Collect + validate inputs
$type        = isset($_GET['type'])         ? trim($_GET['type'])         : '';
$search      = isset($_GET['search'])       ? trim($_GET['search'])       : '';
$minCapacity = isset($_GET['min_capacity']) ? (int) $_GET['min_capacity'] : 0;
$page        = isset($_GET['page'])         ? (int) $_GET['page']         : 1;

if ($page < 1) {
    $page = 1;
}

$validTypes = ['desk', 'cube', 'room', 'equipment'];
if ($type !== '' && !in_array($type, $validTypes, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid type filter.']);
    exit;
}

if ($minCapacity < 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'min_capacity must be a non-negative integer.']);
    exit;
}

$filters = [];
if ($type !== '')        { $filters['type']         = $type; }
if ($minCapacity > 0)    { $filters['min_capacity'] = $minCapacity; }
if ($search !== '')      { $filters['search']        = $search; }

$perPage   = 10;
$spaceModel = new Space();
$result    = $spaceModel->getAll($filters, $page, $perPage);

$spaces     = $result['spaces'];
$total      = $result['total'];
$totalPages = (int) ceil($total / $perPage);
if ($totalPages < 1) {
    $totalPages = 1;
}

// Attach avg_rating to each space
foreach ($spaces as &$space) {
    $space['avg_rating'] = $spaceModel->getAverageRating((int) $space['id']);
}
unset($space);

echo json_encode([
    'ok'          => true,
    'spaces'      => $spaces,
    'total'       => $total,
    'page'        => $page,
    'per_page'    => $perPage,
    'total_pages' => $totalPages,
]);
