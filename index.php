<?php
// ─────────────────────────────────────────────────────────────
// index.php — DeskShare home page (stub; full UI in Phase 5)
// ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/Auth.php';

Auth::startSession();

$isLoggedIn = Auth::isLoggedIn();
$userName   = $isLoggedIn ? htmlspecialchars($_SESSION['user_name'] ?? 'there', ENT_QUOTES, 'UTF-8') : '';

$pageTitle = 'Reserve Your Study Space';
?>
<?php include __DIR__ . '/includes/header.php'; ?>

<?php if (!empty($_GET['error']) && $_GET['error'] === 'forbidden'): ?>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
        <div class="alert alert-error">
            <i data-lucide="shield-alert" class="w-5 h-5 flex-shrink-0 text-red-600"></i>
            <span>Access denied. Administrator privileges are required to access that page.</span>
        </div>
    </div>
<?php endif; ?>

<!-- ═══════════════════════════ HERO SECTION ═══════════════════════════ -->
<section class="relative overflow-hidden">
    <!-- Background gradient -->
    <div class="absolute inset-0 bg-gradient-to-br from-teal-700 via-teal-600 to-teal-800 -z-10"></div>
    <!-- Subtle pattern overlay -->
    <div class="absolute inset-0 opacity-5 -z-10"
         style="background-image: url(\"data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='1'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E\");"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20 sm:py-28">
        <div class="text-center max-w-3xl mx-auto">

            <?php if ($isLoggedIn): ?>
                <!-- Logged-in greeting -->
                <div class="inline-flex items-center gap-2 px-3 py-1.5 bg-white/15 backdrop-blur-sm rounded-full text-white/90 text-sm font-medium mb-5">
                    <i data-lucide="hand-wave" class="w-4 h-4"></i>
                    Welcome back, <?php echo $userName; ?>!
                </div>
            <?php else: ?>
                <!-- Tagline chip -->
                <div class="inline-flex items-center gap-2 px-3 py-1.5 bg-white/15 backdrop-blur-sm rounded-full text-white/90 text-sm font-medium mb-5">
                    <i data-lucide="zap" class="w-4 h-4 text-amber-300"></i>
                    Metropolitan University, Sylhet
                </div>
            <?php endif; ?>

            <h1 class="text-4xl sm:text-5xl lg:text-6xl font-bold text-white leading-tight tracking-tight mb-5">
                Reserve Your
                <span class="text-amber-300">Study Space</span>
            </h1>

            <p class="text-lg sm:text-xl text-teal-100 mb-8 max-w-xl mx-auto">
                Book desks, discussion cubes, project rooms and equipment at
                Metropolitan University — peer-to-peer, in just a few clicks.
            </p>

            <!-- CTA Buttons -->
            <div class="flex flex-wrap items-center justify-center gap-4">
                <a href="<?php echo BASE_URL; ?>/spaces.php"
                   class="inline-flex items-center gap-2 btn-primary bg-white text-teal-700 hover:bg-teal-50
                          border-transparent shadow-lg shadow-teal-900/20 text-base">
                    <i data-lucide="search" class="w-5 h-5"></i>
                    Browse Spaces
                </a>

                <?php if ($isLoggedIn): ?>
                    <a href="<?php echo BASE_URL; ?>/dashboard.php"
                       class="inline-flex items-center gap-2 btn-secondary border-white text-white
                              hover:bg-white/10 text-base">
                        <i data-lucide="layout-grid" class="w-5 h-5"></i>
                        My Dashboard
                    </a>
                <?php else: ?>
                    <a href="<?php echo BASE_URL; ?>/signup.php"
                       class="inline-flex items-center gap-2 btn-secondary border-white text-white
                              hover:bg-white/10 text-base">
                        <i data-lucide="user-plus" class="w-5 h-5"></i>
                        Sign Up Free
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════ FEATURES ═══════════════════════════════ -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">

    <div class="text-center mb-10">
        <h2 class="section-title">Everything you need to study smarter</h2>
        <p class="section-subtitle">Instant access to all campus spaces — no emails, no queues.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">

        <!-- Desks -->
        <div class="card card-hover p-5 text-center">
            <div class="w-12 h-12 mx-auto rounded-xl bg-teal-50 flex items-center justify-center mb-3">
                <i data-lucide="monitor" class="w-6 h-6 text-teal-700"></i>
            </div>
            <h3 class="font-semibold text-slate-800 mb-1">Quiet Desks</h3>
            <p class="text-sm text-slate-500">Individual focus desks with power outlets in silent zones.</p>
        </div>

        <!-- Cubes -->
        <div class="card card-hover p-5 text-center">
            <div class="w-12 h-12 mx-auto rounded-xl bg-teal-50 flex items-center justify-center mb-3">
                <i data-lucide="users" class="w-6 h-6 text-teal-700"></i>
            </div>
            <h3 class="font-semibold text-slate-800 mb-1">Discussion Cubes</h3>
            <p class="text-sm text-slate-500">Enclosed cubes with whiteboards for small group sessions.</p>
        </div>

        <!-- Rooms -->
        <div class="card card-hover p-5 text-center">
            <div class="w-12 h-12 mx-auto rounded-xl bg-amber-50 flex items-center justify-center mb-3">
                <i data-lucide="presentation" class="w-6 h-6 text-amber-600"></i>
            </div>
            <h3 class="font-semibold text-slate-800 mb-1">Project Rooms</h3>
            <p class="text-sm text-slate-500">Spacious rooms with smart TVs and video-conferencing.</p>
        </div>

        <!-- Equipment -->
        <div class="card card-hover p-5 text-center">
            <div class="w-12 h-12 mx-auto rounded-xl bg-amber-50 flex items-center justify-center mb-3">
                <i data-lucide="cpu" class="w-6 h-6 text-amber-600"></i>
            </div>
            <h3 class="font-semibold text-slate-800 mb-1">Equipment</h3>
            <p class="text-sm text-slate-500">Arduino kits, Raspberry Pi labs and presentation gear.</p>
        </div>
    </div>
