<?php
// ─────────────────────────────────────────────────────────────
// admin/classrooms_manage.php — Admin Classrooms & Departmental Routine CRUD
// ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/ClassroomRoutine.php';

Auth::startSession();
Auth::requireAdmin();

$model = new ClassroomRoutine();

// ── Handle POST Actions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid CSRF token. Action aborted.'];
        header('Location: classrooms_manage.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_classroom') {
            $model->createClassroom($_POST);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Classroom "' . trim($_POST['room_number']) . '" added successfully.'];
        } elseif ($action === 'edit_classroom') {
            $id = (int) ($_POST['id'] ?? 0);
            $model->updateClassroom($id, $_POST);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Classroom updated successfully.'];
        } elseif ($action === 'delete_classroom') {
            $id = (int) ($_POST['id'] ?? 0);
            $model->deleteClassroom($id);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Classroom and its routines removed.'];
        } elseif ($action === 'add_routine') {
            $model->createRoutine($_POST);
            $_SESSION['flash'] = [
                'type' => 'success',
                'msg'  => 'Class "' . trim($_POST['course_code']) . '" (' . trim($_POST['department']) . ' - ' . trim($_POST['batch']) . ') scheduled successfully.',
            ];
            header('Location: classrooms_manage.php#routineSection');
            exit;
        } elseif ($action === 'delete_routine') {
            $id = (int) ($_POST['id'] ?? 0);
            $model->deleteRoutine($id);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Routine entry removed.'];
            header('Location: classrooms_manage.php#routineSection');
            exit;
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => $e->getMessage()];
        $anchor = str_contains($action, 'routine') ? '#routineSection' : '#classroomFormSection';
        header('Location: classrooms_manage.php' . $anchor);
        exit;
    }

    header('Location: classrooms_manage.php');
    exit;
}

// ── Edit Mode for Classroom ──
$editRoom = null;
if (isset($_GET['edit_room']) && is_numeric($_GET['edit_room'])) {
    $editRoom = $model->getClassroomById((int) $_GET['edit_room']);
}

// ── Routine Filters ──
$routineFilters = [
    'day_of_week'  => $_GET['day'] ?? '',
    'department'   => $_GET['dept'] ?? '',
    'batch'        => $_GET['batch'] ?? '',
    'classroom_id' => $_GET['room_id'] ?? '',
];

