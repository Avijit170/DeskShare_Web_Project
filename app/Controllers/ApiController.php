<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\CampusAssistant;
use App\Models\Reservation;
use App\Models\Slot;
use App\Models\Space;
use DateTime;
use Exception;

class ApiController extends Controller {

    private function validateCsrfJson(array $body): void {
        Auth::startSession();
        $csrfHeader  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $csrfBody    = $body['csrf_token'] ?? '';
        $clientToken = !empty($csrfHeader) ? $csrfHeader : $csrfBody;
        $csrfSession = $_SESSION['csrf_token'] ?? '';

        if (empty($clientToken) || empty($csrfSession) || !hash_equals($csrfSession, $clientToken)) {
            $this->json(['ok' => false, 'error' => 'Invalid or missing CSRF token.'], 403);
            exit;
        }
    }

    public function spaces(): void {
        if (!Auth::isLoggedIn()) {
            $this->json(['ok' => false, 'error' => 'Unauthorized'], 401);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->json(['ok' => false, 'error' => 'Method Not Allowed'], 405);
            return;
        }

        $type        = isset($_GET['type'])         ? trim($_GET['type'])         : '';
        $search      = isset($_GET['search'])       ? trim($_GET['search'])       : '';
        $minCapacity = isset($_GET['min_capacity']) ? (int) $_GET['min_capacity'] : 0;
        $page        = max(1, isset($_GET['page'])  ? (int) $_GET['page']         : 1);

        $validTypes = ['desk', 'cube', 'room', 'equipment'];
        if ($type !== '' && !in_array($type, $validTypes, true)) {
            $this->json(['ok' => false, 'error' => 'Invalid type filter.'], 400);
            return;
        }
        if ($minCapacity < 0) {
            $this->json(['ok' => false, 'error' => 'min_capacity must be a non-negative integer.'], 400);
            return;
        }

        $filters = [];
        if ($type !== '')     { $filters['type']         = $type; }
        if ($minCapacity > 0) { $filters['min_capacity'] = $minCapacity; }
        if ($search !== '')   { $filters['search']       = $search; }

        $perPage    = 10;
        $spaceModel = new Space();
        $result     = $spaceModel->getAll($filters, $page, $perPage);
        $spaces     = $result['spaces'];
        $total      = $result['total'];
        $totalPages = max(1, (int) ceil($total / $perPage));

        foreach ($spaces as &$space) {
            $space['avg_rating'] = $spaceModel->getAverageRating((int) $space['id']);
        }
        unset($space);

        $this->json([
            'ok'          => true,
            'spaces'      => $spaces,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ]);
    }

    public function availability(): void {
        if (!Auth::isLoggedIn()) {
            $this->json(['ok' => false, 'error' => 'Unauthorized'], 401);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->json(['ok' => false, 'error' => 'Method Not Allowed'], 405);
            return;
        }

        if (!isset($_GET['space_id']) || !is_numeric($_GET['space_id']) || (int) $_GET['space_id'] < 1) {
            $this->json(['ok' => false, 'error' => 'space_id is required and must be a positive integer.'], 400);
            return;
        }
        $spaceId = (int) $_GET['space_id'];

        if (empty($_GET['date'])) {
            $this->json(['ok' => false, 'error' => 'date is required (format: YYYY-MM-DD).'], 400);
            return;
        }
        $dateStr = trim($_GET['date']);
        $date    = DateTime::createFromFormat('Y-m-d', $dateStr);
        if ($date === false || $date->format('Y-m-d') !== $dateStr) {
            $this->json(['ok' => false, 'error' => 'Invalid date format. Use YYYY-MM-DD.'], 400);
            return;
        }
        if ($date < new DateTime('today')) {
            $this->json(['ok' => false, 'error' => 'Date must be today or a future date.'], 400);
            return;
        }

        $slotModel        = new Slot();
        $allSlots         = $slotModel->getAll();
        $reservationModel = new Reservation();
        $bookedSlotIds    = $reservationModel->getBookedSlots($spaceId, $dateStr);
        $bookedSet        = array_flip(array_map('intval', $bookedSlotIds));

        $slots = [];
        foreach ($allSlots as $slot) {
            $slots[] = [
                'id'         => (int) $slot['id'],
                'start_time' => $slot['start_time'],
                'end_time'   => $slot['end_time'],
                'available'  => !isset($bookedSet[(int) $slot['id']]),
            ];
        }

        $this->json([
            'ok'       => true,
            'space_id' => $spaceId,
            'date'     => $dateStr,
            'slots'    => $slots,
        ]);
    }