</section>

<!-- ═══════════════════════════ HOW IT WORKS ════════════════════════════ -->
<section class="bg-white border-y border-slate-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14">
        <div class="text-center mb-10">
            <h2 class="section-title">How DeskShare works</h2>
            <p class="section-subtitle">Three simple steps to your ideal study spot.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 max-w-3xl mx-auto">
            <div class="text-center">
                <div class="w-12 h-12 mx-auto rounded-full bg-teal-700 text-white flex items-center justify-center text-xl font-bold mb-3">1</div>
                <h3 class="font-semibold text-slate-800 mb-1">Browse</h3>
                <p class="text-sm text-slate-500">Filter spaces by type, capacity, and equipment.</p>
            </div>
            <div class="text-center">
                <div class="w-12 h-12 mx-auto rounded-full bg-teal-700 text-white flex items-center justify-center text-xl font-bold mb-3">2</div>
                <h3 class="font-semibold text-slate-800 mb-1">Reserve</h3>
                <p class="text-sm text-slate-500">Pick a date and time slot — instant booking request.</p>
            </div>
            <div class="text-center">
                <div class="w-12 h-12 mx-auto rounded-full bg-teal-700 text-white flex items-center justify-center text-xl font-bold mb-3">3</div>
                <h3 class="font-semibold text-slate-800 mb-1">Study</h3>
                <p class="text-sm text-slate-500">Get approved, show up, and focus on what matters.</p>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════ BOTTOM CTA ══════════════════════════════ -->
<?php if (!$isLoggedIn): ?>
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 text-center">
    <h2 class="text-2xl sm:text-3xl font-bold text-slate-800 mb-3">Ready to get started?</h2>
    <p class="text-slate-500 mb-6">Join hundreds of students already using DeskShare at Metropolitan University.</p>
    <a href="<?php echo BASE_URL; ?>/signup.php" class="btn-primary text-base inline-flex items-center gap-2">
        <i data-lucide="user-plus" class="w-5 h-5"></i>
        Create a Free Account
    </a>
</section>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
