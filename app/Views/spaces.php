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
// spaces.php — Study Space Directory
// ─────────────────────────────────────────────────────────────




Auth::startSession();
Auth::requireLogin();

// ── Filter params ──
$filterType    = trim($_GET['type']        ?? '');
$filterMinCap  = (int) ($_GET['min_capacity'] ?? 0);
$filterSearch  = trim($_GET['search']      ?? '');
$page          = max(1, (int) ($_GET['page'] ?? 1));
$perPage       = 10;

$filters = [];
if ($filterType   !== '') $filters['type']         = $filterType;
if ($filterMinCap  >  0)  $filters['min_capacity'] = $filterMinCap;
if ($filterSearch !== '') $filters['search']        = $filterSearch;

$spaceModel = new Space();
$result     = $spaceModel->getAll($filters, $page, $perPage);
$spaces     = $result['spaces'];
$totalCount = $result['total'];
$totalPages = max(1, (int) ceil($totalCount / $perPage));

$rangeStart = $totalCount === 0 ? 0 : ($page - 1) * $perPage + 1;
$rangeEnd   = min($page * $perPage, $totalCount);

// Pagination URL helper
function paginationUrl(int $p): string {
    $params = $_GET;
    $params['page'] = $p;
    return '?' . http_build_query($params);
}

// Type icon helper
function typeIcon(string $type): string {
    return match ($type) {
        'desk'      => 'monitor',
        'cube'      => 'users',
        'room'      => 'door-open',
        'equipment' => 'cpu',
        default     => 'layout-grid',
    };
}

// Star rating helper (returns filled/empty star spans)
function starRating(float $rating): string {
    $html = '<div class="flex items-center gap-0.5">';
    for ($i = 1; $i <= 5; $i++) {
        if ($rating >= $i) {
            $html .= '<svg class="w-3.5 h-3.5 text-amber-400 fill-current" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>';
        } else {
            $html .= '<svg class="w-3.5 h-3.5 text-slate-300 fill-current" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>';
        }
    }
    $html .= '<span class="ml-1 text-xs text-slate-500">' . number_format($rating, 1) . '</span>';
    $html .= '</div>';
    return $html;
}

