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
// classrooms.php — Student Live Classroom Status & Routine Lookup
// ─────────────────────────────────────────────────────────────
date_default_timezone_set('Asia/Dhaka');

$pageTitle = 'Classrooms & Routine';
require_once __DIR__ . '/partials/header.php';

$model = new ClassroomRoutine();

$selectedDate = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])) ? $_GET['date'] : date('Y-m-d');
$selectedDay  = in_array($_GET['day'] ?? '', ClassroomRoutine::DAYS, true)
    ? $_GET['day']
    : date('l', strtotime($selectedDate));
$selectedTime = (isset($_GET['time']) && preg_match('/^\d{2}:\d{2}$/', $_GET['time'])) ? $_GET['time'] : date('H:i');

$filters = [
    'availability' => $_GET['availability'] ?? '',
    'department'   => $_GET['dept'] ?? '',
    'batch'        => $_GET['batch'] ?? '',
    'room_type'    => $_GET['type'] ?? '',
    'search'       => $_GET['q'] ?? '',
];

$liveRooms   = $model->getClassroomLiveStatus($selectedDay, $selectedTime, $filters);
$departments = $model->getDistinctDepartments();
$batches     = $model->getDistinctBatches();

// Summary counts (for the selected day & time without availability filter)
$allForSummary = $model->getClassroomLiveStatus($selectedDay, $selectedTime, []);
$totalRooms    = count($allForSummary);
$freeCount     = count(array_filter($allForSummary, fn($r) => $r['is_free']));
$occupiedCount = $totalRooms - $freeCount;

// Full departmental routine lookup when dept/batch is chosen
$deptBatchRoutines = [];
if (!empty($filters['department']) || !empty($filters['batch'])) {
    $deptBatchRoutines = $model->getRoutines([
        'department' => $filters['department'],
        'batch'      => $filters['batch'],
    ]);
}
?>

