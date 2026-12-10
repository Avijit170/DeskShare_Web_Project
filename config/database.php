<?php
/**
 * Database configuration loader.
 * Loads local credentials from includes/config.php when present,
 * or falls back to sensible local defaults.
 */
if (file_exists(__DIR__ . '/../includes/config.php')) {
    require_once __DIR__ . '/../includes/config.php';
} else {
    if (!defined('DB_HOST'))    define('DB_HOST',    getenv('DB_HOST') ?: 'localhost');
    if (!defined('DB_NAME'))    define('DB_NAME',    getenv('DB_NAME') ?: 'deskshare');
    if (!defined('DB_USER'))    define('DB_USER',    getenv('DB_USER') ?: 'root');
    if (!defined('DB_PASS'))    define('DB_PASS',    getenv('DB_PASS') ?: '');
    if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
    if (!defined('BASE_URL')) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        define('BASE_URL', $scheme . '://' . $host);
    }
    if (!defined('UPLOAD_MAX_SIZE'))    define('UPLOAD_MAX_SIZE', 2 * 1024 * 1024);
    if (!defined('ALLOWED_MIME_TYPES')) define('ALLOWED_MIME_TYPES', ['image/jpeg', 'image/png']);
}
