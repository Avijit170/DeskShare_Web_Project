<?php
/**
 * Auth — DeskShare session-based authentication helper.
 * All methods are static; no instantiation required.
 */
class Auth {

    /**
     * Start the PHP session exactly once.
     */
    public static function startSession(): void {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
    }

    /**
     * Attempt to log in with email + password.
     *
     * On success the session is regenerated and the user's id, role, and name
     * are stored in $_SESSION.
     *
     * @param string $email
     * @param string $password  Plain-text password.
     * @return bool
     */
    public static function login(string $email, string $password): bool {
        self::startSession();
        require_once __DIR__ . '/../includes/config.php';
        require_once __DIR__ . '/Database.php';
        require_once __DIR__ . '/User.php';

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

    /**
     * Destroy the current session, effectively logging the user out.
     */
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

    /**
     * Returns true when a user session is active.
     */
    public static function isLoggedIn(): bool {
        self::startSession();
        return isset($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
    }

    /**
     * Returns the logged-in user's id, or null if not logged in.
     */
    public static function userId(): ?int {
        self::startSession();
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /**
     * Returns the logged-in user's role, or null if not logged in.
     */
    public static function userRole(): ?string {
        self::startSession();
        return $_SESSION['user_role'] ?? null;
    }

    /**
     * Redirect to login.php if not logged in.
     * Preserves the current URL as ?redirect= so the user can return after login.
     */
    public static function requireLogin(): void {
        if (!self::isLoggedIn()) {
            $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '');
            header('Location: ' . BASE_URL . '/login.php?redirect=' . $redirect);
            exit;
        }
    }

    /**
     * Redirect to index.php (or a 403 page) if the current user is not an admin.
     */
    public static function requireAdmin(): void {
        self::requireLogin();
        if (self::userRole() !== 'admin') {
            header('Location: ' . BASE_URL . '/index.php?error=forbidden');
            exit;
        }
    }
}
