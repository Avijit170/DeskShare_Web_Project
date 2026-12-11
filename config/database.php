<?php
/**
 * Database configuration loader.
 * Loads local credentials from includes/config.php when present,
 * otherwise reads cloud environment variables (MYSQL_URL / DATABASE_URL / DB_*).
 */
if (file_exists(__DIR__ . '/../includes/config.php')) {
    require_once __DIR__ . '/../includes/config.php';
} else {
    $dbUrl = getenv('MYSQL_URL') ?: (getenv('DATABASE_URL') ?: '');
    $parsedUrl = $dbUrl !== '' ? parse_url($dbUrl) : false;

    if (is_array($parsedUrl) && !empty($parsedUrl['host'])) {
        if (!defined('DB_HOST')) define('DB_HOST', $parsedUrl['host']);
        if (!defined('DB_PORT')) define('DB_PORT', (string) ($parsedUrl['port'] ?? '3306'));
        if (!defined('DB_NAME')) define('DB_NAME', ltrim($parsedUrl['path'] ?? '/deskshare', '/'));
        if (!defined('DB_USER')) define('DB_USER', urldecode($parsedUrl['user'] ?? 'root'));
        if (!defined('DB_PASS')) define('DB_PASS', urldecode($parsedUrl['pass'] ?? ''));
    } else {
        if (!defined('DB_HOST')) define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
        if (!defined('DB_PORT')) define('DB_PORT', getenv('DB_PORT') ?: '3306');
        if (!defined('DB_NAME')) define('DB_NAME', getenv('DB_NAME') ?: 'deskshare');
        if (!defined('DB_USER')) define('DB_USER', getenv('DB_USER') ?: 'root');
        if (!defined('DB_PASS')) define('DB_PASS', getenv('DB_PASS') ?: '');
    }

    if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
    if (!defined('BASE_URL')) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $isHttps ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        define('BASE_URL', $scheme . '://' . $host);
    }
    if (!defined('UPLOAD_MAX_SIZE'))    define('UPLOAD_MAX_SIZE', 2 * 1024 * 1024);
    if (!defined('ALLOWED_MIME_TYPES')) define('ALLOWED_MIME_TYPES', ['image/jpeg', 'image/png']);
}
