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
                <a href="<?php echo BASE_URL; ?>/dashboard.php"
                   class="hover:text-teal-700 transition-colors">Dashboard</a>
            </div>
        </div>
    </div>
</footer>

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
