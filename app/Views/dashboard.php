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
// ─────────────────────────────────────────────────────────────
// dashboard.php — Unified Dashboard (Student & Admin views)
// ─────────────────────────────────────────────────────────────





Auth::startSession();
Auth::requireLogin();

$userRole = Auth::userRole();
$userId   = Auth::userId();
$userName = $_SESSION['user_name'] ?? 'User';

$reservationModel = new Reservation();

// Status badge helper
function renderStatusBadge(string $status): string {
    return match ($status) {
        'approved'  => '<span class="badge badge-approved"><i data-lucide="check" class="w-3 h-3"></i> Approved</span>',
        'pending'   => '<span class="badge badge-pending"><i data-lucide="clock" class="w-3 h-3"></i> Pending</span>',
        'rejected'  => '<span class="badge badge-rejected"><i data-lucide="x" class="w-3 h-3"></i> Rejected</span>',
        'cancelled' => '<span class="badge badge-cancelled"><i data-lucide="slash" class="w-3 h-3"></i> Cancelled</span>',
        default     => '<span class="badge badge-cancelled">' . htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8') . '</span>',
    };
}

// Type badge helper
function renderTypeBadge(string $type): string {
    return match ($type) {
        'desk'      => '<span class="chip">Desk</span>',
        'cube'      => '<span class="chip">Cube</span>',
        'room'      => '<span class="chip">Room</span>',
        'equipment' => '<span class="chip">Equipment</span>',
        default     => '<span class="chip">' . htmlspecialchars(ucfirst($type), ENT_QUOTES, 'UTF-8') . '</span>',
    };
}

