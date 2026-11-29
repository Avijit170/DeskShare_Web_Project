<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../classes/Auth.php';

Auth::startSession();
Auth::requireAdmin();

header('Location: ' . BASE_URL . '/admin/spaces_manage.php');
exit;
