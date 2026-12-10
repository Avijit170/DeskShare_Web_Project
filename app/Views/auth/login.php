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
// login.php — DeskShare sign-in page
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

// ── Flash message from signup ────────────────────────────────
$flashSuccess = '';
if (!empty($_SESSION['flash_success'])) {
    $flashSuccess = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// ── State ───────────────────────────────────────────────────
$errors   = [];
$oldEmail = '';

// Safe redirect target (must be a local path)
$redirect = '/dashboard.php';
if (!empty($_GET['redirect'])) {
    $candidate = urldecode($_GET['redirect']);
    // Only allow relative URLs starting with /
    if (str_starts_with($candidate, '/') && !str_starts_with($candidate, '//')) {
        $redirect = $candidate;
    }
}

// ── POST: process login ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Invalid form submission. Please try again.';
    } elseif (!empty($_POST['demo_role']) && in_array($_POST['demo_role'], ['student', 'admin'], true)) {
        $demoAccounts = [
            'student' => [
                'name'  => 'Ayesha Siddiqua',
                'email' => 'ayesha@student.metrouni.edu.bd',
                'pass'  => 'Student@1234',
                'role'  => 'student',
            ],
            'admin' => [
                'name'  => 'Dr. Rahman (Admin)',
                'email' => 'admin@metrouni.edu.bd',
                'pass'  => 'Admin@1234',
                'role'  => 'admin',
            ],
        ];
        $demo = $demoAccounts[$_POST['demo_role']];

        // Ensure demo user exists in database
        $userModel = new User();
        if (!$userModel->findByEmail($demo['email'])) {
            $pdo = Database::getInstance();
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                $demo['name'],
                $demo['email'],
                password_hash($demo['pass'], PASSWORD_DEFAULT),
                $demo['role'],
            ]);
        }

        if (Auth::login($demo['email'], $demo['pass'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: ' . BASE_URL . $redirect);
            exit;
        } else {
            $errors['general'] = 'Demo login failed. Please check database seed users.';
        }
    } else {
        $email    = trim($_POST['email']    ?? '');
        $password = $_POST['password']      ?? '';
        $remember = !empty($_POST['remember']);
        $oldEmail = $email;

        if ($email === '' || $password === '') {
            $errors['general'] = 'Please enter your email and password.';
        } else {
            if (Auth::login($email, $password)) {
                // Optional "Remember me" — 30-day cookie with user_email
                if ($remember) {
                    $cookieExpiry = time() + (30 * 24 * 60 * 60);
                    setcookie('ds_remember', base64_encode($email), $cookieExpiry, '/', '', false, true);
                }
                // Rotate CSRF
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: ' . BASE_URL . $redirect);
                exit;
            } else {
                $errors['general'] = 'Incorrect email or password. Please try again.';
            }
        }
    }
}

// Pre-fill email from Remember-me cookie
if ($oldEmail === '' && !empty($_COOKIE['ds_remember'])) {
    $oldEmail = base64_decode($_COOKIE['ds_remember']);
}

