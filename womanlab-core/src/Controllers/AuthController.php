<?php
declare(strict_types=1);

namespace WomanLab\Controllers;

use PDO;
use Throwable;
use WomanLab\Services\Mailer;
use WomanLab\Services\PasswordResetService;
use WomanLab\Services\TokenService;
use WomanLab\Support\ApiResponse;
use WomanLab\Support\Auth;

final class AuthController
{
    public static function dispatch(PDO $db): never
    {
        $action = (string) ($_GET['action'] ?? '');
        $traceId = null;
        if (in_array($action, ['register', 'verify', 'forgot_password', 'reset_password'], true)) {
            $traceId = bin2hex(random_bytes(8));
            header('X-Request-Id: ' . $traceId);
            self::logTrace($traceId, $action, 'request_received');
        }
        if ($action === 'verify' && strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            self::verify($db, (string) ($_GET['token'] ?? ''), $traceId);
        }

        $payload = ApiResponse::input();
        $limits = ['register' => 10, 'login' => 15, 'login_admin' => 15, 'forgot_password' => 5, 'reset_password' => 15];
        if (isset($limits[$action])) {
            try {
                self::limitAttempts($db, $action === 'login_admin' ? 'login' : $action, $limits[$action], $traceId);
            } catch (Throwable $error) {
                if ($traceId !== null) {
                    self::logFailure($traceId, $action, 'rate_limit', $error);
                }
                throw $error;
            }
        }
        if ($action === 'register') {
            self::register($db, $payload, $traceId);
        }
        if ($action === 'login') {
            self::login($db, $payload);
        }
        if ($action === 'login_admin') {
            self::login($db, $payload, true);
        }
        if ($action === 'forgot_password') {
            self::forgotPassword($db, $payload, $traceId);
        }
        if ($action === 'reset_password') {
            self::resetPassword($db, $payload, $traceId);
        }
        if ($action === 'logout') {
            self::logout();
        }
        if ($action === 'profile') {
            self::updateProfile($db, $payload);
        }
        if ($action === 'me') {
            ApiResponse::json(['user' => self::sessionUser($db), 'csrf_token' => self::csrfToken()]);
        }
        ApiResponse::fail('not_found', 404);
    }

