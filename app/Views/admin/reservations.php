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
// admin/reservations.php — Admin Reservation Management
// ─────────────────────────────────────────────────────────────




Auth::startSession();
Auth::requireAdmin();

$reservationModel = new Reservation();

// ── Handle POST Approvals / Rejections ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid CSRF token. Action aborted.'];
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'reservations.php'));
        exit;
    }

    $action = $_POST['action'] ?? '';
    $id     = (int) ($_POST['id'] ?? 0);

    if ($id < 1) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid reservation ID.'];
    } elseif ($action === 'approve') {
        try {
            $reservationModel->setStatus($id, 'approved');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Reservation #' . $id . ' has been approved.'];
        } catch (Exception $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to approve: ' . $e->getMessage()];
        }
    } elseif ($action === 'reject') {
        try {
            $reservationModel->setStatus($id, 'rejected');
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Reservation #' . $id . ' has been rejected and removed.'];
        } catch (Exception $e) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to reject: ' . $e->getMessage()];
        }
    }

    $redirectUrl = $_SERVER['HTTP_REFERER'] ?? 'reservations.php';
    // Prevent redirect loop or external redirect
    if (!str_contains($redirectUrl, 'reservations.php') && !str_contains($redirectUrl, 'dashboard.php')) {
        $redirectUrl = 'reservations.php';
    }
    header('Location: ' . $redirectUrl);
    exit;
}

// ── GET: Load Reservations ──
$statusFilter = trim($_GET['status'] ?? '');
$filters = [];
if (in_array($statusFilter, ['pending', 'approved', 'rejected', 'cancelled'], true)) {
    $filters['status'] = $statusFilter;
}

$allReservations = $reservationModel->getAll($filters);

// Separate pending approvals from all bookings
$pendingReservations = array_filter($allReservations, fn($r) => $r['status'] === 'pending');

// Helper for status badges
function resStatusBadge(string $status): string {
    return match ($status) {
        'approved'  => '<span class="badge badge-approved"><i data-lucide="check" class="w-3 h-3"></i> Approved</span>',
        'pending'   => '<span class="badge badge-pending"><i data-lucide="clock" class="w-3 h-3"></i> Pending</span>',
        'rejected'  => '<span class="badge badge-rejected"><i data-lucide="x" class="w-3 h-3"></i> Rejected</span>',
        'cancelled' => '<span class="badge badge-cancelled"><i data-lucide="slash" class="w-3 h-3"></i> Cancelled</span>',
        default     => '<span class="badge badge-cancelled">' . htmlspecialchars(ucfirst($status), ENT_QUOTES, 'UTF-8') . '</span>',
    };
}

