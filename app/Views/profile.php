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
// profile.php — Full User Profile (Account Settings & Password)
// ─────────────────────────────────────────────────────────────




Auth::startSession();
Auth::requireLogin();

$userModel = new User();
$userId    = Auth::userId();
$user      = $userModel->findById($userId);

if (!$user) {
    Auth::logout();
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

$profileError   = '';
$profileSuccess = '';
$pwdError       = '';
$pwdSuccess     = '';

// Handle POST submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        $profileError = 'Invalid or expired CSRF token. Please refresh and try again.';
    } else {
        $formAction = $_POST['form_action'] ?? '';

        // ── 1. Update Profile Form ──
        if ($formAction === 'update_profile') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') {
                $profileError = 'Full name cannot be blank.';
            } else {
                $newAvatarFilename = null;
                $hasAvatarUpload = isset($_FILES['avatar']) && is_array($_FILES['avatar']) && ($_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE);

                if ($hasAvatarUpload) {
                    try {

                        $newAvatarFilename = Uploader::uploadAvatar($_FILES['avatar'], $user['avatar'] ?? null);
                    } catch (Exception $e) {
                        $profileError = $e->getMessage();
                    }
                }

                if ($profileError === '') {
                    $ok = $userModel->updateProfile($userId, $name, $newAvatarFilename);
                    if ($ok) {
                        $_SESSION['user_name'] = $name;
                        $user['name']          = $name;
                        if ($newAvatarFilename !== null) {
                            $user['avatar']    = $newAvatarFilename;
                        }
                        $profileSuccess        = 'Profile updated successfully!';
                    } else {
                        $profileError = 'Failed to update profile. Please try again.';
                    }
                }
            }
        }

        // ── 2. Change Password Form ──
        if ($formAction === 'change_password') {
            $currentPwd = $_POST['current_password'] ?? '';
            $newPwd     = $_POST['new_password']     ?? '';
            $confirmPwd = $_POST['confirm_password'] ?? '';

            if (empty($currentPwd) || empty($newPwd) || empty($confirmPwd)) {
                $pwdError = 'All password fields are required.';
            } elseif (strlen($newPwd) < 6) {
                $pwdError = 'New password must be at least 6 characters.';
            } elseif ($newPwd !== $confirmPwd) {
                $pwdError = 'New password and confirmation do not match.';
            } else {
                $changed = $userModel->changePassword($userId, $currentPwd, $newPwd);
                if ($changed) {
                    $pwdSuccess = 'Password updated successfully!';
                } else {
                    $pwdError = 'Current password is incorrect.';
                }
            }
        }
    }
}

// Compute Initials
$words    = array_filter(explode(' ', trim($user['name'] ?? 'U')));
$initials = '';
foreach (array_slice($words, 0, 2) as $w) {
    $initials .= strtoupper($w[0] ?? '');
}
if ($initials === '') $initials = 'U';