    private static function register(PDO $db, array $payload, string $traceId): never
    {
        $name = trim(strip_tags((string) ($payload['nombre'] ?? '')));
        $phone = preg_replace('/[^0-9+() .-]/', '', (string) ($payload['telefono'] ?? '')) ?? '';
        $address = trim(strip_tags((string) ($payload['direccion'] ?? '')));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');
        if ($name === '' || mb_strlen($name) > 120 || strlen($phone) < 8 || strlen($phone) > 40
            || $address === '' || mb_strlen($address) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 190 || strlen($password) < 12 || strlen($password) > 200) {
            self::logTrace($traceId, 'register', 'validation_failed');
            ApiResponse::fail('invalid_registration', 422);
        }

        $stage = 'token_creation';
        try {
            $verification = TokenService::createVerificationToken();
            $stage = 'transaction_begin';
            $db->beginTransaction();
            $stage = 'account_insert';
            $insert = $db->prepare(
                'INSERT INTO usuarios (nombre, email, telefono, direccion, password_hash, token_verificacion, token_verificacion_expira_en)
                 VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))'
            );
            $insert->execute([$name, $email, $phone, $address, password_hash($password, PASSWORD_DEFAULT), $verification['hash']]);
            self::logTrace($traceId, 'register', 'account_inserted');
            $stage = 'verification_mail';
            (new Mailer())->sendVerification($email, $name, $verification['token'], $traceId);
            $stage = 'transaction_commit';
            $db->commit();
            self::logTrace($traceId, 'register', 'transaction_committed');
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $duplicate = $error instanceof \PDOException && (string) $error->getCode() === '23000';
            self::logFailure($traceId, 'register', $stage, $error);
            ApiResponse::fail($duplicate ? 'registration_failed' : 'registration_unavailable', $duplicate ? 409 : 503);
        }
        ApiResponse::json(['message' => 'Revisa tu correo para verificar la cuenta.'], 201);
    }

    private static function verify(PDO $db, string $token, string $traceId): never
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            self::logTrace($traceId, 'verify', 'invalid_token');
            ApiResponse::fail('invalid_or_expired_token', 400);
        }
        try {
            $query = $db->prepare(
                'SELECT id, token_verificacion FROM usuarios WHERE token_verificacion = ? AND token_verificacion_expira_en > NOW() LIMIT 1'
            );
            $query->execute([hash('sha256', $token)]);
            $user = $query->fetch();
        } catch (Throwable $error) {
            self::logFailure($traceId, 'verify', 'token_lookup', $error);
            throw $error;
        }
        if (!$user || !TokenService::verify($token, (string) $user['token_verificacion'])) {
            self::logTrace($traceId, 'verify', 'invalid_or_expired_token');
            ApiResponse::fail('invalid_or_expired_token', 400);
        }
        try {
            $db->prepare(
                'UPDATE usuarios SET email_verificado_en = NOW(), token_verificacion = NULL, token_verificacion_expira_en = NULL WHERE id = ?'
            )->execute([$user['id']]);
        } catch (Throwable $error) {
            self::logFailure($traceId, 'verify', 'account_update', $error);
            throw $error;
        }
        self::logTrace($traceId, 'verify', 'account_verified');
        ApiResponse::json(['message' => 'Correo verificado. Ya puedes iniciar sesión.']);
    }

    private static function login(PDO $db, array $payload, bool $adminOnly = false): never
    {
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');
        $query = $db->prepare('SELECT id, nombre, email, telefono, direccion, password_hash, rol, email_verificado_en, activo FROM usuarios WHERE email = ? LIMIT 1');
        $query->execute([$email]);
        $user = $query->fetch();
        $validPassword = password_verify($password, $user['password_hash'] ?? '$2y$10$.sMQ0JJl7lgqVRZZc/w82OZrE/ZsBWyuKJczuCfRWohb1lETn6UO2');
        if (!$user || !(int) $user['activo'] || !$validPassword || !$user['email_verificado_en']
            || ($adminOnly && $user['rol'] !== 'admin')) {
            ApiResponse::fail('invalid_credentials_or_unverified_email', 401);
        }

        session_regenerate_id(true);
        $_SESSION['auth_hash'] = hash('sha256', $user['password_hash']);
        unset($user['password_hash'], $user['email_verificado_en']);
        $_SESSION['user'] = $user;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        ApiResponse::json(['user' => $user, 'csrf_token' => $_SESSION['csrf_token']]);
    }

    private static function forgotPassword(PDO $db, array $payload, string $traceId): never
    {
        if (!class_exists(PasswordResetService::class) || !class_exists(Mailer::class) || !class_exists(TokenService::class)) {
            self::logTrace($traceId, 'forgot_password', 'required_class_unavailable');
            ApiResponse::fail('service_unavailable', 503);
        }
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            self::logTrace($traceId, 'forgot_password', 'invalid_email');
            ApiResponse::fail('invalid_email', 422);
        }
        $stage = 'account_lookup';
        try {
            $query = $db->prepare('SELECT id, nombre, email, activo, email_verificado_en FROM usuarios WHERE email = ? LIMIT 1');
            $query->execute([$email]);
            $user = $query->fetch();
            if (!$user) {
                self::logTrace($traceId, 'forgot_password', 'account_not_found');
            } elseif (!(int) $user['activo']) {
                self::logTrace($traceId, 'forgot_password', 'account_inactive');
            } elseif (!$user['email_verificado_en']) {
                self::logTrace($traceId, 'forgot_password', 'account_unverified');
            } else {
                self::logTrace($traceId, 'forgot_password', 'account_eligible');
                $stage = 'token_creation';
                $token = TokenService::createVerificationToken();
                $stage = 'transaction_begin';
                $db->beginTransaction();
                $stage = 'token_store';
                (new PasswordResetService($db))->issue((int) $user['id'], $token['hash']);
                self::logTrace($traceId, 'forgot_password', 'token_stored_pending_commit');
                $stage = 'reset_mail';
                (new Mailer())->sendPasswordReset($user['email'], $user['nombre'], $token['token'], $traceId);
                $stage = 'transaction_commit';
                $db->commit();
                self::logTrace($traceId, 'forgot_password', 'transaction_committed');
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            self::logFailure($traceId, 'forgot_password', $stage, $error);
            if ($stage === 'account_lookup') {
                ApiResponse::fail('service_unavailable', 503);
            }
        }
        ApiResponse::json(['message' => 'Si la cuenta existe y está verificada, recibirás un enlace de recuperación.']);
    }

    private static function resetPassword(PDO $db, array $payload, string $traceId): never
    {
        $token = (string) ($payload['token'] ?? '');
        $password = (string) ($payload['password'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $token) || strlen($password) < 12 || strlen($password) > 200) {
            self::logTrace($traceId, 'reset_password', 'invalid_request');
            ApiResponse::fail('invalid_reset_request', 422);
        }
        try {
            $consumed = (new PasswordResetService($db))->consume($token, $password);
        } catch (Throwable $error) {
            self::logFailure($traceId, 'reset_password', 'token_consume', $error);
            throw $error;
        }
        if (!$consumed) {
            self::logTrace($traceId, 'reset_password', 'invalid_or_expired_token');
            ApiResponse::fail('invalid_or_expired_token', 400);
        }
        self::logTrace($traceId, 'reset_password', 'password_updated');
        ApiResponse::json(['message' => 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.']);
    }

    private static function updateProfile(PDO $db, array $payload): never
    {
        $user = self::sessionUser($db);
        if ($user === null) {
            ApiResponse::fail('authentication_required', 401);
        }
        if (($user['rol'] ?? '') !== 'cliente') {
            ApiResponse::fail('forbidden', 403);
        }
        Auth::requireCsrf();

        $phone = preg_replace('/[^0-9+() .-]/', '', (string) ($payload['telefono'] ?? '')) ?? '';
        $address = trim(strip_tags((string) ($payload['direccion'] ?? '')));
        if (strlen($phone) < 8 || strlen($phone) > 40 || $address === '' || mb_strlen($address) > 255) {
            ApiResponse::fail('invalid_profile', 422);
        }

        $update = $db->prepare("UPDATE usuarios SET telefono = ?, direccion = ? WHERE id = ? AND rol = 'cliente' AND activo = 1");
        $update->execute([$phone, $address, (int) $user['id']]);
        $_SESSION['user']['telefono'] = $phone;
        $_SESSION['user']['direccion'] = $address;
        ApiResponse::json(['user' => $_SESSION['user']]);
    }

    private static function sessionUser(PDO $db): ?array
    {
        $sessionUser = $_SESSION['user'] ?? null;
        if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
            return null;
        }
        $query = $db->prepare('SELECT id, nombre, email, telefono, direccion, rol, password_hash FROM usuarios WHERE id = ? AND activo = 1 LIMIT 1');
        $query->execute([(int) $sessionUser['id']]);
        $user = $query->fetch();
        if (!$user || !isset($_SESSION['auth_hash']) || !hash_equals($_SESSION['auth_hash'], hash('sha256', $user['password_hash']))) {
            unset($_SESSION['user'], $_SESSION['csrf_token'], $_SESSION['auth_hash']);
            return null;
        }
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        return $user;
    }

    private static function logout(): never
    {
        $received = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($received) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $received)) {
            ApiResponse::fail('csrf_invalid', 403);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        ApiResponse::json(['message' => 'Sesión cerrada.']);
    }

    private static function csrfToken(): string
    {
        $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
        return $_SESSION['csrf_token'];
    }

    private static function limitAttempts(PDO $db, string $action, int $limit, ?string $traceId): void
    {
        $key = hash('sha256', $action . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        if (random_int(1, 1000) === 1) {
            $db->exec('DELETE FROM auth_rate_limits WHERE expira_en <= NOW()');
        }
        $db->prepare('INSERT INTO auth_rate_limits (clave, intentos, expira_en) VALUES (?, 1, DATE_ADD(NOW(), INTERVAL 15 MINUTE))
            ON DUPLICATE KEY UPDATE intentos = IF(expira_en <= NOW(), 1, intentos + 1), expira_en = IF(expira_en <= NOW(), DATE_ADD(NOW(), INTERVAL 15 MINUTE), expira_en)')
            ->execute([$key]);
        $query = $db->prepare('SELECT intentos FROM auth_rate_limits WHERE clave = ?');
        $query->execute([$key]);
        if ((int) $query->fetchColumn() > $limit) {
            if ($traceId !== null) {
                self::logTrace($traceId, $action, 'rate_limited');
            }
            ApiResponse::fail('too_many_attempts', 429);
        }
    }

    private static function logTrace(string $traceId, string $action, string $event): void
    {
        error_log("[auth trace={$traceId} action={$action}] event={$event}");
    }

    private static function logFailure(string $traceId, string $action, string $stage, Throwable $error): void
    {
        $state = $error instanceof \PDOException ? (string) $error->getCode() : '';
        $sqlState = preg_match('/^[A-Z0-9]{5}$/', $state) ? " sqlstate={$state}" : '';
        error_log("[auth trace={$traceId} action={$action}] event=failed stage={$stage} exception=" . get_class($error) . $sqlState);
    }
}