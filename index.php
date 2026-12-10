<?php
/**
 * ============================================================
 *  DeskShare — Main Entry Point (Front Controller)
 * ============================================================
 *
 *  Request flow:
 *    Browser Request -> router.php / .htaccess -> index.php -> Router -> Controller -> Model -> View
 * ============================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/app/helpers.php';

use App\Core\Auth;
use App\Core\Router;
use App\Controllers\HomeController;
use App\Controllers\AuthController;
use App\Controllers\SpaceController;
use App\Controllers\ClassroomController;
use App\Controllers\AssistantController;
use App\Controllers\DashboardController;
use App\Controllers\ProfileController;
use App\Controllers\AdminController;
use App\Controllers\ApiController;

Auth::startSession();

$router     = new Router();
$home       = new HomeController();
$auth       = new AuthController();
$spaces     = new SpaceController();
$classrooms = new ClassroomController();
$assistant  = new AssistantController();
$dashboard  = new DashboardController();
$profile    = new ProfileController();
$admin      = new AdminController();
$api        = new ApiController();

// ── Public & Student Pages (clean URLs + .php aliases) ──
$router->get('/',               [$home, 'index']);
$router->get('/index.php',      [$home, 'index']);

$router->any('/login',          [$auth, 'login']);
$router->any('/login.php',      [$auth, 'login']);
$router->any('/signup',         [$auth, 'signup']);
$router->any('/signup.php',     [$auth, 'signup']);
$router->get('/logout',         [$auth, 'logout']);
$router->get('/logout.php',     [$auth, 'logout']);

$router->get('/spaces',         [$spaces, 'index']);
$router->get('/spaces.php',     [$spaces, 'index']);

$router->get('/classrooms',     [$classrooms, 'index']);
$router->get('/classrooms.php', [$classrooms, 'index']);

$router->get('/assistant',      [$assistant, 'index']);
$router->get('/assistant.php',  [$assistant, 'index']);

$router->any('/dashboard',      [$dashboard, 'index']);
$router->any('/dashboard.php',  [$dashboard, 'index']);

$router->any('/profile',        [$profile, 'show']);
$router->any('/profile.php',    [$profile, 'show']);

// ── Admin Pages ──
$router->get('/admin',                       [$admin, 'index']);
$router->get('/admin/',                      [$admin, 'index']);
$router->get('/admin/index.php',             [$admin, 'index']);
$router->any('/admin/reservations',          [$admin, 'reservations']);
$router->any('/admin/reservations.php',      [$admin, 'reservations']);
$router->any('/admin/spaces_manage',         [$admin, 'spaces']);
$router->any('/admin/spaces_manage.php',     [$admin, 'spaces']);
$router->any('/admin/classrooms_manage',     [$admin, 'classrooms']);
$router->any('/admin/classrooms_manage.php', [$admin, 'classrooms']);
$router->get('/admin/export_csv',            [$admin, 'exportCsv']);
$router->get('/admin/export_csv.php',        [$admin, 'exportCsv']);

// ── JSON APIs ──
$router->get('/api/spaces',              [$api, 'spaces']);
$router->get('/api/spaces.php',          [$api, 'spaces']);
$router->get('/api/availability',        [$api, 'availability']);
$router->get('/api/availability.php',    [$api, 'availability']);
$router->post('/api/book_space',         [$api, 'bookSpace']);
$router->post('/api/book_space.php',     [$api, 'bookSpace']);
$router->post('/api/cancel_booking',     [$api, 'cancelBooking']);
$router->post('/api/cancel_booking.php', [$api, 'cancelBooking']);
$router->any('/api/assistant_chat',      [$api, 'assistantChat']);
$router->any('/api/assistant_chat.php',  [$api, 'assistantChat']);

$router->dispatch(
    $_SERVER['REQUEST_URI'] ?? '/',
    $_SERVER['REQUEST_METHOD'] ?? 'GET'
);
