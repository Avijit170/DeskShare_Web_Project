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
// signup.php — DeskShare new account registration
// ─────────────────────────────────────────────────────────────




Auth::startSession();

// Already logged in → go to dashboard
if (Auth::isLoggedIn()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
}

// ── CSRF token ──────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ── State ───────────────────────────────────────────────────
$errors   = [];
$oldInput = ['name' => '', 'email' => ''];

// ── POST: process registration ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Invalid form submission. Please try again.';
    } else {
        $name     = trim($_POST['name']     ?? '');
        $email    = trim($_POST['email']    ?? '');
        $password = $_POST['password']      ?? '';
        $confirm  = $_POST['confirm']       ?? '';

        $oldInput = ['name' => $name, 'email' => $email];

        // ── Server-side validation ───────────────────────────
        if ($name === '') {
            $errors['name'] = 'Full name is required.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Name must be 100 characters or fewer.';
        }

        if ($email === '') {
            $errors['email'] = 'Email address is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        } elseif (!preg_match('/[A-Z]/', $password)) {
            $errors['password'] = 'Password must contain at least one uppercase letter.';
        } elseif (!preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must contain at least one digit.';
        }

        if (!isset($errors['password'])) {
            if ($confirm === '') {
                $errors['confirm'] = 'Please confirm your password.';
            } elseif ($password !== $confirm) {
                $errors['confirm'] = 'Passwords do not match.';
            }
        }

        // Check email uniqueness only if email is structurally valid
        if (!isset($errors['email'])) {
            $userModel = new User();
            if ($userModel->findByEmail($email)) {
                $errors['email'] = 'An account with this email already exists.';
            }
        }

        // ── Create account if no errors ───────────────────────
        if (empty($errors)) {
            if (!isset($userModel)) {
                $userModel = new User();
            }
            $newId = $userModel->create($name, $email, $password);
            if ($newId) {
                // Rotate CSRF token
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['flash_success'] = 'Account created! Please sign in.';
                header('Location: ' . BASE_URL . '/login.php');
                exit;
            } else {
                $errors['general'] = 'Could not create your account. Please try again later.';
            }
        }
    }
}

$pageTitle = 'Create Account';
?>
<?php include __DIR__ . '/../partials/header.php'; ?>