    public function bookSpace(): void {
        if (!Auth::isLoggedIn()) {
            $this->json(['ok' => false, 'error' => 'Unauthorized'], 401);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Method Not Allowed'], 405);
            return;
        }

        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            $this->json(['ok' => false, 'error' => 'Invalid JSON body.'], 400);
            return;
        }

        $this->validateCsrfJson($body);

        if (!isset($body['space_id']) || !is_numeric($body['space_id']) || (int) $body['space_id'] < 1) {
            $this->json(['ok' => false, 'error' => 'space_id is required and must be a positive integer.'], 400);
            return;
        }
        if (!isset($body['slot_id']) || !is_numeric($body['slot_id']) || (int) $body['slot_id'] < 1) {
            $this->json(['ok' => false, 'error' => 'slot_id is required and must be a positive integer.'], 400);
            return;
        }
        if (empty($body['booking_date'])) {
            $this->json(['ok' => false, 'error' => 'booking_date is required (format: YYYY-MM-DD).'], 400);
            return;
        }

        $spaceId     = (int) $body['space_id'];
        $slotId      = (int) $body['slot_id'];
        $bookingDate = trim($body['booking_date']);
        $date        = DateTime::createFromFormat('Y-m-d', $bookingDate);
        if ($date === false || $date->format('Y-m-d') !== $bookingDate) {
            $this->json(['ok' => false, 'error' => 'Invalid booking_date format. Use YYYY-MM-DD.'], 400);
            return;
        }
        if ($date < new DateTime('today')) {
            $this->json(['ok' => false, 'error' => 'booking_date must be today or a future date.'], 400);
            return;
        }

        try {
            $reservationModel = new Reservation();
            $newId = $reservationModel->create(Auth::userId(), $spaceId, $slotId, $bookingDate);
            $this->json([
                'ok'             => true,
                'reservation_id' => $newId,
                'message'        => 'Booking submitted! Awaiting admin approval.',
            ]);
        } catch (Exception $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function cancelBooking(): void {
        if (!Auth::isLoggedIn()) {
            $this->json(['ok' => false, 'error' => 'Unauthorized'], 401);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Method Not Allowed'], 405);
            return;
        }

        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            $this->json(['ok' => false, 'error' => 'Invalid JSON body.'], 400);
            return;
        }

        $this->validateCsrfJson($body);

        if (!isset($body['reservation_id']) || !is_numeric($body['reservation_id']) || (int) $body['reservation_id'] < 1) {
            $this->json(['ok' => false, 'error' => 'reservation_id is required and must be a positive integer.'], 400);
            return;
        }
        $reservationId = (int) $body['reservation_id'];

        try {
            $reservationModel = new Reservation();
            $reservationModel->cancel($reservationId, Auth::userId(), Auth::userRole());
            $this->json(['ok' => true, 'message' => 'Reservation cancelled successfully.']);
        } catch (Exception $e) {
            $msg    = $e->getMessage();
            $status = stripos($msg, 'not found') !== false ? 404 : 403;
            $this->json(['ok' => false, 'error' => $msg], $status);
        }
    }

    public function assistantChat(): void {
        Auth::startSession();

        if (!isset($_SESSION['assistant_history']) || !is_array($_SESSION['assistant_history'])) {
            $_SESSION['assistant_history'] = [];
        }

        $assistant = new CampusAssistant();

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $this->json([
                'ok'          => true,
                'history'     => $_SESSION['assistant_history'],
                'suggestions' => $assistant->defaultSuggestions(),
            ]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'error' => 'Method Not Allowed'], 405);
            return;
        }

        $body = json_decode(file_get_contents('php://input'), true);
        if (!is_array($body)) {
            $this->json(['ok' => false, 'error' => 'Invalid JSON body.'], 400);
            return;
        }

        $this->validateCsrfJson($body);

        if (($body['action'] ?? 'send') === 'clear') {
            $_SESSION['assistant_history'] = [];
            $this->json([
                'ok'          => true,
                'history'     => [],
                'suggestions' => $assistant->defaultSuggestions(),
            ]);
            return;
        }

        $message = trim((string) ($body['message'] ?? ''));
        if ($message === '') {
            $this->json(['ok' => false, 'error' => 'Please enter a message.'], 400);
            return;
        }
        if (mb_strlen($message, 'UTF-8') > 1500) {
            $this->json(['ok' => false, 'error' => 'Message is too long (max 1500 characters).'], 400);
            return;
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

        $this->json([
            'ok'          => true,
            'reply'       => $result['reply'],
            'mode'        => $result['mode'],
            'suggestions' => $result['suggestions'],
            'history'     => $_SESSION['assistant_history'],
        ]);
    }
}
