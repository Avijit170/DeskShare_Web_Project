<?php
// ─────────────────────────────────────────────────────────────
// admin/spaces_manage.php — Admin Space CRUD
// ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Space.php';

Auth::startSession();
Auth::requireAdmin();

$spaceModel = new Space();
$db         = Database::getInstance();

// ── Handle POST Actions ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid CSRF token. Action aborted.'];
        header('Location: spaces_manage.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    // 1. ADD SPACE
    if ($action === 'add') {
        $name        = trim($_POST['name']        ?? '');
        $type        = trim($_POST['type']        ?? 'desk');
        $capacity    = max(1, (int) ($_POST['capacity'] ?? 1));
        $equipment   = trim($_POST['equipment']   ?? '');
        $description = trim($_POST['description'] ?? '');
        $status      = in_array($_POST['status'] ?? '', ['active', 'maintenance'], true) ? $_POST['status'] : 'active';
        $image       = null;

        // Process file upload if provided
        if (isset($_FILES['image']) && is_array($_FILES['image']) && ($_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE)) {
            try {
                require_once __DIR__ . '/../classes/Uploader.php';
                $image = Uploader::uploadSpaceImage($_FILES['image']);
            } catch (Exception $e) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Image upload failed: ' . $e->getMessage()];
                header('Location: spaces_manage.php#spaceFormSection');
                exit;
            }
        }

        if ($name === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Space name is required.'];
        } else {
            $createdId = $spaceModel->create([
                'name'        => $name,
                'type'        => $type,
                'capacity'    => $capacity,
                'equipment'   => $equipment !== '' ? $equipment : null,
                'description' => $description !== '' ? $description : null,
                'image'       => $image,
                'status'      => $status,
            ]);

            if ($createdId) {
                $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Space "' . $name . '" created successfully.'];
            } else {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to create space.'];
            }
        }
        header('Location: spaces_manage.php');
        exit;
    }

    // 2. EDIT SPACE
    if ($action === 'edit') {
        $id          = (int) ($_POST['id'] ?? 0);
        $name        = trim($_POST['name']        ?? '');
        $type        = trim($_POST['type']        ?? 'desk');
        $capacity    = max(1, (int) ($_POST['capacity'] ?? 1));
        $equipment   = trim($_POST['equipment']   ?? '');
        $description = trim($_POST['description'] ?? '');
        $status      = in_array($_POST['status'] ?? '', ['active', 'maintenance'], true) ? $_POST['status'] : 'active';

        if ($id < 1 || $name === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Valid ID and space name are required.'];
            header('Location: spaces_manage.php');
            exit;
        }

        $existing = $spaceModel->getById($id);
        $existingImage = $existing['image'] ?? null;
        $newImage = null;

        if (isset($_FILES['image']) && is_array($_FILES['image']) && ($_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE)) {
            try {
                require_once __DIR__ . '/../classes/Uploader.php';
                $newImage = Uploader::uploadSpaceImage($_FILES['image'], $existingImage);
            } catch (Exception $e) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Image upload failed: ' . $e->getMessage()];
                header('Location: spaces_manage.php?edit=' . $id . '#spaceFormSection');
                exit;
            }
        }

        $updateData = [
            'name'        => $name,
            'type'        => $type,
            'capacity'    => $capacity,
            'equipment'   => $equipment !== '' ? $equipment : null,
            'description' => $description !== '' ? $description : null,
            'status'      => $status,
        ];
        if ($newImage !== null) {
            $updateData['image'] = $newImage;
        }

        $ok = $spaceModel->update($id, $updateData);
        if ($ok) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Space updated successfully.'];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Failed to update space or no changes made.'];
        }
        header('Location: spaces_manage.php');
        exit;
    }

    // 3. DELETE SPACE
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $existing = $spaceModel->getById($id);
            if ($existing && !empty($existing['image'])) {
                require_once __DIR__ . '/../classes/Uploader.php';
                Uploader::deleteFile(Uploader::DIR_SPACES, $existing['image']);
            }
            $spaceModel->delete($id);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Space deleted successfully.'];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid space ID.'];
        }
        header('Location: spaces_manage.php');
        exit;
    }
}

// ── Fetch all spaces (including maintenance) ──
$stmt = $db->query('SELECT * FROM spaces ORDER BY id DESC');
$allSpaces = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Check if editing a space
$editSpace = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $editSpace = $spaceModel->getById($editId);
    }
}