<div class="auth-wrapper">
    <div class="auth-card">

        <!-- Logo -->
        <div class="text-center mb-6">
            <a href="<?php echo BASE_URL; ?>/index.php"
               class="inline-flex items-center gap-2 group">
                <div class="w-10 h-10 rounded-xl bg-teal-700 flex items-center justify-center shadow">
                    <i data-lucide="layout-dashboard" class="w-6 h-6 text-white"></i>
                </div>
                <span class="text-2xl font-bold text-teal-700">DeskShare</span>
            </a>
            <p class="mt-1 text-sm text-slate-500">Metropolitan University, Sylhet</p>
        </div>

        <h1 class="text-xl font-bold text-slate-800 text-center mb-1">Create your account</h1>
        <p class="text-sm text-slate-500 text-center mb-5">Reserve campus spaces in seconds.</p>

        <!-- General error -->
        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-error mb-4" role="alert">
                <i data-lucide="alert-circle" class="w-4 h-4 shrink-0"></i>
                <span><?php echo htmlspecialchars($errors['general'], ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Signup form -->
        <form method="POST" action="" id="signupForm" novalidate>
            <input type="hidden" name="csrf_token"
                   value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

            <!-- Full Name -->
            <div class="mb-4">
                <label class="form-label" for="name">Full Name</label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    autocomplete="name"
                    class="form-input <?php echo isset($errors['name']) ? 'error' : ''; ?>"
                    placeholder="Avijit Dey"
                    value="<?php echo htmlspecialchars($oldInput['name'], ENT_QUOTES, 'UTF-8'); ?>"
                    required
                >
                <?php if (isset($errors['name'])): ?>
                    <span class="field-error" id="nameError">
                        <?php echo htmlspecialchars($errors['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php else: ?>
                    <span class="field-error hidden" id="nameError"></span>
                <?php endif; ?>
            </div>

            <!-- Email -->
            <div class="mb-4">
                <label class="form-label" for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    autocomplete="email"
                    class="form-input <?php echo isset($errors['email']) ? 'error' : ''; ?>"
                    placeholder="you@metrouni.edu.bd"
                    value="<?php echo htmlspecialchars($oldInput['email'], ENT_QUOTES, 'UTF-8'); ?>"
                    required
                >
                <?php if (isset($errors['email'])): ?>
                    <span class="field-error" id="emailError">
                        <?php echo htmlspecialchars($errors['email'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php else: ?>
                    <span class="field-error hidden" id="emailError"></span>
                <?php endif; ?>
            </div>

            <!-- Password -->
            <div class="mb-4">
                <label class="form-label" for="password">Password</label>
                <div class="relative">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        class="form-input pr-10 <?php echo isset($errors['password']) ? 'error' : ''; ?>"
                        placeholder="Min 8 chars, 1 uppercase, 1 digit"
                        required
                        minlength="8"
                    >
                    <button type="button"
                            onclick="togglePwd('password', 'eyePassword')"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 focus:outline-none"
                            aria-label="Toggle password visibility">
                        <i data-lucide="eye" class="w-4 h-4" id="eyePassword"></i>
                    </button>
                </div>
                <?php if (isset($errors['password'])): ?>
                    <span class="field-error" id="passwordError">
                        <?php echo htmlspecialchars($errors['password'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php else: ?>
                    <span class="field-error hidden" id="passwordError"></span>
                <?php endif; ?>

                <!-- Strength meter -->
                <div class="mt-2 flex gap-1" id="strengthBars" aria-hidden="true">
                    <div class="h-1 flex-1 rounded bg-slate-200" id="bar1"></div>
                    <div class="h-1 flex-1 rounded bg-slate-200" id="bar2"></div>
                    <div class="h-1 flex-1 rounded bg-slate-200" id="bar3"></div>
                    <div class="h-1 flex-1 rounded bg-slate-200" id="bar4"></div>
                </div>
            </div>

            <!-- Confirm Password -->
            <div class="mb-5">
                <label class="form-label" for="confirm">Confirm Password</label>
                <div class="relative">
                    <input
                        type="password"
                        id="confirm"
                        name="confirm"
                        autocomplete="new-password"
                        class="form-input pr-10 <?php echo isset($errors['confirm']) ? 'error' : ''; ?>"
                        placeholder="Repeat your password"
                        required
                    >
                    <button type="button"
                            onclick="togglePwd('confirm', 'eyeConfirm')"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 focus:outline-none"
                            aria-label="Toggle password visibility">
                        <i data-lucide="eye" class="w-4 h-4" id="eyeConfirm"></i>
                    </button>
                </div>
                <?php if (isset($errors['confirm'])): ?>
                    <span class="field-error" id="confirmError">
                        <?php echo htmlspecialchars($errors['confirm'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php else: ?>
                    <span class="field-error hidden" id="confirmError"></span>
                <?php endif; ?>
            </div>

            <!-- Submit -->
            <button type="submit" id="submitBtn" class="btn-primary w-full">
                <span id="btnLabel">Create Account</span>
                <span class="spinner hidden" id="btnSpinner"></span>
            </button>
        </form>

        <hr class="divider my-5">

        <p class="text-sm text-center text-slate-600">
            Already have an account?
            <a href="<?php echo BASE_URL; ?>/login.php"
               class="font-semibold text-teal-700 hover:underline">Log in</a>
        </p>
    </div>
</div>

<script>
/* ── Client-side validation helpers ─────────────────────────── */

function showError(id, msg) {
    var el = document.getElementById(id);
    if (!el) return;
    el.textContent = msg;
    el.classList.remove('hidden');
    var inputId = id.replace('Error', '');
    var input = document.getElementById(inputId);
    if (input) input.classList.add('error');
}

function clearError(id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.textContent = '';
    el.classList.add('hidden');
    var inputId = id.replace('Error', '');
    var input = document.getElementById(inputId);
    if (input) input.classList.remove('error');
}

function togglePwd(inputId, iconId) {
    var input = document.getElementById(inputId);
    var icon  = document.getElementById(iconId);
    if (input.type === 'password') {
        input.type = 'text';
        icon.setAttribute('data-lucide', 'eye-off');
    } else {
        input.type = 'password';
        icon.setAttribute('data-lucide', 'eye');
    }
    lucide.createIcons();
}

/* ── Password strength meter ─────────────────────────────── */
document.getElementById('password').addEventListener('input', function() {
    var val    = this.value;
    var score  = 0;
    var colors = ['bg-red-400', 'bg-amber-400', 'bg-yellow-400', 'bg-teal-500'];
    if (val.length >= 8)                   score++;
    if (/[A-Z]/.test(val))                 score++;
    if (/\d/.test(val))                    score++;
    if (/[^A-Za-z0-9]/.test(val))         score++;
    for (var i = 1; i <= 4; i++) {
        var bar = document.getElementById('bar' + i);
        bar.className = 'h-1 flex-1 rounded ' + (i <= score ? colors[score - 1] : 'bg-slate-200');
    }
});

/* ── Live field validation ───────────────────────────────── */
document.getElementById('name').addEventListener('blur', function() {
    if (this.value.trim() === '') {
        showError('nameError', 'Full name is required.');
    } else {
        clearError('nameError');
    }
});

document.getElementById('email').addEventListener('blur', function() {
    var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (this.value.trim() === '') {
        showError('emailError', 'Email address is required.');
    } else if (!re.test(this.value)) {
        showError('emailError', 'Please enter a valid email address.');
    } else {
        clearError('emailError');
    }
});

document.getElementById('password').addEventListener('blur', function() {
    var val = this.value;
    if (val === '') {
        showError('passwordError', 'Password is required.');
    } else if (val.length < 8) {
        showError('passwordError', 'Password must be at least 8 characters.');
    } else if (!/[A-Z]/.test(val)) {
        showError('passwordError', 'Must contain at least one uppercase letter.');
    } else if (!/\d/.test(val)) {
        showError('passwordError', 'Must contain at least one digit.');
    } else {
        clearError('passwordError');
    }
});

document.getElementById('confirm').addEventListener('blur', function() {
    var pwd = document.getElementById('password').value;
    if (this.value === '') {
        showError('confirmError', 'Please confirm your password.');
    } else if (this.value !== pwd) {
        showError('confirmError', 'Passwords do not match.');
    } else {
        clearError('confirmError');
    }
});

/* ── Form submit ─────────────────────────────────────────── */
document.getElementById('signupForm').addEventListener('submit', function(e) {
    var valid = true;

    var name  = document.getElementById('name').value.trim();
    var email = document.getElementById('email').value.trim();
    var pwd   = document.getElementById('password').value;
    var conf  = document.getElementById('confirm').value;
    var re    = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (!name)              { showError('nameError', 'Full name is required.');        valid = false; }
    if (!email)             { showError('emailError', 'Email is required.');           valid = false; }
    else if (!re.test(email)) { showError('emailError', 'Valid email required.');      valid = false; }
    if (!pwd)               { showError('passwordError', 'Password is required.');     valid = false; }
    else if (pwd.length < 8) { showError('passwordError', 'At least 8 characters.');  valid = false; }
    else if (!/[A-Z]/.test(pwd)) { showError('passwordError', 'Need 1 uppercase.');   valid = false; }
    else if (!/\d/.test(pwd))    { showError('passwordError', 'Need 1 digit.');       valid = false; }
    if (!conf)              { showError('confirmError', 'Please confirm password.');   valid = false; }
    else if (conf !== pwd)  { showError('confirmError', 'Passwords do not match.');    valid = false; }

    if (!valid) {
        e.preventDefault();
        return;
    }

    // Show spinner
    document.getElementById('btnLabel').textContent = 'Creating account…';
    document.getElementById('btnSpinner').classList.remove('hidden');
    document.getElementById('submitBtn').disabled = true;
});
</script>

<?php include __DIR__ . '/../partials/footer.php'; ?>
