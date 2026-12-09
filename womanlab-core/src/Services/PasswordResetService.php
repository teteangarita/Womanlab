<?php
declare(strict_types=1);

namespace WomanLab\Services;

use PDO;
use Throwable;

final class PasswordResetService
{
    public function __construct(private PDO $db)
    {
    }

    public function issue(int $userId, string $tokenHash): void
    {
        $this->db->prepare('INSERT INTO password_resets (usuario_id, token_hash, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR)) ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), expira_en = VALUES(expira_en)')
            ->execute([$userId, $tokenHash]);
    }

    public function consume(string $token, string $password): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token) || strlen($password) < 12 || strlen($password) > 200) {
            return false;
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("SELECT r.usuario_id FROM password_resets r JOIN usuarios u ON u.id = r.usuario_id WHERE r.token_hash = ? AND r.expira_en > NOW() AND u.activo = 1 AND (u.email_verificado_en IS NOT NULL OR u.rol = 'admin') FOR UPDATE");
            $query->execute([hash('sha256', $token)]);
            $user = $query->fetch();
            if (!$user) {
                $this->db->rollBack();
                return false;
            }
            $this->db->prepare('UPDATE usuarios SET password_hash = ?, email_verificado_en = COALESCE(email_verificado_en, NOW()) WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $user['usuario_id']]);
            $this->db->prepare('DELETE FROM password_resets WHERE usuario_id = ?')->execute([$user['usuario_id']]);
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }
}