$pageTitle = 'Reservation Management';
include __DIR__ . '/../partials/header.php';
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

    <!-- Breadcrumb / Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
                <a href="<?= BASE_URL ?>/dashboard.php" class="hover:text-teal-700">Dashboard</a>
                <span>&bull;</span>
                <span class="text-slate-700 font-medium">Reservations</span>
            </div>
            <h1 class="text-2xl font-bold text-slate-800">Reservation Approvals & Log</h1>
            <p class="text-sm text-slate-500 mt-0.5">Approve, reject, or inspect all student resource bookings.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="<?= BASE_URL ?>/admin/export_csv.php" class="inline-flex items-center gap-1.5 btn-secondary text-sm px-4 py-2">
                <i data-lucide="download" class="w-4 h-4"></i>
                Export CSV
            </a>
            <a href="<?= BASE_URL ?>/dashboard.php" class="btn-secondary text-sm px-4 py-2">
                <i data-lucide="layout-grid" class="w-4 h-4"></i>
                Dashboard
            </a>
            <a href="<?= BASE_URL ?>/admin/classrooms_manage.php" class="btn-secondary text-sm px-4 py-2">
                <i data-lucide="school" class="w-4 h-4"></i>
                Classrooms
            </a>
            <a href="<?= BASE_URL ?>/admin/spaces_manage.php" class="btn-primary text-sm px-4 py-2">
                <i data-lucide="layers" class="w-4 h-4"></i>
                Manage Spaces
            </a>
        </div>
    </div>

    <!-- ── Section 1: Pending Approvals Queue ── -->
    <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden mb-10">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between bg-amber-50/40">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center">
                    <i data-lucide="clock" class="w-4 h-4"></i>
                </div>
                <div>
                    <h2 class="text-base font-bold text-slate-800">Pending Approvals Queue</h2>
                    <p class="text-xs text-slate-500">Bookings awaiting administrator decision (<?= count($pendingReservations) ?>)</p>
                </div>
            </div>
        </div>

        <?php if (empty($pendingReservations)): ?>
        <div class="p-10 text-center">
            <div class="w-12 h-12 rounded-full bg-green-50 text-green-600 flex items-center justify-center mx-auto mb-2">
                <i data-lucide="check-circle" class="w-6 h-6"></i>
            </div>
            <p class="text-sm font-medium text-slate-700">All caught up!</p>
            <p class="text-xs text-slate-400 mt-0.5">There are no pending space reservation requests at this time.</p>
        </div>
        <?php else: ?>
        <div class="table-wrapper border-0 rounded-none">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student</th>
                        <th>Space</th>
                        <th>Date</th>
                        <th>Slot</th>
                        <th>Status</th>
                        <th class="text-right">Decision</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingReservations as $res):
                        $slotTimes = substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5);
                    ?>
                    <tr>
                        <td class="font-mono text-xs text-slate-400">#<?= (int) $res['id'] ?></td>
                        <td class="font-semibold text-slate-800">
                            <?= htmlspecialchars($res['student_name'] ?? 'Student', ENT_QUOTES, 'UTF-8') ?>
                        </td>
                        <td><?= htmlspecialchars($res['space_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="whitespace-nowrap"><?= htmlspecialchars($res['booking_date'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="whitespace-nowrap font-mono text-xs text-slate-600"><?= $slotTimes ?></td>
                        <td><?= resStatusBadge($res['status']) ?></td>
                        <td class="text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                <form method="POST" action="reservations.php" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-green-600 hover:bg-green-700 text-white rounded-md text-xs font-semibold transition-colors shadow-sm">
                                        <i data-lucide="check" class="w-3.5 h-3.5"></i> Approve
                                    </button>
                                </form>
                                <form method="POST" action="reservations.php" class="inline" onsubmit="return confirm('Are you sure you want to reject reservation #<?= (int) $res['id'] ?>? This deletes the booking.');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-md text-xs font-semibold transition-colors shadow-sm">
                                        <i data-lucide="x" class="w-3.5 h-3.5"></i> Reject
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Section 2: All Bookings Log ── -->
    <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-slate-800">All Reservations History</h2>
                <p class="text-xs text-slate-500">Complete listing of past and upcoming reservations (<?= count($allReservations) ?>)</p>
            </div>

            <!-- Filter tabs -->
            <div class="flex items-center gap-2">
                <a href="reservations.php"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors
                          <?= $statusFilter === '' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    All
                </a>
                <a href="reservations.php?status=pending"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors
                          <?= $statusFilter === 'pending' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    Pending
                </a>
                <a href="reservations.php?status=approved"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors
                          <?= $statusFilter === 'approved' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                    Approved
                </a>
            </div>
        </div>

        <?php if (empty($allReservations)): ?>
        <div class="p-10 text-center text-slate-500 text-sm">
            No reservations found.
        </div>
        <?php else: ?>
        <div class="table-wrapper border-0 rounded-none">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Student</th>
                        <th>Space</th>
                        <th>Date</th>
                        <th>Slot</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allReservations as $res):
                        $slotTimes = substr($res['start_time'], 0, 5) . ' – ' . substr($res['end_time'], 0, 5);
                    ?>
                    <tr>
                        <td class="font-mono text-xs text-slate-400">#<?= (int) $res['id'] ?></td>
                        <td class="font-semibold text-slate-800">
                            <?= htmlspecialchars($res['student_name'] ?? 'Student', ENT_QUOTES, 'UTF-8') ?>
                        </td>
                        <td><?= htmlspecialchars($res['space_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="whitespace-nowrap"><?= htmlspecialchars($res['booking_date'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="whitespace-nowrap font-mono text-xs text-slate-600"><?= $slotTimes ?></td>
                        <td><?= resStatusBadge($res['status']) ?></td>
                        <td class="text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                <?php if ($res['status'] === 'pending'): ?>
                                <form method="POST" action="reservations.php" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-green-600 hover:bg-green-700 text-white rounded-md text-xs font-semibold transition-colors">
                                        <i data-lucide="check" class="w-3.5 h-3.5"></i> Approve
                                    </button>
                                </form>
                                <?php endif; ?>

                                <?php if (in_array($res['status'], ['pending', 'approved'], true)): ?>
                                <form method="POST" action="reservations.php" class="inline" onsubmit="return confirm('Are you sure you want to reject reservation #<?= (int) $res['id'] ?>? This deletes the booking.');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="id" value="<?= (int) $res['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-md text-xs font-semibold transition-colors">
                                        <i data-lucide="x" class="w-3.5 h-3.5"></i> Reject
                                    </button>
                                </form>
                                <?php else: ?>
                                <span class="text-xs text-slate-400">—</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>
