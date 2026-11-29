<?php
// ─────────────────────────────────────────────────────────────
// logout.php — DeskShare session termination
// ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/classes/Auth.php';

Auth::startSession();
Auth::logout();

// Clear Remember-me cookie if present
if (!empty($_COOKIE['ds_remember'])) {
    setcookie('ds_remember', '', time() - 3600, '/', '', false, true);
}

header('Location: ' . BASE_URL . '/login.php');
exit;
