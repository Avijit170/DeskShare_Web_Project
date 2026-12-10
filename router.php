<?php
/**
 * Router for PHP's built-in development server:
 *   php -S localhost:8001 router.php
 *
 * Serves static assets/uploads directly and sends all other requests to index.php.
 */

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;

// Only serve non-PHP static files directly (CSS, JS, images, etc.)
if ($path !== '/' && is_file($file) && !str_ends_with(strtolower($file), '.php')) {
    return false;
}

require __DIR__ . '/index.php';
