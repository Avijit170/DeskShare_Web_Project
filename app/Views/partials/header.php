<?php
use App\Core\Auth;
use App\Core\Database;
use App\Core\Uploader;
use App\Models\User;
use App\Models\Space;
use App\Models\Slot;
use App\Models\Reservation;
use App\Models\ClassroomRoutine;
use App\Models\RoutinePdfParser;
use App\Models\CampusAssistant;
Auth::startSession();

// Ensure CSRF token exists
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Determine active page from request path (supports both /spaces and /spaces.php)
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$currentPage = basename($reqPath);
if ($currentPage === '' || $currentPage === 'deskshare') {
    $currentPage = 'index.php';
} elseif (!str_ends_with($currentPage, '.php')) {
    $currentPage .= '.php';
}

// Nav items
$navItems = [
    'index.php'      => 'Home',
    'spaces.php'     => 'Spaces',
    'classrooms.php' => 'Classrooms',
    'dashboard.php'  => 'Dashboard',
    'assistant.php'  => 'AI Assistant',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . ' — DeskShare' : 'DeskShare — Campus Study Space Reservations'; ?></title>

    <!-- Google Fonts: Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Lucide Icons CDN -->
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>

    <!-- Custom design system -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/custom.css">

    <script>
        // Tailwind custom config — preserve full teal scale alongside custom brand shades
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        teal: {
                            50:  '#f0fdfa',
                            100: '#ccfbf1',
                            200: '#99f6e4',
                            300: '#5eead4',
                            400: '#2dd4bf',
                            500: '#14b8a6',
                            600: '#0d9488',
                            700: '#0f766e',
                            800: '#0d6660',
                            900: '#0a5750',
                            950: '#042f2e',
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui'],
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased min-h-screen flex flex-col">

<!-- ═══════════════════════════════ NAVBAR ═══════════════════════════════ -->
<header class="bg-white/90 backdrop-blur-md border-b border-slate-200/80 sticky top-0 z-50 shadow-sm">
    <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">

            <!-- Logo / Wordmark -->
            <a href="<?php echo BASE_URL; ?>/index.php"
               class="flex items-center gap-2.5 group select-none">
                <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-teal-600 to-teal-800 flex items-center justify-center shadow-sm group-hover:shadow transition-shadow">
                    <i data-lucide="layout-dashboard" class="w-5 h-5 text-white"></i>
                </div>
                <span class="text-xl font-bold text-slate-900 tracking-tight group-hover:text-teal-700 transition-colors">
                    Desk<span class="text-teal-700">Share</span>
                </span>
            </a>

            <!-- Desktop Nav Links -->
            <div class="hidden md:flex items-center gap-1">
                <?php foreach ($navItems as $page => $label): ?>
                    <?php $isActive = ($currentPage === $page); ?>
                    <a href="<?php echo BASE_URL . '/' . $page; ?>"
                       class="px-3 py-2 rounded-md text-sm font-medium transition-colors
                              <?php echo $isActive
                                  ? 'bg-teal-50 text-teal-700 font-semibold'
                                  : 'text-slate-600 hover:text-teal-700 hover:bg-slate-50'; ?>">
                        <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Right side: auth controls -->
            <div class="hidden md:flex items-center gap-3">
                <?php if (Auth::isLoggedIn()): ?>
                    <!-- User dropdown -->
                    <div class="relative" id="userMenuContainer">
                        <button id="userMenuBtn"
                                onclick="toggleUserMenu()"
                                class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-medium text-slate-700 hover:bg-slate-100 transition-colors focus:outline-none focus:ring-2 focus:ring-teal-500">
                            <div class="w-7 h-7 rounded-full bg-teal-100 flex items-center justify-center">
                                <i data-lucide="user" class="w-4 h-4 text-teal-700"></i>
                            </div>
                            <span class="max-w-[120px] truncate">
                                <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Account', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400"></i>
                        </button>
                        <!-- Dropdown panel -->
                        <div id="userMenuPanel"
                             class="hidden absolute right-0 mt-2 w-48 bg-white rounded-xl shadow-lg border border-slate-200 py-1 z-50">
                            <?php if (Auth::userRole() === 'admin'): ?>
                                <a href="<?php echo BASE_URL; ?>/admin/index.php"
                                   class="flex items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                    <i data-lucide="shield" class="w-4 h-4 text-amber-600"></i>
                                    Admin Panel
                                </a>
                                <a href="<?php echo BASE_URL; ?>/admin/classrooms_manage.php"
                                   class="flex items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                    <i data-lucide="school" class="w-4 h-4 text-teal-600"></i>
                                    Classrooms &amp; Routine
                                </a>
                                <div class="border-t border-slate-100 my-1"></div>
                            <?php endif; ?>
                            <a href="<?php echo BASE_URL; ?>/dashboard.php"
                               class="flex items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                <i data-lucide="layout-grid" class="w-4 h-4 text-teal-600"></i>
                                Dashboard
                            </a>
                            <a href="<?php echo BASE_URL; ?>/profile.php"
                               class="flex items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                                <i data-lucide="user-circle" class="w-4 h-4 text-teal-600"></i>
                                My Profile
                            </a>
                            <div class="border-t border-slate-100 my-1"></div>
                            <a href="<?php echo BASE_URL; ?>/logout.php"
                               class="flex items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                                <i data-lucide="log-out" class="w-4 h-4"></i>
                                Sign Out
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?php echo BASE_URL; ?>/login.php"
                       class="btn-secondary text-sm px-4 py-2">
                        Log In
                    </a>
                    <a href="<?php echo BASE_URL; ?>/signup.php"
                       class="btn-primary text-sm px-4 py-2">
                        Sign Up Free
                    </a>
                <?php endif; ?>
            </div>

            <!-- Mobile hamburger -->
            <button id="mobileMenuBtn"
                    onclick="toggleMobileMenu()"
                    class="md:hidden p-2 rounded-lg text-slate-600 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-teal-500"
                    aria-label="Toggle navigation menu">
                <i data-lucide="menu" class="w-6 h-6" id="hamburgerIcon"></i>
            </button>
        </div>

        <!-- ── Mobile Nav Panel ── -->
        <div id="mobileMenu" class="hidden md:hidden border-t border-slate-100 py-3 pb-4 space-y-1">
            <?php foreach ($navItems as $page => $label): ?>
                <?php $isActive = ($currentPage === $page); ?>
                <a href="<?php echo BASE_URL . '/' . $page; ?>"
                   class="block px-3 py-2 rounded-md text-sm font-medium transition-colors
                          <?php echo $isActive
                              ? 'bg-teal-50 text-teal-700 font-semibold'
                              : 'text-slate-600 hover:text-teal-700 hover:bg-slate-50'; ?>">
                    <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php endforeach; ?>

            <div class="border-t border-slate-100 my-2"></div>

            <?php if (Auth::isLoggedIn()): ?>
                <div class="px-3 py-2 text-xs font-semibold text-slate-400 uppercase tracking-wider">
                    <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Account', ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <?php if (Auth::userRole() === 'admin'): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/index.php"
                       class="block px-3 py-2 rounded-md text-sm text-slate-700 hover:bg-slate-50">Admin Panel</a>
                    <a href="<?php echo BASE_URL; ?>/admin/classrooms_manage.php"
                       class="block px-3 py-2 rounded-md text-sm text-slate-700 hover:bg-slate-50">Manage Classrooms &amp; Routine</a>
                <?php endif; ?>
                <a href="<?php echo BASE_URL; ?>/dashboard.php"
                   class="block px-3 py-2 rounded-md text-sm text-slate-700 hover:bg-slate-50">Dashboard</a>
                <a href="<?php echo BASE_URL; ?>/profile.php"
                   class="block px-3 py-2 rounded-md text-sm text-slate-700 hover:bg-slate-50">My Profile</a>
                <a href="<?php echo BASE_URL; ?>/logout.php"
                   class="block px-3 py-2 rounded-md text-sm text-red-600 hover:bg-red-50">Sign Out</a>
            <?php else: ?>
                <a href="<?php echo BASE_URL; ?>/login.php"
                   class="block px-3 py-2 rounded-md text-sm font-medium text-teal-700 hover:bg-teal-50">Log In</a>
                <a href="<?php echo BASE_URL; ?>/signup.php"
                   class="block px-3 py-2 rounded-md text-sm font-medium bg-teal-700 text-white hover:bg-teal-800">Sign Up Free</a>
            <?php endif; ?>
        </div>
    </nav>
</header>

<!-- ═════════════════════ Main content wrapper starts here ═════════════════════ -->
<main class="flex-1">
