<?php
declare(strict_types=1);

namespace WomanLab\Services;

use PDO;
use RuntimeException;
use Throwable;

final class MercadoPagoCheckoutAttempt
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function claim(string $key, string $payloadHash): array
    {
        $this->db->beginTransaction();
        try {
            $insert = $this->db->prepare('INSERT INTO mp_checkout_attempts (request_key, payload_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE request_key = request_key');
            $insert->execute([$key, $payloadHash]);
            $created = $insert->rowCount() === 1;
            $query = $this->db->prepare('SELECT a.*, o.codigo_orden, o.estado AS order_state, o.expira_en > NOW() AS reservation_active FROM mp_checkout_attempts a LEFT JOIN ordenes o ON o.id = a.orden_id WHERE a.request_key = ? FOR UPDATE');
            $query->execute([$key]);
            $attempt = $query->fetch(PDO::FETCH_ASSOC);
            if (!$attempt || !hash_equals((string) $attempt['payload_hash'], $payloadHash)) {
                throw new RuntimeException('checkout_idempotency_conflict');
            }
            $attempt['created'] = $created;
            $this->db->commit();
            return $attempt;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function attachOrder(string $key, int $orderId, string $internalKey): void
    {
        $this->db->beginTransaction();
        try {
            $update = $this->db->prepare("UPDATE mp_checkout_attempts SET orden_id = ? WHERE request_key = ? AND state = 'processing' AND orden_id IS NULL");
            $update->execute([$orderId, $key]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('No se pudo asociar el intento.');
            }
            $this->db->prepare('UPDATE ordenes SET mp_idempotency_key = ? WHERE id = ?')->execute([$internalKey, $orderId]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function complete(string $key, int $orderId, string $preferenceId, string $paymentUrl): void
    {
        $this->db->beginTransaction();
        try {
            $update = $this->db->prepare("UPDATE mp_checkout_attempts SET state = 'ready', payment_url = ? WHERE request_key = ? AND orden_id = ? AND state = 'processing'");
            $update->execute([$paymentUrl, $key, $orderId]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('No se pudo completar el intento.');
            }
            $this->db->prepare('UPDATE ordenes SET mp_preference_id = ? WHERE id = ?')->execute([$preferenceId, $orderId]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }
}