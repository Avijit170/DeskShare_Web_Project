<?php
// ----------------------------------------------------------------
// DeskShare — Sample Configuration
// ----------------------------------------------------------------
// Copy this file to config.php and replace every placeholder with
// your actual local or production values.
// ----------------------------------------------------------------

// ----- Database connection -----
// Host where MySQL / MariaDB is running (usually 'localhost').
define('DB_HOST',    'localhost');

// Name of the database to connect to.
define('DB_NAME',    'deskshare');

// MySQL username with SELECT/INSERT/UPDATE/DELETE privileges on DB_NAME.
define('DB_USER',    'your_db_username');

// Password for the MySQL user above. Leave empty string '' for no password.
define('DB_PASS',    'your_db_password');

// Character set — keep utf8mb4 for full Unicode / emoji support.
define('DB_CHARSET', 'utf8mb4');

// ----- Application -----
// Public base URL of the project (no trailing slash).
// Auto-detects whether running directly via PHP CLI built-in server or XAMPP subdirectory.
if (!defined('BASE_URL')) {
    if (!empty($_SERVER['HTTP_HOST'])) {
        $scheme   = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $docRoot  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $appDir   = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
        $subDir   = trim(str_replace($docRoot, '', $appDir), '/');
        $basePath = ($subDir !== '' && $docRoot !== '') ? '/' . $subDir : '';
        define('BASE_URL', $scheme . '://' . $_SERVER['HTTP_HOST'] . $basePath);
    } else {
        define('BASE_URL', 'http://localhost/deskshare');
    }
}

// ----- File uploads -----
// Maximum allowed upload size in bytes (default: 2 MB).
define('UPLOAD_MAX_SIZE',    2 * 1024 * 1024);

// Accepted MIME types for space/avatar image uploads.
define('ALLOWED_MIME_TYPES', ['image/jpeg', 'image/png']);

// ----- Optional External AI Assistant (Campus AI) -----
// Leave AI_API_KEY empty to use the built-in offline university assistant.
// Supported providers: 'gemini' or 'openai'.
define('AI_PROVIDER', 'gemini');
define('AI_API_KEY',  '');
define('AI_MODEL',    '');
