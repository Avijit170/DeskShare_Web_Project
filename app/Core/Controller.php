<?php
namespace App\Core;

/**
 * Base Controller — provides view(), json(), and redirect() helpers.
 */
abstract class Controller {
    protected function view(string $path, array $data = []): void {
        extract($data);
        include __DIR__ . '/../Views/' . $path;
    }

    protected function json(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload);
    }

    protected function redirect(string $path): void {
        header('Location: ' . url($path));
        exit;
    }
}
