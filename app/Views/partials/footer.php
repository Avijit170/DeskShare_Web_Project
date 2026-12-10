</main>
<!-- ═════════════════════ End main content wrapper ═════════════════════ -->

<footer class="bg-white border-t border-slate-200 mt-auto">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
            <!-- Wordmark -->
            <div class="flex items-center gap-2">
                <div class="w-6 h-6 rounded bg-teal-700 flex items-center justify-center">
                    <i data-lucide="layout-dashboard" class="w-3.5 h-3.5 text-white"></i>
                </div>
                <span class="text-sm font-semibold text-teal-700">DeskShare</span>
            </div>

            <!-- Copyright -->
            <p class="text-xs text-slate-500 text-center">
                &copy; 2026 DeskShare &mdash; Department of Software Engineering, Metropolitan University, Sylhet
            </p>

            <!-- Quick links -->
            <div class="flex items-center gap-4 text-xs text-slate-400">
                <a href="<?php echo BASE_URL; ?>/spaces.php"
                   class="hover:text-teal-700 transition-colors">Browse Spaces</a>
                <span>&bull;</span>
                <a href="<?php echo BASE_URL; ?>/classrooms.php"
                   class="hover:text-teal-700 transition-colors">Classrooms</a>
                <span>&bull;</span>
                <a href="<?php echo BASE_URL; ?>/assistant.php"
                   class="hover:text-teal-700 transition-colors">AI Assistant</a>
                <span>&bull;</span>
                <a href="<?php echo BASE_URL; ?>/dashboard.php"
                   class="hover:text-teal-700 transition-colors">Dashboard</a>
            </div>
        </div>
    </div>
</footer>

<?php if (strpos($_SERVER['REQUEST_URI'] ?? '', 'assistant') === false): ?>
<!-- Floating Campus AI Assistant Widget -->
<div id="campusAiWidget" class="fixed bottom-5 right-5 z-50">
    <!-- Chat Drawer -->
    <div id="aiWidgetPanel"
         class="hidden mb-3 w-[340px] sm:w-[380px] bg-white border border-slate-200 rounded-2xl shadow-2xl flex flex-col overflow-hidden"
         style="height: 470px;">
        <div class="bg-teal-700 text-white px-4 py-3 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-white/15 flex items-center justify-center">
                    <i data-lucide="graduation-cap" class="w-4 h-4 text-white"></i>
                </div>
                <div>
                    <div class="text-sm font-semibold leading-tight">Campus AI</div>
                    <div class="text-[11px] text-teal-100">University Problem Assistant</div>
                </div>
            </div>
            <div class="flex items-center gap-1">
                <a href="<?php echo BASE_URL; ?>/assistant.php"
                   title="Open full page"
                   class="p-1.5 rounded-lg hover:bg-white/15 transition-colors">
                    <i data-lucide="maximize-2" class="w-4 h-4"></i>
                </a>
                <button type="button"
                        id="aiWidgetClearBtn"
                        title="Clear chat"
                        class="p-1.5 rounded-lg hover:bg-white/15 transition-colors">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                </button>
                <button type="button"
                        id="aiWidgetCloseBtn"
                        title="Close"
                        class="p-1.5 rounded-lg hover:bg-white/15 transition-colors">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
        </div>

        <div id="aiWidgetMessages" class="flex-1 overflow-y-auto p-3.5 space-y-3 bg-slate-50 text-sm">
            <!-- Populated by app.js -->
        </div>

        <div id="aiWidgetSuggestions" class="px-3 py-2 bg-white border-t border-slate-100 flex flex-wrap gap-1.5">
            <!-- Populated by app.js -->
        </div>

        <form id="aiWidgetForm" class="p-2.5 bg-white border-t border-slate-200 flex items-center gap-2">
            <input type="text"
                   id="aiWidgetInput"
                   maxlength="1500"
                   placeholder="Ask about exams, CGPA, thesis, spaces..."
                   class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs sm:text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-teal-600 focus:border-transparent">
            <button type="submit"
                    id="aiWidgetSendBtn"
                    class="p-2 rounded-xl bg-teal-700 hover:bg-teal-800 text-white transition-colors shrink-0 disabled:opacity-50"
                    aria-label="Send message">
                <i data-lucide="send" class="w-4 h-4"></i>
            </button>
        </form>
    </div>

    <!-- Floating Toggle Button -->
    <button type="button"
            id="aiWidgetToggleBtn"
            class="ml-auto flex items-center gap-2 px-4 py-3 rounded-full bg-teal-700 hover:bg-teal-800 text-white shadow-lg hover:shadow-xl transition-all text-sm font-semibold">
        <i data-lucide="sparkles" class="w-4 h-4"></i>
        <span>Campus AI</span>
    </button>
</div>
<?php endif; ?>

<script>window.DESKSHARE_BASE_URL = <?php echo json_encode(BASE_URL); ?>;</script>

<!-- Initialise Lucide icons for the whole page -->
<script>lucide.createIcons();</script>

<!-- App JS -->
<script src="<?php echo BASE_URL; ?>/assets/js/app.js"></script>

<!-- Navbar JS helpers -->
<script>
function toggleMobileMenu() {
    var menu = document.getElementById('mobileMenu');
    var icon = document.getElementById('hamburgerIcon');
    if (menu.classList.contains('hidden')) {
        menu.classList.remove('hidden');
        icon.setAttribute('data-lucide', 'x');
    } else {
        menu.classList.add('hidden');
        icon.setAttribute('data-lucide', 'menu');
    }
    lucide.createIcons();
}

function toggleUserMenu() {
    var panel = document.getElementById('userMenuPanel');
    panel.classList.toggle('hidden');
}

// Close user menu when clicking outside
document.addEventListener('click', function(e) {
    var container = document.getElementById('userMenuContainer');
    if (container && !container.contains(e.target)) {
        var panel = document.getElementById('userMenuPanel');
        if (panel) panel.classList.add('hidden');
    }
});
</script>
</body>
</html>