$allClassrooms = $model->getAllClassrooms(false);
$routines      = $model->getRoutines($routineFilters);
$departments   = $model->getDistinctDepartments();
$batches       = $model->getDistinctBatches();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageTitle = 'Manage Classrooms & Routines';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <?php if ($flash):
        $alertClass = match ($flash['type']) {
            'success' => 'alert-success',
            'error'   => 'alert-error',
            default   => 'alert-info',
        };
        $iconName = $flash['type'] === 'success' ? 'check-circle' : 'alert-circle';
    ?>
    <div class="alert <?= $alertClass ?> mb-6">
        <i data-lucide="<?= $iconName ?>" class="w-5 h-5 flex-shrink-0"></i>
        <span><?= htmlspecialchars($flash['msg'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <!-- Header & Admin Sub-navigation -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
                <a href="<?= BASE_URL ?>/dashboard.php" class="hover:text-teal-700">Dashboard</a>
                <span>&bull;</span>
                <span class="text-slate-700 font-medium">Classrooms &amp; Routines</span>
            </div>
            <h1 class="text-2xl font-bold text-slate-800">University Classrooms &amp; Departmental Routine</h1>
            <p class="text-sm text-slate-500 mt-0.5">
                Add classrooms and schedule departmental classes so students can check free rooms and live class details.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="<?= BASE_URL ?>/admin/spaces_manage.php" class="btn-secondary text-xs px-3 py-2">
                <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i> Manage Spaces
            </a>
            <a href="<?= BASE_URL ?>/admin/reservations.php" class="btn-secondary text-xs px-3 py-2">
                <i data-lucide="calendar-check" class="w-3.5 h-3.5"></i> Reservations
            </a>
            <a href="<?= BASE_URL ?>/classrooms.php" class="btn-primary text-xs px-3 py-2">
                <i data-lucide="eye" class="w-3.5 h-3.5"></i> Student View
            </a>
        </div>
    </div>

    <!-- ═══════════════════ SECTION 1: CLASSROOMS ═══════════════════ -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-10">

        <!-- Add / Edit Classroom Form -->
        <div id="classroomFormSection" class="bg-white border border-slate-200 rounded-xl shadow-sm p-6">
            <h2 class="text-lg font-bold text-slate-800 mb-1">
                <?= $editRoom ? 'Edit Classroom' : 'Add New Classroom' ?>
            </h2>
            <p class="text-xs text-slate-500 mb-4">Register lecture rooms, labs, or seminar galleries.</p>

            <form method="POST" action="classrooms_manage.php" class="space-y-3.5">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="<?= $editRoom ? 'edit_classroom' : 'add_classroom' ?>">
                <?php if ($editRoom): ?>
                    <input type="hidden" name="id" value="<?= (int) $editRoom['id'] ?>">
                <?php endif; ?>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Room Number / Name *</label>
                    <input type="text" name="room_number" required
                           placeholder="e.g. Room 301, SWE Lab 1"
                           value="<?= htmlspecialchars($editRoom['room_number'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Building</label>
                        <input type="text" name="building"
                               placeholder="Academic Building"
                               value="<?= htmlspecialchars($editRoom['building'] ?? 'Academic Building', ENT_QUOTES, 'UTF-8') ?>"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Floor</label>
                        <input type="text" name="floor"
                               placeholder="e.g. 3rd Floor"
                               value="<?= htmlspecialchars($editRoom['floor'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Type</label>
                        <select name="room_type" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                            <?php $curType = $editRoom['room_type'] ?? 'lecture'; ?>
                            <option value="lecture" <?= $curType === 'lecture' ? 'selected' : '' ?>>Lecture</option>
                            <option value="lab" <?= $curType === 'lab' ? 'selected' : '' ?>>Lab</option>
                            <option value="seminar" <?= $curType === 'seminar' ? 'selected' : '' ?>>Seminar</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Capacity</label>
                        <input type="number" name="capacity" min="1" max="500"
                               value="<?= (int) ($editRoom['capacity'] ?? 45) ?>"
                               class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                        <select name="status" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                            <?php $curStatus = $editRoom['status'] ?? 'active'; ?>
                            <option value="active" <?= $curStatus === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="maintenance" <?= $curStatus === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Facilities</label>
                    <input type="text" name="facilities"
                           placeholder="e.g. Projector, AC, Whiteboard, 40 PCs"
                           value="<?= htmlspecialchars($editRoom['facilities'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                </div>

                <div class="flex items-center gap-2 pt-2">
                    <button type="submit" class="btn-primary text-sm px-4 py-2 flex-1">
                        <i data-lucide="<?= $editRoom ? 'save' : 'plus' ?>" class="w-4 h-4"></i>
                        <?= $editRoom ? 'Save Changes' : 'Add Classroom' ?>
                    </button>
                    <?php if ($editRoom): ?>
                        <a href="classrooms_manage.php" class="btn-secondary text-sm px-3 py-2">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Classrooms List -->
        <div class="lg:col-span-2 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-lg font-bold text-slate-800">Registered Classrooms (<?= count($allClassrooms) ?>)</h2>
            </div>

            <?php if (empty($allClassrooms)): ?>
                <div class="p-10 text-center text-slate-500 text-sm">No classrooms added yet.</div>
            <?php else: ?>
                <div class="table-wrapper border-0 rounded-none">
                    <table>
                        <thead>
                            <tr>
                                <th>Room</th>
                                <th>Location</th>
                                <th>Type</th>
                                <th>Seats</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allClassrooms as $rm): ?>
                            <tr>
                                <td>
                                    <div class="font-semibold text-slate-800"><?= htmlspecialchars($rm['room_number'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php if (!empty($rm['facilities'])): ?>
                                        <div class="text-xs text-slate-500 truncate max-w-[200px]"><?= htmlspecialchars($rm['facilities'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-xs text-slate-600">
                                    <?= htmlspecialchars($rm['building'], ENT_QUOTES, 'UTF-8') ?>
                                    <?= !empty($rm['floor']) ? ' &bull; ' . htmlspecialchars($rm['floor'], ENT_QUOTES, 'UTF-8') : '' ?>
                                </td>
                                <td>
                                    <span class="chip capitalize"><?= htmlspecialchars($rm['room_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td class="text-sm text-slate-700"><?= (int) $rm['capacity'] ?></td>
                                <td>
                                    <?php if ($rm['status'] === 'active'): ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700">Active</span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-50 text-amber-700">Maintenance</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="classrooms_manage.php?edit_room=<?= (int) $rm['id'] ?>#classroomFormSection"
                                       class="inline-flex items-center gap-1 text-xs font-medium text-teal-700 hover:text-teal-900 mr-2">
                                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit
                                    </a>
                                    <form method="POST" action="classrooms_manage.php" class="inline"
                                          onsubmit="return confirm('Delete <?= htmlspecialchars($rm['room_number'], ENT_QUOTES, 'UTF-8') ?> and all its scheduled classes?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="delete_classroom">
                                        <input type="hidden" name="id" value="<?= (int) $rm['id'] ?>">
                                        <button type="submit" class="inline-flex items-center gap-1 text-xs font-medium text-red-600 hover:text-red-800">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
