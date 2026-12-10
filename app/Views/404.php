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
// 404.php — Page Not Found
// ─────────────────────────────────────────────────────────────



Auth::startSession();

http_response_code(404);
$pageTitle = '404 — Page Not Found';
include __DIR__ . '/partials/header.php';
?>

<div class="flex-1 flex items-center justify-center py-20 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full text-center">

        <!-- Lucide large teal icon -->
        <div class="w-24 h-24 mx-auto rounded-3xl bg-teal-50 text-teal-700 flex items-center justify-center mb-6 shadow-sm border border-teal-100">
            <i data-lucide="file-x" class="w-12 h-12"></i>
        </div>

        <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight mb-2">
            404 &mdash; Page Not Found
        </h1>

        <p class="text-base text-slate-500 mb-8 leading-relaxed">
            The page you're looking for doesn't exist, has been moved, or is temporarily unavailable.
        </p>

        <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
            <a href="<?= BASE_URL ?>/index.php"
               class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-3 bg-teal-700 text-white text-sm font-semibold rounded-lg hover:bg-teal-800 transition-colors shadow-sm">
                <i data-lucide="home" class="w-4 h-4"></i>
                Go Home
            </a>
            <a href="<?= BASE_URL ?>/spaces.php"
               class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-6 py-3 bg-white text-slate-700 text-sm font-semibold rounded-lg border border-slate-200 hover:bg-slate-50 transition-colors">
                <i data-lucide="search" class="w-4 h-4"></i>
                Browse Spaces
            </a>
        </div>

        <div class="mt-12 text-xs text-slate-400">
            Metropolitan University, Sylhet &bull; DeskShare System
        </div>
    </div>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>