<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Page Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-teal-50 text-teal-700 text-xs font-semibold mb-2">
                <i data-lucide="school" class="w-3.5 h-3.5"></i>
                Live Campus Classroom Tracker
            </div>
            <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Classrooms &amp; Departmental Routine</h1>
            <p class="text-sm text-slate-500 mt-1">
                Check which rooms are free right now, which class is running, and which department &amp; batch is scheduled.
            </p>
        </div>

        <?php if (Auth::isLoggedIn() && Auth::userRole() === 'admin'): ?>
            <a href="<?= BASE_URL ?>/admin/classrooms_manage.php" class="btn-primary text-sm px-4 py-2 self-start md:self-auto">
                <i data-lucide="settings" class="w-4 h-4"></i>
                Manage Classrooms &amp; Routine
            </a>
        <?php endif; ?>
    </div>

    <!-- Summary Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="bg-white border border-slate-200 rounded-xl p-4 flex items-center gap-3.5 shadow-sm">
            <div class="w-10 h-10 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center">
                <i data-lucide="building-2" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="text-xs font-medium text-slate-500">Active Classrooms</div>
                <div class="text-xl font-bold text-slate-900"><?= $totalRooms ?></div>
            </div>
        </div>
        <div class="bg-white border border-emerald-200 rounded-xl p-4 flex items-center gap-3.5 shadow-sm">
            <div class="w-10 h-10 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center">
                <i data-lucide="door-open" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="text-xs font-medium text-emerald-700">Free / Empty (<?= htmlspecialchars($selectedDay, ENT_QUOTES, 'UTF-8') ?>, <?= date('g:i A', strtotime($selectedTime)) ?>)</div>
                <div class="text-xl font-bold text-emerald-700"><?= $freeCount ?></div>
            </div>
        </div>
        <div class="bg-white border border-rose-200 rounded-xl p-4 flex items-center gap-3.5 shadow-sm">
            <div class="w-10 h-10 rounded-lg bg-rose-50 text-rose-700 flex items-center justify-center">
                <i data-lucide="users" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="text-xs font-medium text-rose-700">Class Running</div>
                <div class="text-xl font-bold text-rose-700"><?= $occupiedCount ?></div>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" action="classrooms.php" class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-5 shadow-sm mb-8">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Date (<?= htmlspecialchars($selectedDay, ENT_QUOTES, 'UTF-8') ?>)</label>
                <input type="date" name="date" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?>"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Class Time</label>
                <input type="time" name="time" value="<?= htmlspecialchars($selectedTime, ENT_QUOTES, 'UTF-8') ?>"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Room Status</label>
                <select name="availability" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    <option value="">All Rooms</option>
                    <option value="free" <?= $filters['availability'] === 'free' ? 'selected' : '' ?>>Free / Empty Only</option>
                    <option value="occupied" <?= $filters['availability'] === 'occupied' ? 'selected' : '' ?>>In Class Only</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Department</label>
                <select name="dept" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>" <?= $filters['department'] === $d ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Batch</label>
                <select name="batch" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    <option value="">All Batches</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?>" <?= $filters['batch'] === $b ? 'selected' : '' ?>>
                            <?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Search Room</label>
                <input type="text" name="q" value="<?= htmlspecialchars($filters['search'], ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Room 301, Lab..."
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 mt-4 pt-3 border-t border-slate-100">
            <div class="flex items-center gap-2 text-xs text-slate-500">
                <i data-lucide="clock" class="w-3.5 h-3.5 text-teal-700"></i>
                Showing status for <strong><?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($selectedDay, ENT_QUOTES, 'UTF-8') ?>)</strong> at <strong><?= date('g:i A', strtotime($selectedTime)) ?></strong>
            </div>
            <div class="flex items-center gap-2">
                <a href="classrooms.php" class="btn-secondary text-xs px-3 py-2">Reset to Now</a>
                <button type="submit" class="btn-primary text-xs px-4 py-2">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i> Check Rooms
                </button>
            </div>
        </div>
    </form>

    <!-- Classroom Cards Grid -->
    <?php if (empty($liveRooms)): ?>
        <div class="bg-white border border-slate-200 rounded-2xl p-12 text-center text-slate-500 mb-10">
            <i data-lucide="search-x" class="w-10 h-10 mx-auto text-slate-300 mb-3"></i>
            <p class="font-medium text-slate-700">No classrooms match your current filters.</p>
            <p class="text-xs mt-1">Try resetting filters or choosing another day/time.</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 mb-12">
            <?php foreach ($liveRooms as $idx => $rm):
                $isFree   = $rm['is_free'];
                $curr     = $rm['current_class'];
                $next     = $rm['next_class'];
                $schedule = $rm['day_schedule'];
            ?>
            <div class="bg-white border <?= $isFree ? 'border-emerald-200' : 'border-rose-200' ?> rounded-2xl shadow-sm hover:shadow-md transition-shadow overflow-hidden flex flex-col">
                <!-- Card Top -->
                <div class="p-5 flex-1">
                    <div class="flex items-start justify-between gap-2 mb-3">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900">
                                <?= htmlspecialchars($rm['room_number'], ENT_QUOTES, 'UTF-8') ?>
                            </h2>
                            <p class="text-xs text-slate-500">
                                <?= htmlspecialchars($rm['building'], ENT_QUOTES, 'UTF-8') ?>
                                <?= !empty($rm['floor']) ? ' &bull; ' . htmlspecialchars($rm['floor'], ENT_QUOTES, 'UTF-8') : '' ?>
                                &bull; <?= (int) $rm['capacity'] ?> seats
                            </p>
                        </div>

                        <?php if ($isFree): ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                FREE
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200 shrink-0">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                IN CLASS
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($rm['facilities'])): ?>
                        <p class="text-xs text-slate-500 mb-4 flex items-center gap-1.5">
                            <i data-lucide="monitor" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                            <span><?= htmlspecialchars($rm['facilities'], ENT_QUOTES, 'UTF-8') ?></span>
                        </p>
                    <?php endif; ?>

                    <!-- Current Status Box -->
                    <?php if (!$isFree && $curr): ?>
                        <div class="rounded-xl bg-rose-50/70 border border-rose-100 p-3.5 space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-rose-800">
                                    <?= htmlspecialchars($curr['course_code'], ENT_QUOTES, 'UTF-8') ?> &mdash; <?= htmlspecialchars($curr['course_title'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                <span class="px-2 py-0.5 rounded bg-white border border-rose-200 font-semibold text-rose-700">
                                    <?= htmlspecialchars($curr['department'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <span class="px-2 py-0.5 rounded bg-white border border-rose-200 font-medium text-slate-700">
                                    <?= htmlspecialchars($curr['batch'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <div class="text-xs text-slate-600 flex items-center justify-between pt-1">
                                <span><i data-lucide="user" class="w-3 h-3 inline mr-1"></i><?= htmlspecialchars($curr['instructor_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="font-medium"><?= date('g:i A', strtotime($curr['start_time'])) ?> &ndash; <?= date('g:i A', strtotime($curr['end_time'])) ?></span>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="rounded-xl bg-emerald-50/70 border border-emerald-100 p-3.5">
                            <div class="text-xs font-semibold text-emerald-800">
                                Room is empty right now
                            </div>
                            <div class="text-xs text-emerald-700 mt-0.5">
                                <?php if ($next): ?>
                                    Next class: <strong><?= htmlspecialchars($next['course_code'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    (<?= htmlspecialchars($next['department'] . ' - ' . $next['batch'], ENT_QUOTES, 'UTF-8') ?>)
                                    at <?= date('g:i A', strtotime($next['start_time'])) ?>
                                <?php else: ?>
                                    No more classes scheduled for <?= htmlspecialchars($selectedDay, ENT_QUOTES, 'UTF-8') ?>.
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Day Schedule Toggle -->
                <div class="border-t border-slate-100 bg-slate-50/70 px-5 py-3">
                    <button type="button"
                            onclick="document.getElementById('roomSched<?= $idx ?>').classList.toggle('hidden')"
                            class="w-full flex items-center justify-between text-xs font-semibold text-teal-700 hover:text-teal-900">
                        <span><?= htmlspecialchars($selectedDay, ENT_QUOTES, 'UTF-8') ?> Routine (<?= count($schedule) ?> classes)</span>
                        <i data-lucide="chevron-down" class="w-4 h-4"></i>
                    </button>

                    <div id="roomSched<?= $idx ?>" class="hidden mt-3 space-y-2">
                        <?php if (empty($schedule)): ?>
                            <p class="text-xs text-slate-500 italic">No classes scheduled on <?= htmlspecialchars($selectedDay, ENT_QUOTES, 'UTF-8') ?>.</p>
                        <?php else: ?>
                            <?php foreach ($schedule as $slot): ?>
                                <div class="bg-white border border-slate-200 rounded-lg p-2.5 text-xs">
                                    <div class="flex items-center justify-between font-semibold text-slate-800">
                                        <span><?= htmlspecialchars($slot['course_code'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($slot['department'] . ' • ' . $slot['batch'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                        <span class="text-teal-700"><?= date('g:i A', strtotime($slot['start_time'])) ?>–<?= date('g:i A', strtotime($slot['end_time'])) ?></span>
                                    </div>
                                    <div class="text-slate-500 mt-0.5">
                                        <?= htmlspecialchars($slot['course_title'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($slot['instructor_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Department & Batch Weekly Routine Table (shown when dept or batch is selected) -->
    <?php if (!empty($filters['department']) || !empty($filters['batch'])): ?>
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
            <h2 class="text-lg font-bold text-slate-900 mb-1">
                Weekly Routine
                <?= !empty($filters['department']) ? '— ' . htmlspecialchars($filters['department'], ENT_QUOTES, 'UTF-8') : '' ?>
                <?= !empty($filters['batch']) ? ' (' . htmlspecialchars($filters['batch'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
            </h2>
            <p class="text-xs text-slate-500 mb-4">All scheduled classes matching your selected department/batch across the week.</p>

            <?php if (empty($deptBatchRoutines)): ?>
                <p class="text-sm text-slate-500">No classes found for this selection.</p>
            <?php else: ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Day</th>
                                <th>Time</th>
                                <th>Room</th>
                                <th>Dept &amp; Batch</th>
                                <th>Course</th>
                                <th>Instructor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deptBatchRoutines as $rt): ?>
                            <tr>
                                <td class="font-semibold text-slate-800"><?= htmlspecialchars($rt['day_of_week'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-xs text-slate-600 whitespace-nowrap">
                                    <?= date('g:i A', strtotime($rt['start_time'])) ?> &ndash; <?= date('g:i A', strtotime($rt['end_time'])) ?>
                                </td>
                                <td class="font-semibold text-teal-700"><?= htmlspecialchars($rt['room_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <span class="chip chip-teal"><?= htmlspecialchars($rt['department'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="chip ml-1"><?= htmlspecialchars($rt['batch'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <div class="font-semibold text-slate-800 text-sm"><?= htmlspecialchars($rt['course_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <div class="text-xs text-slate-500"><?= htmlspecialchars($rt['course_title'], ENT_QUOTES, 'UTF-8') ?></div>
                                </td>
                                <td class="text-sm text-slate-700"><?= htmlspecialchars($rt['instructor_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