$pageTitle = 'My Profile';
include __DIR__ . '/partials/header.php';
?>

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

    <!-- Header banner -->
    <div class="bg-white border border-slate-200 rounded-2xl p-6 sm:p-8 shadow-sm mb-8 flex flex-col sm:flex-row items-center gap-6">
        <!-- Avatar circle -->
        <?php
        $avatarImg = null;
        if (!empty($user['avatar'])) {
            $avatarFile = basename($user['avatar']);
            $avatarPath = __DIR__ . '/../../uploads/avatars/' . $avatarFile;
            if (file_exists($avatarPath)) {
                $avatarImg = BASE_URL . '/uploads/avatars/' . $avatarFile;
            }
        }
        ?>
        <?php if ($avatarImg): ?>
            <img src="<?= htmlspecialchars($avatarImg, ENT_QUOTES, 'UTF-8') ?>"
                 alt="<?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>"
                 class="w-20 h-20 rounded-full object-cover border-2 border-teal-600 shadow-sm flex-shrink-0">
        <?php else: ?>
            <div class="w-20 h-20 rounded-full bg-teal-700 text-white flex items-center justify-center font-bold text-2xl tracking-wider shadow-inner flex-shrink-0">
                <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="text-center sm:text-left flex-1">
            <h1 class="text-2xl font-bold text-slate-800">
                <?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>
            </h1>
            <p class="text-sm text-slate-500 mt-0.5">
                <?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>
            </p>
            <div class="mt-3 flex items-center justify-center sm:justify-start gap-2">
                <span class="chip chip-teal text-xs font-semibold uppercase tracking-wider">
                    <i data-lucide="<?= $user['role'] === 'admin' ? 'shield' : 'graduation-cap' ?>" class="w-3.5 h-3.5 inline"></i>
                    <?= htmlspecialchars(ucfirst($user['role']), ENT_QUOTES, 'UTF-8') ?>
                </span>
                <span class="text-xs text-slate-400">&bull; Metropolitan University, Sylhet</span>
            </div>
        </div>
    </div>

    <!-- Stacked Cards -->
    <div class="space-y-8">

        <!-- Card 1: Edit Profile -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-6 py-5 border-b border-slate-100 flex items-center gap-2">
                <i data-lucide="user" class="w-5 h-5 text-teal-700"></i>
                <h2 class="text-lg font-bold text-slate-800">Personal Information</h2>
            </div>

            <div class="p-6">
                <?php if ($profileError !== ''): ?>
                <div class="alert alert-error mb-5">
                    <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span><?= htmlspecialchars($profileError, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <?php endif; ?>

                <?php if ($profileSuccess !== ''): ?>
                <div class="alert alert-success mb-5">
                    <i data-lucide="check-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span><?= htmlspecialchars($profileSuccess, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" enctype="multipart/form-data" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="form_action" value="update_profile">

                    <!-- Full Name -->
                    <div>
                        <label for="name" class="form-label">Full Name</label>
                        <input type="text" id="name" name="name"
                               required
                               value="<?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?>"
                               class="form-input">
                    </div>

                    <!-- Email (Read-only) -->
                    <div>
                        <label for="email" class="form-label">Email Address</label>
                        <input type="email" id="email"
                               disabled
                               value="<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>"
                               class="form-input">
                        <span class="field-hint">Institutional email address cannot be changed.</span>
                    </div>

                    <!-- Avatar upload (preview / optional for Phase 5) -->
                    <div>
                        <label for="avatar" class="form-label">Avatar Photo</label>
                        <input type="file" id="avatar" name="avatar" accept="image/png, image/jpeg"
                               class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700 hover:file:bg-teal-100 cursor-pointer">
                        <span class="field-hint">JPG or PNG, max 2MB.</span>
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="btn-primary text-sm px-6 py-2.5">
                            <i data-lucide="save" class="w-4 h-4"></i>
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Card 2: Change Password -->
        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
            <div class="px-6 py-5 border-b border-slate-100 flex items-center gap-2">
                <i data-lucide="lock" class="w-5 h-5 text-teal-700"></i>
                <h2 class="text-lg font-bold text-slate-800">Security & Password</h2>
            </div>

            <div class="p-6">
                <?php if ($pwdError !== ''): ?>
                <div class="alert alert-error mb-5">
                    <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span><?= htmlspecialchars($pwdError, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <?php endif; ?>

                <?php if ($pwdSuccess !== ''): ?>
                <div class="alert alert-success mb-5">
                    <i data-lucide="check-circle" class="w-4 h-4 flex-shrink-0"></i>
                    <span><?= htmlspecialchars($pwdSuccess, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="form_action" value="change_password">

                    <div>
                        <label for="current_password" class="form-label">Current Password</label>
                        <input type="password" id="current_password" name="current_password"
                               required
                               class="form-input" placeholder="••••••••">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="new_password" class="form-label">New Password</label>
                            <input type="password" id="new_password" name="new_password"
                                   required minlength="6"
                                   class="form-input" placeholder="Min. 6 characters">
                        </div>
                        <div>
                            <label for="confirm_password" class="form-label">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password"
                                   required minlength="6"
                                   class="form-input" placeholder="Re-enter new password">
                        </div>
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="btn-primary text-sm px-6 py-2.5">
                            <i data-lucide="key" class="w-4 h-4"></i>
                            Update Password
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>

</div>

<?php include __DIR__ . '/partials/footer.php'; ?>
