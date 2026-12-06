<?php
// ─────────────────────────────────────────────────────────────
// admin/classrooms_manage.php — Admin Classrooms & Departmental Routine CRUD
// ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/ClassroomRoutine.php';
require_once __DIR__ . '/../classes/RoutinePdfParser.php';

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
        } elseif ($action === 'import_pdf') {
            if (!isset($_FILES['routine_pdf']) || $_FILES['routine_pdf']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Please select a valid PDF file to upload.');
            }
            $file = $_FILES['routine_pdf'];
            if ($file['size'] > 10 * 1024 * 1024) {
                throw new RuntimeException('PDF size exceeds the 10 MB limit.');
            }
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                throw new RuntimeException('Only .pdf files are allowed for routine import.');
            }
            $head = file_get_contents($file['tmp_name'], false, null, 0, 5);
            if ($head !== '%PDF-') {
                throw new RuntimeException('Invalid PDF file header.');
            }

            $uploadDir = __DIR__ . '/../uploads/routines';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $storedName = bin2hex(random_bytes(16)) . '.pdf';
            $destPath   = $uploadDir . '/' . $storedName;
            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                throw new RuntimeException('Failed to store uploaded PDF file.');
            }

            $deptHint  = trim((string) ($_POST['department_hint'] ?? ''));
            $batchHint = trim((string) ($_POST['batch_hint'] ?? ''));

            $parser    = new RoutinePdfParser();
            $rawText   = $parser->extractTextFromPdf($destPath);
            $parsed    = $parser->parseRoutineText($rawText, $deptHint, $batchHint);

            if (empty($parsed['entries'])) {
                throw new RuntimeException('No structured class routine entries could be extracted from this PDF. Ensure the PDF contains selectable text (not a scanned image).');
            }

            $summary = $model->mergeImportedRoutines($parsed['entries'], [
                'original_filename' => basename((string) $file['name']),
                'stored_filename'   => $storedName,
                'department_hint'   => $deptHint,
                'batch_hint'        => $batchHint,
                'ai_mode'           => $parsed['mode'],
                'uploaded_by'       => Auth::userId(),
            ]);

            $_SESSION['flash'] = [
                'type' => 'success',
                'msg'  => "AI PDF Merge complete ({$parsed['mode']}): {$summary['classrooms_created']} classroom(s) created, {$summary['routines_merged']} routine(s) merged/saved, {$summary['routines_skipped']} skipped.",
            ];
            header('Location: classrooms_manage.php#pdfImportSection');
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
$recentImports = $model->getRecentImports(8);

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

    <!-- ═══════════════════ AI PDF ROUTINE IMPORTER ═══════════════════ -->
    <div id="pdfImportSection" class="bg-gradient-to-r from-teal-50 via-white to-slate-50 border border-teal-200 rounded-xl shadow-sm p-6 mb-8">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
            <div>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-teal-700 text-white text-[11px] font-semibold mb-1.5">
                    <i data-lucide="sparkles" class="w-3 h-3"></i> AI Routine Merger
                </div>
                <h2 class="text-lg font-bold text-slate-800">Upload Routine PDF &mdash; Auto-Setup Classrooms &amp; Merge Routines</h2>
                <p class="text-xs text-slate-600 mt-0.5">
                    Upload a departmental routine PDF. The AI will extract classes, automatically create any missing classrooms, merge routines without duplicates, and save everything in the database.
                </p>
            </div>
        </div>

        <form method="POST" action="classrooms_manage.php" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="import_pdf">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Routine PDF File *</label>
                <input type="file" name="routine_pdf" accept=".pdf,application/pdf" required
                       class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Default Department (Optional)</label>
                <input type="text" name="department_hint" placeholder="e.g. SWE, CSE, BBA"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Default Batch (Optional)</label>
                <input type="text" name="batch_hint" placeholder="e.g. Batch 33"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <button type="submit" class="btn-primary text-sm px-4 py-2 w-full">
                    <i data-lucide="file-up" class="w-4 h-4"></i>
                    Import &amp; Merge PDF
                </button>
            </div>
        </form>

        <?php if (!empty($recentImports)): ?>
            <div class="mt-5 pt-4 border-t border-teal-100">
                <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-2">Recent PDF Imports (Saved in DB)</h3>
                <div class="table-wrapper bg-white">
                    <table>
                        <thead>
                            <tr>
                                <th>PDF File</th>
                                <th>Hints</th>
                                <th>AI Mode</th>
                                <th>Rooms Created</th>
                                <th>Routines Merged</th>
                                <th>Uploaded</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentImports as $imp): ?>
                            <tr>
                                <td class="font-medium text-slate-800 text-xs"><?= htmlspecialchars($imp['original_filename'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-xs text-slate-500">
                                    <?= htmlspecialchars(($imp['department_hint'] ?: 'Auto') . ' / ' . ($imp['batch_hint'] ?: 'Auto'), ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td><span class="chip chip-teal"><?= htmlspecialchars($imp['ai_mode'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td class="text-xs font-semibold text-emerald-700">+<?= (int) $imp['classrooms_created'] ?></td>
                                <td class="text-xs font-semibold text-teal-700"><?= (int) $imp['routines_merged'] ?></td>
                                <td class="text-xs text-slate-500"><?= htmlspecialchars($imp['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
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

    <!-- ═══════════════════ SECTION 2: DEPARTMENTAL ROUTINE ═══════════════════ -->
    <div id="routineSection" class="bg-white border border-slate-200 rounded-xl shadow-sm p-6 mb-8">
        <div class="mb-5">
            <h2 class="text-lg font-bold text-slate-800">Assign Class via Departmental Routine</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Set which department, batch, course, and instructor occupies a classroom at a given day &amp; time. Time conflicts in the same room are blocked automatically.
            </p>
        </div>

        <form method="POST" action="classrooms_manage.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pb-6 border-b border-slate-200">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="add_routine">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Classroom *</label>
                <select name="classroom_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    <option value="">Select room...</option>
                    <?php foreach ($allClassrooms as $rm): ?>
                        <option value="<?= (int) $rm['id'] ?>">
                            <?= htmlspecialchars($rm['room_number'] . ' (' . $rm['building'] . ')', ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Day of Week *</label>
                <select name="day_of_week" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                    <?php foreach (ClassroomRoutine::DAYS as $day): ?>
                        <option value="<?= $day ?>"><?= $day ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Start Time *</label>
                <input type="time" name="start_time" required value="09:00"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">End Time *</label>
                <input type="time" name="end_time" required value="10:30"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Department *</label>
                <input type="text" name="department" required list="deptSuggestions" placeholder="e.g. SWE, CSE, BBA"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
                <datalist id="deptSuggestions">
                    <option value="SWE">
                    <option value="CSE">
                    <option value="BBA">
                    <option value="EEE">
                    <option value="English">
                    <option value="LLB">
                </datalist>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Batch / Section *</label>
                <input type="text" name="batch" required placeholder="e.g. Batch 33 (Sec A)"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Course Code *</label>
                <input type="text" name="course_code" required placeholder="e.g. SWE 311"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Course Title *</label>
                <input type="text" name="course_title" required placeholder="e.g. Software Architecture"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div class="sm:col-span-2 lg:col-span-3">
                <label class="block text-xs font-semibold text-slate-700 mb-1">Faculty / Instructor Name *</label>
                <input type="text" name="instructor_name" required placeholder="e.g. Dr. Rahman"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600">
            </div>

            <div class="flex items-end">
                <button type="submit" class="btn-primary text-sm px-4 py-2 w-full">
                    <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                    Add to Routine
                </button>
            </div>
        </form>

        <!-- Filter Routine Table -->
        <form method="GET" action="classrooms_manage.php#routineSection" class="flex flex-wrap items-end gap-3 my-5">
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Day</label>
                <select name="day" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                    <option value="">All Days</option>
                    <?php foreach (ClassroomRoutine::DAYS as $d): ?>
                        <option value="<?= $d ?>" <?= $routineFilters['day_of_week'] === $d ? 'selected' : '' ?>><?= $d ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Department</label>
                <select name="dept" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>" <?= $routineFilters['department'] === $d ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Batch</label>
                <select name="batch" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                    <option value="">All Batches</option>
                    <?php foreach ($batches as $b): ?>
                        <option value="<?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?>" <?= $routineFilters['batch'] === $b ? 'selected' : '' ?>>
                            <?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-500 uppercase mb-1">Room</label>
                <select name="room_id" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                    <option value="">All Rooms</option>
                    <?php foreach ($allClassrooms as $rm): ?>
                        <option value="<?= (int) $rm['id'] ?>" <?= (string) $routineFilters['classroom_id'] === (string) $rm['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($rm['room_number'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-secondary text-sm px-3.5 py-1.5">Filter</button>
            <a href="classrooms_manage.php#routineSection" class="text-xs text-slate-500 hover:text-teal-700 py-2">Reset</a>
        </form>

        <!-- Routine Table -->
        <?php if (empty($routines)): ?>
            <div class="p-8 text-center text-slate-500 text-sm bg-slate-50 rounded-xl">
                No scheduled classes match the selected filters.
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Day &amp; Time</th>
                            <th>Room</th>
                            <th>Department &amp; Batch</th>
                            <th>Course</th>
                            <th>Instructor</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($routines as $rt): ?>
                        <tr>
                            <td class="whitespace-nowrap">
                                <div class="font-semibold text-slate-800 text-sm"><?= htmlspecialchars($rt['day_of_week'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-xs text-slate-500">
                                    <?= date('g:i A', strtotime($rt['start_time'])) ?> &ndash; <?= date('g:i A', strtotime($rt['end_time'])) ?>
                                </div>
                            </td>
                            <td class="font-medium text-teal-700 whitespace-nowrap">
                                <?= htmlspecialchars($rt['room_number'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td>
                                <span class="chip chip-teal"><?= htmlspecialchars($rt['department'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="chip ml-1"><?= htmlspecialchars($rt['batch'], ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td>
                                <div class="font-semibold text-slate-800 text-sm"><?= htmlspecialchars($rt['course_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-xs text-slate-500"><?= htmlspecialchars($rt['course_title'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td class="text-sm text-slate-700">
                                <?= htmlspecialchars($rt['instructor_name'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="text-right">
                                <form method="POST" action="classrooms_manage.php" class="inline"
                                      onsubmit="return confirm('Remove this class from the routine?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="delete_routine">
                                    <input type="hidden" name="id" value="<?= (int) $rt['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 text-xs font-medium text-red-600 hover:text-red-800">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Remove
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
