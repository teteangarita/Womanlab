<?php
declare(strict_types=1);

namespace WomanLab\Controllers;

use PDO;
use Throwable;
use WomanLab\Services\Mailer;
use WomanLab\Services\TokenService;
use WomanLab\Support\ApiResponse;
use WomanLab\Support\Auth;

final class AuthController
{
    public static function dispatch(PDO $db): never
    {
        $action = (string) ($_GET['action'] ?? '');
        if ($action === 'verify' && strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            self::verify($db, (string) ($_GET['token'] ?? ''));
        }

        $payload = ApiResponse::input();
        if ($action === 'register') {
            self::register($db, $payload);
        }
        if ($action === 'login') {
            self::login($db, $payload);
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
        if ($action === 'forgot-password') {
            self::forgotPassword($db, $payload);
        }
        if ($action === 'reset-password') {
            self::resetPassword($db, $payload);
        }
        ApiResponse::fail('not_found', 404);
    }

    private static function register(PDO $db, array $payload): never
    {
        $name = trim(strip_tags((string) ($payload['nombre'] ?? '')));
        $phone = preg_replace('/[^0-9+() .-]/', '', (string) ($payload['telefono'] ?? '')) ?? '';
        $address = trim(strip_tags((string) ($payload['direccion'] ?? '')));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');
        if ($name === '' || mb_strlen($name) > 120 || strlen($phone) < 8 || strlen($phone) > 40
            || $address === '' || mb_strlen($address) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 190 || strlen($password) < 12 || strlen($password) > 200) {
            ApiResponse::fail('invalid_registration', 422);
        }

        $verification = TokenService::createVerificationToken();
        $insert = $db->prepare(
            'INSERT INTO usuarios (nombre, email, telefono, direccion, password_hash, token_verificacion, token_verificacion_expira_en)
             VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))'
        );
        $db->beginTransaction();
        try {
            $insert->execute([$name, $email, $phone, $address, password_hash($password, PASSWORD_DEFAULT), $verification['hash']]);
            (new Mailer())->sendVerification($email, $name, $verification['token']);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Registration failed: ' . $error->getMessage());
            ApiResponse::fail('registration_failed', 409);
        }
        ApiResponse::json(['message' => 'Revisa tu correo para verificar la cuenta.'], 201);
    }

    private static function verify(PDO $db, string $token): never
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            ApiResponse::fail('invalid_or_expired_token', 400);
        }
        $query = $db->prepare(
            'SELECT id, token_verificacion FROM usuarios WHERE token_verificacion = ? AND token_verificacion_expira_en > NOW() LIMIT 1'
        );
        $query->execute([hash('sha256', $token)]);
        $user = $query->fetch();
        if (!$user || !TokenService::verify($token, (string) $user['token_verificacion'])) {
            ApiResponse::fail('invalid_or_expired_token', 400);
        }
        $db->prepare(
            'UPDATE usuarios SET email_verificado_en = NOW(), token_verificacion = NULL, token_verificacion_expira_en = NULL WHERE id = ?'
        )->execute([$user['id']]);
        ApiResponse::json(['message' => 'Correo verificado. Ya puedes iniciar sesión.']);
    }

    private static function login(PDO $db, array $payload): never
    {
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $password = (string) ($payload['password'] ?? '');
        $query = $db->prepare('SELECT id, nombre, email, telefono, direccion, password_hash, rol, email_verificado_en, activo FROM usuarios WHERE email = ? LIMIT 1');
        $query->execute([$email]);
        $user = $query->fetch();
        if (!$user || !(int) $user['activo'] || !password_verify($password, $user['password_hash']) || !$user['email_verificado_en']) {
            ApiResponse::fail('invalid_credentials_or_unverified_email', 401);
        }

        session_regenerate_id(true);
        unset($user['password_hash'], $user['email_verificado_en']);
        $_SESSION['user'] = $user;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        ApiResponse::json(['user' => $user, 'csrf_token' => $_SESSION['csrf_token']]);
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
        $query = $db->prepare('SELECT id, nombre, email, telefono, direccion, rol FROM usuarios WHERE id = ? AND activo = 1 LIMIT 1');
        $query->execute([(int) $sessionUser['id']]);
        $user = $query->fetch();
        if (!$user) {
            unset($_SESSION['user'], $_SESSION['csrf_token']);
            return null;
        }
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

    private static function forgotPassword(PDO $db, array $payload): never
    {
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $message = 'Si existe una cuenta asociada a ese correo, recibirás instrucciones para restablecer la contraseña.';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            ApiResponse::json(['message' => $message]);
        }

        try {
            $db->prepare('DELETE FROM password_resets WHERE expires_at <= NOW()')->execute();
            $query = $db->prepare('SELECT id, nombre, activo FROM usuarios WHERE email = ? LIMIT 1');
            $query->execute([$email]);
            $user = $query->fetch();

            if ($user && (int) $user['activo']) {
                $reset = TokenService::createVerificationToken();
                $db->beginTransaction();
                $db->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([(int) $user['id']]);
                $insert = $db->prepare(
                    'INSERT INTO password_resets (user_id, token_hash, expires_at)
                     VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
                );
                $insert->execute([(int) $user['id'], $reset['hash']]);
                (new Mailer())->sendPasswordReset($email, (string) $user['nombre'], $reset['token']);
                $db->commit();
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Password reset request failed: ' . $error->getMessage());
        }

        ApiResponse::json(['message' => $message]);
    }

    private static function resetPassword(PDO $db, array $payload): never
    {
        $token = (string) ($payload['token'] ?? '');
        $password = (string) ($payload['password'] ?? '');
        $confirmation = (string) ($payload['password_confirmation'] ?? '');

        if (!preg_match('/^[a-f0-9]{64}$/', $token)
            || strlen($password) < 12
            || strlen($password) > 200
            || !hash_equals($password, $confirmation)) {
            ApiResponse::fail('invalid_reset_request', 422);
        }

        $tokenHash = hash('sha256', $token);
        $query = $db->prepare(
            'SELECT pr.id AS reset_id, pr.user_id, pr.token_hash
             FROM password_resets pr
             INNER JOIN usuarios u ON u.id = pr.user_id
             WHERE pr.token_hash = ? AND pr.expires_at > NOW() AND u.activo = 1
             LIMIT 1'
        );
        $query->execute([$tokenHash]);
        $reset = $query->fetch();

        if (!$reset || !TokenService::verify($token, (string) $reset['token_hash'])) {
            ApiResponse::fail('invalid_or_expired_token', 400);
        }

        $db->beginTransaction();
        try {
            $update = $db->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ? AND activo = 1');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), (int) $reset['user_id']]);
            if ($update->rowCount() !== 1) {
                throw new \RuntimeException('No fue posible actualizar la contraseña.');
            }
            $db->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([(int) $reset['user_id']]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Password reset failed: ' . $error->getMessage());
            ApiResponse::fail('reset_failed', 500);
        }

        unset($_SESSION['user'], $_SESSION['csrf_token']);
        ApiResponse::json(['message' => 'Contraseña restablecida correctamente. Ya puedes iniciar sesión.']);
    }
}