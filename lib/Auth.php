<?php

require_once __DIR__ . '/Database.php';

final class Auth
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $isSecure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $isSecure,
            'cookie_path' => '/',
        ]);
    }

    public static function user(): ?array
    {
        self::start();
        $user = $_SESSION['user'] ?? null;
        return is_array($user) ? $user : null;
    }

    public static function isLoggedIn(): bool
    {
        return self::user() !== null;
    }

    public static function role(): string
    {
        $user = self::user();
        $role = is_array($user) ? ($user['role'] ?? 'viewer') : 'viewer';
        $role = is_string($role) ? strtolower($role) : 'viewer';
        return in_array($role, ['admin', 'viewer'], true) ? $role : 'viewer';
    }

    public static function login(string $username, string $password): bool
    {
        self::start();

        $username = trim($username);
        if ($username === '' || $password === '') {
            return false;
        }

        try {
            $stmt = Database::getConnection()->prepare('SELECT id, username, password_hash, role FROM users WHERE username = :username LIMIT 1');
            $stmt->execute(['username' => $username]);
            $row = $stmt->fetch();
        } catch (Throwable $e) {
            return false;
        }
        if (!$row || empty($row['password_hash']) || !is_string($row['password_hash'])) {
            return false;
        }

        if (!password_verify($password, $row['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $row['id'],
            'username' => $row['username'],
            'role' => $row['role']
        ];

        return true;
    }

    public static function logout(): void
    {
        self::start();

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function requireLogin(?string $redirectUri = null): void
    {
        if (self::isLoggedIn()) {
            return;
        }

        $redirect = $redirectUri ?? ($_SERVER['REQUEST_URI'] ?? 'index.php');
        header('Location: login.php?redirect=' . rawurlencode($redirect));
        exit;
    }

    public static function requireRole(string $role, ?string $redirectTo = null): void
    {
        self::requireLogin();
        if (self::role() === $role) {
            return;
        }

        if ($redirectTo) {
            header('Location: ' . $redirectTo);
            exit;
        }

        http_response_code(403);
        echo '403 Forbidden';
        exit;
    }

    public static function sanitizeRedirect(?string $redirect): string
    {
        if (!$redirect) {
            return 'index.php';
        }
        $redirect = trim($redirect);
        if ($redirect === '') {
            return 'index.php';
        }
        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $redirect)) {
            return 'index.php';
        }
        if (substr($redirect, 0, 2) === '//') {
            return 'index.php';
        }
        if (strpos($redirect, "\n") !== false || strpos($redirect, "\r") !== false) {
            return 'index.php';
        }
        return $redirect;
    }
}