$pageTitle = 'Dashboard';
include __DIR__ . '/partials/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Flash message -->
    <?php if (!empty($_SESSION['flash'])):
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        $alertClass = ($flash['type'] ?? '') === 'error' ? 'alert-error' : 'alert-success';
        $iconName   = ($flash['type'] ?? '') === 'error' ? 'alert-circle' : 'check-circle';
    ?>
    <div class="alert <?= $alertClass ?> mb-6">
        <i data-lucide="<?= $iconName ?>" class="w-5 h-5 flex-shrink-0"></i>
        <span><?= htmlspecialchars($flash['msg'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <?php if ($userRole === 'admin'): ?>
    <!-- ════════════════════════ ADMIN DASHBOARD ════════════════════════ -->
    <?php
    $analytics = $reservationModel->getAnalytics();

    // Reservations filter & pagination
    $statusFilter = trim($_GET['status'] ?? '');
    $page         = max(1, (int) ($_GET['page'] ?? 1));
    $perPage      = 10;

    $filters = [];
    if (in_array($statusFilter, ['pending', 'approved', 'rejected', 'cancelled'], true)) {
        $filters['status'] = $statusFilter;
    }

    $allReservations = $reservationModel->getAll($filters);
    $totalAdminCount = count($allReservations);
    $totalAdminPages = max(1, (int) ceil($totalAdminCount / $perPage));
    $pagedReservations = array_slice($allReservations, ($page - 1) * $perPage, $perPage);

    function adminPaginationUrl(int $p): string {
        $params = $_GET;
        $params['page'] = $p;
        return '?' . http_build_query($params);
    }
    ?>

    <!-- Admin header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Admin Dashboard</h1>
            <p class="text-sm text-slate-500 mt-1">Overview of bookings, campus spaces, and reservation requests.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="<?= BASE_URL ?>/admin/export_csv.php" class="inline-flex items-center gap-1.5 btn-secondary text-sm px-4 py-2">
                <i data-lucide="download" class="w-4 h-4"></i>
                Export CSV
            </a>
            <a href="<?= BASE_URL ?>/admin/spaces_manage.php" class="btn-primary text-sm px-4 py-2">
                <i data-lucide="layers" class="w-4 h-4"></i>
                Manage Spaces
            </a>
            <a href="<?= BASE_URL ?>/admin/classrooms_manage.php" class="btn-secondary text-sm px-4 py-2">
                <i data-lucide="school" class="w-4 h-4"></i>
                Classrooms &amp; Routine
            </a>
            <a href="<?= BASE_URL ?>/admin/reservations.php" class="btn-secondary text-sm px-4 py-2">
                <i data-lucide="calendar" class="w-4 h-4"></i>
                Approvals Hub
            </a>
        </div>
    </div>

    <!-- Analytics cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <!-- Active Bookings -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-green-50 text-green-600 flex items-center justify-center flex-shrink-0">
                <i data-lucide="check-circle" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Active Bookings</p>
                <p class="text-2xl font-bold text-slate-800 mt-0.5"><?= $analytics['active_bookings'] ?></p>
            </div>
        </div>

        <!-- Pending Approvals -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center flex-shrink-0">
                <i data-lucide="clock" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Pending Approvals</p>
                <p class="text-2xl font-bold text-slate-800 mt-0.5"><?= $analytics['pending_approvals'] ?></p>
            </div>
        </div>

        <!-- Busiest Slot -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0">
                <i data-lucide="bar-chart-2" class="w-6 h-6"></i>
            </div>
            <div class="overflow-hidden">
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Busiest Time Slot</p>
                <p class="text-lg font-bold text-slate-800 mt-0.5 truncate"><?= htmlspecialchars($analytics['busiest_slot'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>

        <!-- Most Booked Space -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0">
                <i data-lucide="star" class="w-6 h-6"></i>
            </div>
            <div class="overflow-hidden">
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Most Booked Space</p>
                <p class="text-lg font-bold text-slate-800 mt-0.5 truncate"><?= htmlspecialchars($analytics['most_booked_space'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>
    </div>

    <!-- Reservations management section -->
    <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="p-5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="text-lg font-bold text-slate-800">All Reservations</h2>
                <p class="text-xs text-slate-500 mt-0.5">Manage and review student space reservations.</p>
            </div>

            <!-- Filter tabs -->
            <div class="flex items-center gap-2">
                <a href="dashboard.php"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors
                          <?= $statusFilter === '' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    All
                </a>
                <a href="dashboard.php?status=pending"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors
                          <?= $statusFilter === 'pending' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    Pending
                </a>
                <a href="dashboard.php?status=approved"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors
                          <?= $statusFilter === 'approved' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    Approved
                </a>
            </div>
        </div>

        <?php if (empty($pagedReservations)): ?>
        <div class="p-12 text-center">
            <div class="w-12 h-12 rounded-full bg-slate-100 flex items-center justify-center mx-auto mb-3">
                <i data-lucide="inbox" class="w-6 h-6 text-slate-400"></i>
            </div>
            <p class="text-sm font-medium text-slate-600">No reservations found for this filter.</p>
        </div>
        <?php else: ?>
        <div class="table-wrapper border-0 rounded-none">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Space</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Slot</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pagedReservations as $res):
                        $slotTimes = substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5);
                    ?>
                    <tr>
                        <td class="font-medium text-slate-800">
                            <?= htmlspecialchars($res['student_name'] ?? 'Student', ENT_QUOTES, 'UTF-8') ?>
                        </td>
                        <td><?= htmlspecialchars($res['space_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= renderTypeBadge($res['space_type'] ?? '') ?></td>
                        <td class="whitespace-nowrap"><?= htmlspecialchars($res['booking_date'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="whitespace-nowrap font-mono text-xs text-slate-600"><?= $slotTimes ?></td>
                        <td><?= renderStatusBadge($res['status']) ?></td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-2">
                                <?php if ($res['status'] === 'pending'): ?>
                                <form method="POST" action="admin/reservations.php" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-green-600 hover:bg-green-700 text-white rounded-md text-xs font-semibold transition-colors">
                                        <i data-lucide="check" class="w-3.5 h-3.5"></i> Approve
                                    </button>
                                </form>
                                <?php endif; ?>

                                <?php if (in_array($res['status'], ['pending', 'approved'], true)): ?>
                                <form method="POST" action="admin/reservations.php" class="inline" onsubmit="return confirm('Are you sure you want to reject this reservation? This will remove the booking.');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-md text-xs font-semibold transition-colors">
                                        <i data-lucide="x" class="w-3.5 h-3.5"></i> Reject
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Admin table pagination -->
        <?php if ($totalAdminPages > 1): ?>
        <div class="p-4 border-t border-slate-100 flex items-center justify-between">
            <p class="text-xs text-slate-500">
                Page <?= $page ?> of <?= $totalAdminPages ?> (<?= $totalAdminCount ?> reservations total)
            </p>
            <div class="flex items-center gap-2">
                <?php if ($page > 1): ?>
                <a href="<?= htmlspecialchars(adminPaginationUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>"
                   class="btn-secondary btn-sm">
                    Prev
                </a>
                <?php endif; ?>
                <?php if ($page < $totalAdminPages): ?>
                <a href="<?= htmlspecialchars(adminPaginationUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>"
                   class="btn-secondary btn-sm">
                    Next
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php else: ?>
    <!-- ════════════════════════ STUDENT DASHBOARD ════════════════════════ -->
    <?php
    $myReservations = $reservationModel->getByUser($userId);
    $totalCount     = count($myReservations);
    $pendingCount   = 0;
    $approvedCount  = 0;

    foreach ($myReservations as $r) {
        if ($r['status'] === 'pending')  $pendingCount++;
        if ($r['status'] === 'approved') $approvedCount++;
    }
    ?>

    <!-- Student welcome -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">
                Welcome back, <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>!
            </h1>
            <p class="text-sm text-slate-500 mt-1">Here is a summary of your campus study space bookings.</p>
        </div>
        <div>
            <a href="<?= BASE_URL ?>/spaces.php" class="btn-primary text-sm px-4 py-2">
                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                Browse & Book Spaces
            </a>
        </div>
    </div>

    <!-- Mini stats -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 mb-8">
        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0">
                <i data-lucide="calendar" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Bookings</p>
                <p class="text-2xl font-bold text-slate-800 mt-0.5"><?= $totalCount ?></p>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center flex-shrink-0">
                <i data-lucide="clock" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Pending Approvals</p>
                <p class="text-2xl font-bold text-slate-800 mt-0.5"><?= $pendingCount ?></p>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-green-50 text-green-600 flex items-center justify-center flex-shrink-0">
                <i data-lucide="check-circle" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Approved Bookings</p>
                <p class="text-2xl font-bold text-slate-800 mt-0.5"><?= $approvedCount ?></p>
            </div>
        </div>
    </div>

    <!-- My Reservations -->
    <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden mb-8">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-800">My Reservations</h2>
            <a href="<?= BASE_URL ?>/spaces.php" class="text-xs font-semibold text-teal-700 hover:text-teal-800">
                Find more spaces &rarr;
            </a>
        </div>

        <?php if (empty($myReservations)): ?>
        <!-- Empty state -->
        <div class="p-12 text-center">
            <div class="w-16 h-16 rounded-full bg-slate-100 flex items-center justify-center mx-auto mb-4">
                <i data-lucide="calendar-x" class="w-8 h-8 text-slate-400"></i>
            </div>
            <h3 class="text-base font-bold text-slate-700 mb-1">No reservations yet</h3>
            <p class="text-sm text-slate-500 mb-6">You have no reservations yet. Browse spaces to book one.</p>
            <a href="<?= BASE_URL ?>/spaces.php" class="btn-primary text-sm px-5 py-2.5">
                <i data-lucide="search" class="w-4 h-4"></i>
                Browse Study Spaces
            </a>
        </div>
        <?php else: ?>
        <div class="table-wrapper border-0 rounded-none">
            <table id="reservationsTable">
                <thead>
                    <tr>
                        <th>Space</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Time Slot</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myReservations as $res):
                        $slotTimes = substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5);
                    ?>
                    <tr data-row-id="<?= (int) $res['id'] ?>">
                        <td class="font-semibold text-slate-800">
                            <?= htmlspecialchars($res['space_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </td>
                        <td><?= renderTypeBadge($res['space_type'] ?? '') ?></td>
                        <td class="whitespace-nowrap text-slate-600"><?= htmlspecialchars($res['booking_date'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="whitespace-nowrap font-mono text-xs text-slate-600"><?= $slotTimes ?></td>
                        <td><?= renderStatusBadge($res['status']) ?></td>
                        <td class="text-right">
                            <?php if (in_array($res['status'], ['pending', 'approved'], true)): ?>
                            <button type="button"
                                    data-reservation-id="<?= (int) $res['id'] ?>"
                                    class="cancel-reservation-btn px-3 py-1.5 text-xs font-semibold text-red-600 hover:text-red-700 border border-red-200 hover:border-red-300 hover:bg-red-50 rounded-lg transition-colors">
                                Cancel
                            </button>
                            <?php else: ?>
                            <span class="text-xs text-slate-400">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/partials/footer.php'; ?>
