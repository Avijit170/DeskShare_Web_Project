<?php
namespace App\Core;

/**
 * Router — maps URL paths and HTTP methods to controller callbacks.
 */
class Router {
    private array $routes = [];

    public function get(string $path, callable $callback): void {
        $this->routes['GET'][$path] = $callback;
    }

    public function post(string $path, callable $callback): void {
        $this->routes['POST'][$path] = $callback;
    }

    public function any(string $path, callable $callback): void {
        $this->routes['GET'][$path]  = $callback;
        $this->routes['POST'][$path] = $callback;
    }

    public function dispatch(string $uri, string $method): void {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        // Strip BASE_URL path prefix if deployed in a subdirectory (e.g. /deskshare)
        $basePath = rtrim((string) parse_url(BASE_URL, PHP_URL_PATH), '/');
        if ($basePath !== '' && strpos($path, $basePath) === 0) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        $callback = $this->routes[$method][$path] ?? null;

        if (!$callback) {
            http_response_code(404);
            include __DIR__ . '/../Views/404.php';
            return;
        }

        call_user_func($callback);
    }
}
