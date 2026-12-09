<?php
declare(strict_types=1);

namespace WomanLab\Support;

final class Auth
{
    public static function user(): ?array
    {
        return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    }

    public static function requireRole(string $role = 'cliente'): array
    {
        $user = self::validatedUser();
        if ($user === null) {
            ApiResponse::fail('authentication_required', 401);
        }
        if ($role === 'admin' && $user['rol'] !== 'admin') {
            ApiResponse::fail('forbidden', 403);
        }
        return $user;
    }

    public static function validatedUser(): ?array
    {
        $user = self::user();
        if ($user === null) {
            return null;
        }
        $query = Database::connection()->prepare('SELECT rol, activo, password_hash FROM usuarios WHERE id = ? LIMIT 1');
        $query->execute([(int) ($user['id'] ?? 0)]);
        $current = $query->fetch();
        if (!$current || !(int) $current['activo'] || !isset($_SESSION['auth_hash'])
            || !hash_equals($_SESSION['auth_hash'], hash('sha256', $current['password_hash']))) {
            unset($_SESSION['user'], $_SESSION['csrf_token'], $_SESSION['auth_hash']);
            return null;
        }
        if ($current['rol'] !== $user['rol']) {
            $_SESSION['user']['rol'] = $current['rol'];
            $user['rol'] = $current['rol'];
        }
        return $user;
    }

    public static function requireCsrf(): void
    {
        $received = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!is_string($received) || !is_string($expected) || $expected === '' || !hash_equals($expected, $received)) {
            ApiResponse::fail('csrf_invalid', 403);
        }
    }
}