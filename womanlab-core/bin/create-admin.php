<?php
declare(strict_types=1);

use WomanLab\Services\Mailer;
use WomanLab\Services\PasswordResetService;
use WomanLab\Services\TokenService;
use WomanLab\Support\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once dirname(__DIR__) . '/config/bootstrap.php';

fwrite(STDOUT, "Nombre del administrador: ");
$name = trim((string) fgets(STDIN));
fwrite(STDOUT, "Correo del administrador: ");
$email = strtolower(trim((string) fgets(STDIN)));
if ($name === '' || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    fwrite(STDERR, "Nombre o correo inválido.\n");
    exit(1);
}

$db = Database::connection();
$token = TokenService::createVerificationToken();
try {
    $db->beginTransaction();
    $query = $db->prepare('SELECT id, rol, email_verificado_en FROM usuarios WHERE email = ? FOR UPDATE');
    $query->execute([$email]);
    $existing = $query->fetch();
    if ($existing && ($existing['rol'] !== 'admin' || $existing['email_verificado_en'] !== null)) {
        throw new RuntimeException('La cuenta ya existe y no admite activación inicial.');
    }
    if ($existing) {
        $userId = $existing['id'];
    } else {
        $db->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES (?, ?, ?, 'admin')")
            ->execute([$name, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
        $userId = $db->lastInsertId();
    }
    (new PasswordResetService($db))->issue((int) $userId, $token['hash']);
    (new Mailer())->sendPasswordReset($email, $name, $token['token']);
    $db->commit();
    fwrite(STDOUT, "Cuenta creada. El enlace enviado al correo permite activar la cuenta y definir su contraseña durante una hora.\n");
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "No se pudo crear la cuenta. Revisa la configuración y los registros privados.\n");
    error_log('Admin provisioning failed: ' . get_class($error));
    exit(1);
}
