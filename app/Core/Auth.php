<?php
namespace App\Core;

use App\Models\User;

/**
 * Auth — DeskShare session-based authentication helper.
 */
class Auth {

    public static function startSession(): void {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
    }

    public static function login(string $email, string $password): bool {
        self::startSession();

        $userModel = new User();
        $user = $userModel->findByEmail($email);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id']   = (int) $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_name'] = $user['name'];
        return true;
    }

    public static function logout(): void {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function isLoggedIn(): bool {
        self::startSession();
        return isset($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
    }

    public static function userId(): ?int {
        self::startSession();
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function userRole(): ?string {
        self::startSession();
        return $_SESSION['user_role'] ?? null;
    }

    public static function requireLogin(): void {
        if (!self::isLoggedIn()) {
            $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '');
            header('Location: ' . BASE_URL . '/login.php?redirect=' . $redirect);
            exit;
        }
    }

    public static function requireAdmin(): void {
        self::requireLogin();
        if (self::userRole() !== 'admin') {
            header('Location: ' . BASE_URL . '/index.php?error=forbidden');
            exit;
        }
    }
}
