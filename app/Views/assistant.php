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
$pageTitle = 'Campus AI Assistant';
require_once __DIR__ . '/partials/header.php';

$assistant = new CampusAssistant();
$quickTopics = [
    ['icon' => 'book-open',      'label' => 'Exam Prep',        'prompt' => 'Make a 5-day exam study plan for my upcoming midterms'],
    ['icon' => 'calculator',     'label' => 'CGPA & Retakes',   'prompt' => 'How can I improve my CGPA and prioritize retakes?'],
    ['icon' => 'graduation-cap', 'label' => 'Thesis / FYP',     'prompt' => 'Suggest a Final Year Project idea and proposal structure'],
    ['icon' => 'code-2',         'label' => 'Coding & Bugs',    'prompt' => 'How should I debug and structure my programming assignment?'],
    ['icon' => 'mail',           'label' => 'Faculty Email',    'prompt' => 'Write a polite email to my professor for a deadline extension'],
    ['icon' => 'map-pin',        'label' => 'Study Spaces',     'prompt' => 'Which DeskShare space should I book for quiet study?'],
];
?>

<section class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-teal-50 text-teal-700 text-xs font-semibold mb-2">
                <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>
                University Problem Solver
            </div>
            <h1 class="text-2xl sm:text-3xl font-bold text-slate-900">Campus AI Assistant</h1>
            <p class="text-sm text-slate-500 mt-1">
                Ask anything about exams, CGPA, assignments, thesis/FYP, faculty emails, stress, or DeskShare study spaces.
            </p>
        </div>
        <button type="button"
                id="assistantPageClearBtn"
                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg border border-slate-200 bg-white text-xs font-medium text-slate-600 hover:bg-slate-50 hover:text-red-600 transition-colors self-start sm:self-auto">
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
            Clear Chat
        </button>
    </div>

    <!-- Quick Topics Grid -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 mb-6">
        <?php foreach ($quickTopics as $topic): ?>
            <button type="button"
                    data-ai-prompt="<?php echo htmlspecialchars($topic['prompt'], ENT_QUOTES, 'UTF-8'); ?>"
                    class="ai-topic-btn flex items-center gap-2 p-2.5 rounded-xl bg-white border border-slate-200 hover:border-teal-500 hover:bg-teal-50/40 text-left transition-all shadow-sm">
                <span class="w-7 h-7 rounded-lg bg-teal-50 text-teal-700 flex items-center justify-center shrink-0">
                    <i data-lucide="<?php echo $topic['icon']; ?>" class="w-3.5 h-3.5"></i>
                </span>
                <span class="text-xs font-semibold text-slate-700 truncate"><?php echo htmlspecialchars($topic['label'], ENT_QUOTES, 'UTF-8'); ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- Chat Card -->
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm flex flex-col overflow-hidden" style="height: 540px;">
        <!-- Messages Area -->
        <div id="assistantPageMessages" class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-4 bg-slate-50/60">
            <!-- Populated by app.js -->
        </div>

        <!-- Contextual Suggestions -->
        <div id="assistantPageSuggestions" class="px-4 py-2.5 bg-white border-t border-slate-100 flex flex-wrap gap-2">
            <!-- Populated by app.js -->
        </div>

        <!-- Input Bar -->
        <form id="assistantPageForm" class="p-3 sm:p-4 bg-white border-t border-slate-200 flex items-end gap-2.5">
            <textarea id="assistantPageInput"
                      rows="1"
                      maxlength="1500"
                      placeholder="Ask your university question (e.g. 'How do I prepare for finals in 4 days?' or 'CGPA improve korbo kivabe?')..."
                      class="flex-1 resize-none rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:border-transparent max-h-32"></textarea>
            <button type="submit"
                    id="assistantPageSendBtn"
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-sm font-semibold transition-colors shrink-0 disabled:opacity-50">
                <span>Send</span>
                <i data-lucide="send" class="w-4 h-4"></i>
            </button>
        </form>
    </div>
</section>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