$pageTitle = 'Sign In';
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

        <h1 class="text-xl font-bold text-slate-800 text-center mb-1">Welcome back</h1>
        <p class="text-sm text-slate-500 text-center mb-5">Sign in to manage your reservations.</p>

        <!-- Flash: account created -->
        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success mb-4" role="status">
                <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
                <span><?php echo htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- General error -->
        <?php if (!empty($errors['general'])): ?>
            <div class="alert alert-error mb-4" role="alert">
                <i data-lucide="alert-circle" class="w-4 h-4 shrink-0"></i>
                <span><?php echo htmlspecialchars($errors['general'], ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <!-- Login form -->
        <form method="POST" action="" id="loginForm" novalidate>
            <input type="hidden" name="csrf_token"
                   value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($redirect !== '/dashboard.php'): ?>
                <input type="hidden" name="redirect"
                       value="<?php echo htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8'); ?>">
            <?php endif; ?>

            <!-- Email -->
            <div class="mb-4">
                <label class="form-label" for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    autocomplete="email"
                    class="form-input"
                    placeholder="you@metrouni.edu.bd"
                    value="<?php echo htmlspecialchars($oldEmail, ENT_QUOTES, 'UTF-8'); ?>"
                    required
                >
            </div>

            <!-- Password -->
            <div class="mb-4">
                <div class="flex items-center justify-between mb-1">
                    <label class="form-label mb-0" for="password">Password</label>
                    <span class="text-xs text-slate-400">
                        Forgot password?
                        <span class="text-teal-700 font-medium">Contact admin</span>
                    </span>
                </div>
                <div class="relative">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        class="form-input pr-10"
                        placeholder="Your password"
                        required
                    >
                    <button type="button"
                            onclick="togglePwd()"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 focus:outline-none"
                            aria-label="Toggle password visibility">
                        <i data-lucide="eye" class="w-4 h-4" id="eyeIcon"></i>
                    </button>
                </div>
            </div>

            <!-- Remember me -->
            <div class="mb-5 flex items-center gap-2">
                <input
                    type="checkbox"
                    id="remember"
                    name="remember"
                    class="w-4 h-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500 cursor-pointer"
                    <?php echo !empty($_COOKIE['ds_remember']) ? 'checked' : ''; ?>
                >
                <label for="remember" class="text-sm text-slate-600 cursor-pointer select-none">
                    Remember me for 30 days
                </label>
            </div>

            <!-- Submit -->
            <button type="submit" id="submitBtn" class="btn-primary w-full">
                <span id="btnLabel">Sign In</span>
                <span class="spinner hidden" id="btnSpinner"></span>
            </button>
        </form>

        <hr class="divider my-5">

        <!-- Quick Demo Accounts -->
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 mb-5">
            <div class="flex items-center gap-1.5 text-xs font-semibold text-slate-700 mb-2">
                <i data-lucide="key-round" class="w-3.5 h-3.5 text-teal-700"></i>
                Demo Accounts (1-Click Sign In)
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="demo_role" value="student">
                    <button type="submit"
                            class="w-full flex flex-col items-start p-2.5 rounded-lg bg-white border border-slate-200 hover:border-teal-600 hover:bg-teal-50/40 transition-colors text-left">
                        <span class="text-xs font-bold text-teal-700">Student Demo</span>
                        <span class="text-[11px] text-slate-500 truncate w-full">ayesha@student.metrouni.edu.bd</span>
                        <span class="text-[10px] text-slate-400">Pass: Student@1234</span>
                    </button>
                </form>
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="demo_role" value="admin">
                    <button type="submit"
                            class="w-full flex flex-col items-start p-2.5 rounded-lg bg-white border border-slate-200 hover:border-amber-600 hover:bg-amber-50/40 transition-colors text-left">
                        <span class="text-xs font-bold text-amber-700">Admin Demo</span>
                        <span class="text-[11px] text-slate-500 truncate w-full">admin@metrouni.edu.bd</span>
                        <span class="text-[10px] text-slate-400">Pass: Admin@1234</span>
                    </button>
                </form>
            </div>
        </div>

        <p class="text-sm text-center text-slate-600">
            Don't have an account?
            <a href="<?php echo BASE_URL; ?>/signup.php"
               class="font-semibold text-teal-700 hover:underline">Sign up free</a>
        </p>
    </div>
</div>

<script>
function togglePwd() {
    var input = document.getElementById('password');
    var icon  = document.getElementById('eyeIcon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.setAttribute('data-lucide', 'eye-off');
    } else {
        input.type = 'password';
        icon.setAttribute('data-lucide', 'eye');
    }
    lucide.createIcons();
}

document.getElementById('loginForm').addEventListener('submit', function(e) {
    var email = document.getElementById('email').value.trim();
    var pwd   = document.getElementById('password').value;
    if (!email || !pwd) {
        e.preventDefault();
        return;
    }
    document.getElementById('btnLabel').textContent = 'Signing in…';
    document.getElementById('btnSpinner').classList.remove('hidden');
    document.getElementById('submitBtn').disabled = true;
});
</script>

<?php include __DIR__ . '/../partials/footer.php'; ?>