$pageTitle = 'Manage Spaces';
include __DIR__ . '/../includes/header.php';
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
                <span class="text-slate-700 font-medium">Manage Spaces</span>
            </div>
            <h1 class="text-2xl font-bold text-slate-800">Study Spaces Directory</h1>
            <p class="text-sm text-slate-500 mt-0.5">Add, edit, or configure campus study spaces and equipment.</p>
        </div>
        <div>
            <a href="#spaceFormSection" class="btn-primary text-sm px-4 py-2">
                <i data-lucide="plus" class="w-4 h-4"></i>
                Add New Space
            </a>
        </div>
    </div>

    <!-- Space Table -->
    <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden mb-12">
        <div class="p-5 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-800">All Registered Spaces (<?= count($allSpaces) ?>)</h2>
        </div>

        <?php if (empty($allSpaces)): ?>
        <div class="p-12 text-center text-slate-500">
            No study spaces found. Add your first space using the form below.
        </div>
        <?php else: ?>
        <div class="table-wrapper border-0 rounded-none">
            <table>
                <thead>
                    <tr>
                        <th>Space</th>
                        <th>Type</th>
                        <th>Capacity</th>
                        <th>Equipment</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($allSpaces as $sp):
                        $spThumb = null;
                        if (!empty($sp['image'])) {
                            $spFile = basename($sp['image']);
                            if (file_exists(__DIR__ . '/../uploads/spaces/' . $spFile)) {
                                $spThumb = BASE_URL . '/uploads/spaces/' . $spFile;
                            }
                        }
                    ?>
                    <tr>
                        <td>
                            <div class="flex items-center gap-3">
                                <?php if ($spThumb): ?>
                                    <img src="<?= htmlspecialchars($spThumb, ENT_QUOTES, 'UTF-8') ?>"
                                         alt="<?= htmlspecialchars($sp['name'], ENT_QUOTES, 'UTF-8') ?>"
                                         class="w-11 h-11 rounded-lg object-cover border border-slate-200 shadow-sm flex-shrink-0">
                                <?php else: ?>
                                    <div class="w-11 h-11 rounded-lg bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0 border border-teal-100">
                                        <i data-lucide="image" class="w-5 h-5 opacity-60"></i>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <div class="font-semibold text-slate-800 leading-snug">
                                        <?= htmlspecialchars($sp['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <div class="text-xs text-slate-400">ID #<?= (int) $sp['id'] ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="chip">
                                <?= htmlspecialchars(ucfirst($sp['type']), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                        <td>
                            <span class="text-sm text-slate-600 font-medium"><?= (int) $sp['capacity'] ?> seats</span>
                        </td>
                        <td class="max-w-xs truncate text-xs text-slate-500">
                            <?= htmlspecialchars($sp['equipment'] ?? '—', ENT_QUOTES, 'UTF-8') ?>
                        </td>
                        <td>
                            <?php if ($sp['status'] === 'active'): ?>
                                <span class="badge badge-approved"><i data-lucide="check" class="w-3 h-3"></i> Active</span>
                            <?php else: ?>
                                <span class="badge badge-pending"><i data-lucide="wrench" class="w-3 h-3"></i> Maintenance</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                <a href="spaces_manage.php?edit=<?= (int) $sp['id'] ?>#spaceFormSection"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 rounded-md transition-colors">
                                    <i data-lucide="edit-3" class="w-3.5 h-3.5"></i> Edit
                                </a>
                                <form method="POST" action="spaces_manage.php" class="inline" onsubmit="return confirm('Are you sure you want to delete this space? All associated reservations will be deleted.');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $sp['id'] ?>">
                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-red-600 bg-red-50 hover:bg-red-100 rounded-md transition-colors">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Delete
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

    <!-- ── Add / Edit Form Section ── -->
    <div id="spaceFormSection" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h2 class="text-lg font-bold text-slate-800">
                    <?= $editSpace ? 'Edit Space: ' . htmlspecialchars($editSpace['name'], ENT_QUOTES, 'UTF-8') : 'Add New Study Space' ?>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    <?= $editSpace ? 'Update specifications and status for this space.' : 'Create a new study area, meeting cube, or reservable equipment.' ?>
                </p>
            </div>
            <?php if ($editSpace): ?>
            <a href="spaces_manage.php" class="btn-secondary btn-sm">
                Cancel Edit
            </a>
            <?php endif; ?>
        </div>

        <form method="POST" action="spaces_manage.php" enctype="multipart/form-data" class="p-6 space-y-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="<?= $editSpace ? 'edit' : 'add' ?>">
            <?php if ($editSpace): ?>
                <input type="hidden" name="id" value="<?= (int) $editSpace['id'] ?>">
            <?php endif; ?>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <!-- Name -->
                <div>
                    <label for="name" class="form-label">Space Name</label>
                    <input type="text" id="name" name="name" required
                           value="<?= htmlspecialchars($editSpace['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                           placeholder="e.g. Quiet Desk A1, Project Room 204"
                           class="form-input">
                </div>

                <!-- Type -->
                <div>
                    <label for="type" class="form-label">Type</label>
                    <select id="type" name="type" required class="form-input">
                        <?php
                        $curType = $editSpace['type'] ?? 'desk';
                        $types = [
                            'desk'      => 'Desk (Individual study desk)',
                            'cube'      => 'Discussion Cube (Enclosed small group)',
                            'room'      => 'Project Room (Large team/workshop)',
                            'equipment' => 'Equipment (Electronics/presentation kit)',
                        ];
                        foreach ($types as $val => $lbl):
                        ?>
                            <option value="<?= $val ?>" <?= $curType === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Capacity -->
                <div>
                    <label for="capacity" class="form-label">Capacity (seats)</label>
                    <input type="number" id="capacity" name="capacity" min="1" max="100" required
                           value="<?= (int) ($editSpace['capacity'] ?? 1) ?>"
                           class="form-input">
                </div>

                <!-- Status -->
                <div>
                    <label for="status" class="form-label">Operational Status</label>
                    <select id="status" name="status" required class="form-input">
                        <option value="active" <?= ($editSpace['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active (Available for booking)</option>
                        <option value="maintenance" <?= ($editSpace['status'] ?? '') === 'maintenance' ? 'selected' : '' ?>>Under Maintenance (Hidden from bookings)</option>
                    </select>
                </div>
            </div>

            <!-- Equipment -->
            <div>
                <label for="equipment" class="form-label">Available Equipment & Amenities</label>
                <textarea id="equipment" name="equipment" rows="2"
                          placeholder="Comma-separated items, e.g. Power outlet, Reading lamp, Whiteboard"
                          class="form-input"><?= htmlspecialchars($editSpace['equipment'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                <span class="field-hint">Comma-separated list of items students can use in this space.</span>
            </div>

            <!-- Description -->
            <div>
                <label for="description" class="form-label">Detailed Description</label>
                <textarea id="description" name="description" rows="3"
                          placeholder="Provide location details (floor, zone) and noise expectations..."
                          class="form-input"><?= htmlspecialchars($editSpace['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>

            <!-- Image Upload -->
            <div>
                <label for="image" class="form-label">Space Image (Optional)</label>
                <?php
                if ($editSpace && !empty($editSpace['image'])):
                    $previewFile = basename($editSpace['image']);
                    $previewDisk = __DIR__ . '/../uploads/spaces/' . $previewFile;
                    if (file_exists($previewDisk)):
                ?>
                <div class="flex items-center gap-4 mb-3 p-3 bg-slate-50 border border-slate-200 rounded-xl">
                    <img src="<?= htmlspecialchars(BASE_URL . '/uploads/spaces/' . $previewFile, ENT_QUOTES, 'UTF-8') ?>"
                         alt="Current image thumbnail"
                         class="w-16 h-16 rounded-lg object-cover border border-slate-200 shadow-sm flex-shrink-0">
                    <div class="text-xs">
                        <p class="font-semibold text-slate-700">Current Image File</p>
                        <p class="font-mono text-slate-500 truncate max-w-xs mt-0.5"><?= htmlspecialchars($previewFile, ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="text-slate-400 mt-1">Select a new image below to replace this file.</p>
                    </div>
                </div>
                <?php
                    endif;
                endif;
                ?>
                <input type="file" id="image" name="image" accept="image/png, image/jpeg"
                       class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700 hover:file:bg-teal-100 cursor-pointer">
                <span class="field-hint">PNG or JPG, max 2 MB. Leave empty to keep existing image or use default icon.</span>
            </div>

            <!-- Actions -->
            <div class="pt-4 flex items-center gap-3">
                <button type="submit" class="btn-primary text-sm px-6 py-2.5">
                    <i data-lucide="save" class="w-4 h-4"></i>
                    <?= $editSpace ? 'Save Changes' : 'Create Space' ?>
                </button>
                <?php if ($editSpace): ?>
                <a href="spaces_manage.php" class="btn-secondary text-sm px-4 py-2.5">
                    Cancel
                </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