$pageTitle = 'Study Spaces';
include __DIR__ . '/partials/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Page heading -->
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-800">Study Spaces</h1>
        <p class="text-sm text-slate-500 mt-1">Find and book the perfect space at Metropolitan University, Sylhet.</p>
    </div>

    <!-- ── Filter bar ── -->
    <form method="GET" action="spaces.php" class="bg-white border border-slate-200 rounded-xl p-4 mb-8 shadow-sm">
        <div class="flex flex-col sm:flex-row gap-3 flex-wrap">
            <!-- Search -->
            <div class="flex-1 min-w-[200px]">
                <label class="sr-only" for="search">Search</label>
                <div class="relative">
                    <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none"></i>
                    <input type="text" id="search" name="search"
                           value="<?= htmlspecialchars($filterSearch, ENT_QUOTES, 'UTF-8') ?>"
                           placeholder="Search by name or equipment…"
                           class="w-full pl-9 pr-3 py-2.5 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-transparent">
                </div>
            </div>

            <!-- Type -->
            <div class="sm:w-44">
                <label class="sr-only" for="type">Space type</label>
                <select id="type" name="type"
                        class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500 bg-white">
                    <option value="" <?= $filterType === '' ? 'selected' : '' ?>>All Types</option>
                    <option value="desk"      <?= $filterType === 'desk'      ? 'selected' : '' ?>>Desk</option>
                    <option value="cube"      <?= $filterType === 'cube'      ? 'selected' : '' ?>>Discussion Cube</option>
                    <option value="room"      <?= $filterType === 'room'      ? 'selected' : '' ?>>Project Room</option>
                    <option value="equipment" <?= $filterType === 'equipment' ? 'selected' : '' ?>>Equipment</option>
                </select>
            </div>

            <!-- Min capacity -->
            <div class="sm:w-36">
                <label class="sr-only" for="min_capacity">Min seats</label>
                <input type="number" id="min_capacity" name="min_capacity" min="1" max="50"
                       value="<?= $filterMinCap > 0 ? $filterMinCap : '' ?>"
                       placeholder="Min seats"
                       class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500">
            </div>

            <!-- Submit -->
            <button type="submit"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-teal-700 text-white text-sm font-semibold rounded-lg hover:bg-teal-800 transition-colors whitespace-nowrap">
                <i data-lucide="search" class="w-4 h-4"></i>
                Search
            </button>

            <?php if ($filters !== []): ?>
            <a href="spaces.php"
               class="inline-flex items-center gap-1.5 px-4 py-2.5 text-sm text-slate-600 border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors whitespace-nowrap">
                <i data-lucide="x" class="w-4 h-4"></i>
                Clear
            </a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($spaces === []): ?>
    <!-- ── Empty state ── -->
    <div class="flex flex-col items-center justify-center py-20 text-center">
        <div class="w-16 h-16 rounded-full bg-slate-100 flex items-center justify-center mb-4">
            <i data-lucide="search-x" class="w-8 h-8 text-slate-400"></i>
        </div>
        <h3 class="text-lg font-semibold text-slate-700 mb-1">No spaces found</h3>
        <p class="text-slate-500 text-sm mb-5">No spaces match your current filters.</p>
        <a href="spaces.php" class="inline-flex items-center gap-2 px-4 py-2 bg-teal-700 text-white text-sm font-semibold rounded-lg hover:bg-teal-800 transition-colors">
            <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            Clear filters
        </a>
    </div>

    <?php else: ?>

    <!-- Results summary -->
    <div class="flex items-center justify-between mb-4">
        <p class="text-sm text-slate-500">
            Showing <span class="font-medium text-slate-700"><?= $rangeStart ?>–<?= $rangeEnd ?></span>
            of <span class="font-medium text-slate-700"><?= $totalCount ?></span> spaces
        </p>
    </div>

    <!-- ── Space grid ── -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-10">
        <?php foreach ($spaces as $space):
            $eqRaw  = trim($space['equipment'] ?? '');
            $eqList = $eqRaw !== '' ? array_filter(array_map('trim', explode(',', $eqRaw))) : [];
            $eqShow = array_slice($eqList, 0, 3);
            $eqMore = count($eqList) - count($eqShow);
            $avgRating = $spaceModel->getAverageRating((int) $space['id']);
            $typeBadge = match($space['type']) {
                'desk'      => 'Desk',
                'cube'      => 'Discussion Cube',
                'room'      => 'Project Room',
                'equipment' => 'Equipment',
                default     => ucfirst($space['type']),
            };
        ?>
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm hover:shadow-md transition-shadow flex flex-col">
            <!-- Image / Placeholder -->
            <div class="relative h-48 bg-gradient-to-br from-teal-600 to-teal-800 overflow-hidden">
                <?php
                $spCardImg = null;
                if (!empty($space['image'])) {
                    $imgBase = basename($space['image']);
                    if (file_exists(__DIR__ . '/../../uploads/spaces/' . $imgBase)) {
                        $spCardImg = BASE_URL . '/uploads/spaces/' . $imgBase;
                    }
                }
                ?>
                <?php if ($spCardImg): ?>
                    <img src="<?= htmlspecialchars($spCardImg, ENT_QUOTES, 'UTF-8') ?>"
                         alt="<?= htmlspecialchars($space['name'], ENT_QUOTES, 'UTF-8') ?>"
                         class="w-full h-full object-cover">
                <?php else: ?>
                    <div class="w-full h-full flex items-center justify-center">
                        <i data-lucide="<?= typeIcon($space['type']) ?>" class="w-14 h-14 text-teal-200 opacity-70"></i>
                    </div>
                <?php endif; ?>

                <!-- Type chip -->
                <span class="absolute top-3 left-3 px-2.5 py-1 bg-white/90 text-teal-700 text-xs font-semibold rounded-full backdrop-blur-sm">
                    <?= htmlspecialchars($typeBadge, ENT_QUOTES, 'UTF-8') ?>
                </span>

                <?php if ($space['status'] === 'maintenance'): ?>
                <div class="absolute bottom-0 left-0 right-0 bg-amber-500/90 text-white text-xs font-semibold text-center py-1.5 backdrop-blur-sm">
                    <i data-lucide="wrench" class="w-3 h-3 inline-block mr-1"></i>
                    Under Maintenance
                </div>
                <?php endif; ?>
            </div>

            <!-- Card body -->
            <div class="p-4 flex flex-col flex-1">
                <h3 class="text-base font-bold text-slate-800 mb-1 leading-tight">
                    <?= htmlspecialchars($space['name'], ENT_QUOTES, 'UTF-8') ?>
                </h3>

                <!-- Capacity -->
                <div class="flex items-center gap-1.5 text-sm text-slate-500 mb-2">
                    <i data-lucide="users" class="w-3.5 h-3.5 text-teal-600"></i>
                    <span>Seats: <?= (int) $space['capacity'] ?></span>
                </div>

                <!-- Star rating -->
                <div class="mb-3">
                    <?= starRating($avgRating) ?>
                </div>

                <!-- Equipment tags -->
                <?php if (!empty($eqShow)): ?>
                <div class="flex flex-wrap gap-1.5 mb-3">
                    <?php foreach ($eqShow as $eq): ?>
                        <span class="px-2 py-0.5 bg-slate-100 text-slate-600 text-xs rounded-full">
                            <?= htmlspecialchars($eq, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    <?php endforeach; ?>
                    <?php if ($eqMore > 0): ?>
                        <span class="px-2 py-0.5 bg-slate-100 text-slate-500 text-xs rounded-full">+<?= $eqMore ?> more</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Spacer -->
                <div class="flex-1"></div>

                <!-- Book Now button -->
                <button
                    class="book-now-btn mt-4 w-full py-2.5 bg-teal-700 text-white text-sm font-semibold rounded-lg hover:bg-teal-800 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    data-space-id="<?= (int) $space['id'] ?>"
                    data-space-name="<?= htmlspecialchars($space['name'], ENT_QUOTES, 'UTF-8') ?>"
                    <?= $space['status'] === 'maintenance' ? 'disabled title="Space is under maintenance"' : '' ?>>
                    <?php if ($space['status'] === 'maintenance'): ?>
                        <i data-lucide="wrench" class="w-4 h-4 inline mr-1"></i> Unavailable
                    <?php else: ?>
                        <i data-lucide="calendar" class="w-4 h-4 inline mr-1"></i> Book Now
                    <?php endif; ?>
                </button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ── Pagination ── -->
    <?php if ($totalPages > 1): ?>
    <nav aria-label="Pagination" class="flex items-center justify-center gap-1.5 flex-wrap">
        <?php if ($page > 1): ?>
            <a href="<?= htmlspecialchars(paginationUrl($page - 1), ENT_QUOTES, 'UTF-8') ?>"
               class="inline-flex items-center gap-1 px-3 py-2 text-sm text-slate-600 border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors">
                <i data-lucide="chevron-left" class="w-4 h-4"></i> Prev
            </a>
        <?php endif; ?>

        <?php for ($p = 1; $p <= $totalPages; $p++):
            if ($totalPages > 7 && abs($p - $page) > 2 && $p !== 1 && $p !== $totalPages) {
                if (($p === 2 && $page > 4) || ($p === $totalPages - 1 && $page < $totalPages - 3)) {
                    echo '<span class="px-2 py-2 text-slate-400 text-sm">…</span>';
                }
                continue;
            }
        ?>
            <a href="<?= htmlspecialchars(paginationUrl($p), ENT_QUOTES, 'UTF-8') ?>"
               class="inline-flex items-center justify-center w-10 h-10 text-sm rounded-lg border transition-colors
                      <?= $p === $page
                          ? 'bg-teal-700 text-white border-teal-700 font-semibold'
                          : 'text-slate-600 border-slate-200 hover:bg-slate-50' ?>">
                <?= $p ?>
            </a>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
            <a href="<?= htmlspecialchars(paginationUrl($page + 1), ENT_QUOTES, 'UTF-8') ?>"
               class="inline-flex items-center gap-1 px-3 py-2 text-sm text-slate-600 border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors">
                Next <i data-lucide="chevron-right" class="w-4 h-4"></i>
            </a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
</div>

<!-- ══════════════════════ BOOKING MODAL ══════════════════════ -->
<div id="bookingModal"
     class="fixed inset-0 z-50 hidden items-center justify-center p-4"
     role="dialog" aria-modal="true" aria-labelledby="modalTitle">

    <!-- Backdrop -->
    <div id="modalBackdrop"
         class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm"></div>

    <!-- Modal panel -->
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md mx-auto overflow-hidden">

        <!-- Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <div>
                <h2 id="modalTitle" class="text-lg font-bold text-slate-800">Book Space</h2>
                <p id="modalSpaceName" class="text-sm text-teal-600 font-medium mt-0.5"></p>
            </div>
            <button id="modalCloseBtn"
                    class="p-2 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors"
                    aria-label="Close modal">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <!-- Body -->
        <div class="px-6 py-5 space-y-5">
            <!-- Date picker -->
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="bookingDate">
                    Select Date
                </label>
                <input type="date" id="bookingDate"
                       min="<?= date('Y-m-d') ?>"
                       class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-teal-500">
            </div>

            <!-- Slots area -->
            <div>
                <p class="text-sm font-semibold text-slate-700 mb-2">Available Slots</p>
                <div id="slotsContainer"
                     class="min-h-[80px] flex items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50">
                    <p class="text-sm text-slate-400 py-4">Pick a date to see available slots</p>
                </div>
            </div>

            <!-- Messages -->
            <div id="bookingMessage" class="hidden"></div>
        </div>

        <!-- Footer -->
        <div class="px-6 pb-5 flex gap-3">
            <button id="cancelModalBtn"
                    class="flex-1 py-2.5 text-sm font-semibold text-slate-600 border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors">
                Cancel
            </button>
            <button id="confirmBookingBtn"
                    disabled
                    class="flex-1 py-2.5 text-sm font-semibold bg-teal-700 text-white rounded-lg hover:bg-teal-800 transition-colors disabled:opacity-40 disabled:cursor-not-allowed">
                Confirm Booking
            </button>
        </div>
    </div>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>
