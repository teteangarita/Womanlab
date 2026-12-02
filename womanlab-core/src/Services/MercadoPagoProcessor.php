<?php
declare(strict_types=1);

namespace WomanLab\Services;

use PDO;
use RuntimeException;
use Throwable;

final class MercadoPagoProcessor
{
    /** @var callable(array, array): array */
    private $documentIssuer;
    /** @var callable(array, array): void */
    private $receiptMailer;

    public function __construct(
        private readonly PDO $db,
        private readonly MercadoPagoClient $client,
        ?callable $documentIssuer = null,
        ?callable $receiptMailer = null
    ) {
        $this->documentIssuer = $documentIssuer
            ?? static fn (array $order, array $items): array => (new TuuClient())->issueDocument($order, $items);
        $this->receiptMailer = $receiptMailer
            ?? static function (array $order, array $items): void {
                (new Mailer())->sendPaymentReceipt($order, $items);
            };
    }

    public function run(int $limit = 50): int
    {
        $events = $this->db->query("SELECT id FROM mp_webhook_events WHERE processed_at IS NULL AND available_at <= NOW() AND (locked_until IS NULL OR locked_until < NOW()) ORDER BY id LIMIT " . max(1, min($limit, 500)))->fetchAll(PDO::FETCH_COLUMN);
        $processed = 0;
        foreach ($events as $eventId) {
            if ($this->processEvent((int) $eventId)) {
                ++$processed;
            }
        }
        $this->processPendingReceipts();
        return $processed;
    }

    public function processReturn(string $orderCode, string $paymentId): array
    {
        if (preg_match('/^ORD-[0-9]{8}-[A-F0-9]{8}$/D', $orderCode) !== 1
            || preg_match('/^[0-9]{1,18}$/D', $paymentId) !== 1) {
            throw new RuntimeException('Datos del pago de retorno inválidos.');
        }

        $order = $this->orderStatus($orderCode);
        if (in_array($order['estado'], ['PAGADA', 'paid_out_of_stock', 'refunded'], true)) {
            return $order;
        }

        $payment = $this->client->payment($paymentId);
        if ((string) ($payment['id'] ?? '') !== $paymentId
            || (string) ($payment['external_reference'] ?? '') !== $orderCode) {
            throw new RuntimeException('El pago no coincide con el pedido de retorno.');
        }

        $eventQuery = $this->db->prepare(
            'SELECT id FROM mp_webhook_events WHERE payment_id = ? AND processed_at IS NULL ORDER BY id LIMIT 1'
        );
        $eventQuery->execute([$paymentId]);
        $eventId = $eventQuery->fetchColumn();
        if ($eventId !== false) {
            $this->processEvent((int) $eventId, $payment);
            return $this->orderStatus($orderCode);
        }

        return $this->reconcileReturn($orderCode, $paymentId, $payment);
    }

    private function processEvent(int $eventId, ?array $payment = null): bool
    {
        $token = bin2hex(random_bytes(16));
        $claim = $this->db->prepare(
            'UPDATE mp_webhook_events
             SET lock_token = ?, locked_until = DATE_ADD(NOW(), INTERVAL 2 MINUTE), attempts = attempts + 1
             WHERE id = ? AND processed_at IS NULL AND available_at <= NOW()
               AND (locked_until IS NULL OR locked_until < NOW())'
        );
        $claim->execute([$token, $eventId]);
        if ($claim->rowCount() !== 1) {
            return false;
        }

        try {
            $query = $this->db->prepare('SELECT * FROM mp_webhook_events WHERE id = ? AND lock_token = ?');
            $query->execute([$eventId, $token]);
            $event = $query->fetch(PDO::FETCH_ASSOC);
            if (!$event) {
                throw new RuntimeException('Evento no disponible.');
            }
            $payment ??= $this->client->payment((string) $event['payment_id']);
            $this->apply($event, $token, $payment);
            return true;
        } catch (Throwable $error) {
            error_log('Mercado Pago event ' . $eventId . ' failed: ' . $error->getMessage());
            $retry = $this->db->prepare(
                'UPDATE mp_webhook_events
                 SET last_error = ?, available_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE),
                     locked_until = NULL, lock_token = NULL
                 WHERE id = ? AND lock_token = ? AND processed_at IS NULL'
            );
            $retry->execute([substr($error->getMessage(), 0, 255), $eventId, $token]);
            return false;
        }
    }

    public function processPendingReceipts(int $limit = 50): int
    {
        $limit = max(1, min($limit, 500));
        $query = $this->db->prepare(
            "SELECT r.order_id FROM payment_receipts r
             JOIN ordenes o ON o.id = r.order_id
             WHERE o.estado IN ('PAGADA', 'paid_out_of_stock')
               AND ((r.status = 'pending' AND r.available_at <= NOW())
                 OR (r.status = 'sending' AND r.locked_until < NOW()))
             ORDER BY r.available_at LIMIT ?"
        );
        $query->bindValue(1, $limit, PDO::PARAM_INT);
        $query->execute();
        $orderIds = $query->fetchAll(PDO::FETCH_COLUMN);
        $sent = 0;

        foreach ($orderIds as $orderId) {
            $claim = $this->db->prepare(
                "UPDATE payment_receipts SET status = 'sending', attempts = attempts + 1,
                    locked_until = DATE_ADD(NOW(), INTERVAL 10 MINUTE)
                 WHERE order_id = ?
                   AND ((status = 'pending' AND available_at <= NOW())
                     OR (status = 'sending' AND locked_until < NOW()))"
            );
            $claim->execute([(int) $orderId]);
            if ($claim->rowCount() !== 1) {
                continue;
            }

            try {
                $orderQuery = $this->db->prepare(
                    'SELECT codigo_orden, cliente_nombre, cliente_email, monto_total, estado, mp_payment_id
                     FROM ordenes WHERE id = ? LIMIT 1'
                );
                $orderQuery->execute([(int) $orderId]);
                $order = $orderQuery->fetch(PDO::FETCH_ASSOC);
                $itemsQuery = $this->db->prepare(
                    'SELECT p.nombre, oi.cantidad, oi.precio_unitario
                     FROM orden_items oi JOIN productos p ON p.id = oi.producto_id
                     WHERE oi.orden_id = ? ORDER BY p.id'
                );
                $itemsQuery->execute([(int) $orderId]);
                $items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);
                if (!$order || $items === []) {
                    throw new RuntimeException('No se encontraron los datos del pedido para enviar el comprobante.');
                }

                ($this->receiptMailer)($order, $items);
                $complete = $this->db->prepare(
                    "UPDATE payment_receipts SET status = 'sent', sent_at = NOW(), locked_until = NULL, last_error = NULL
                     WHERE order_id = ? AND status = 'sending'"
                );
                $complete->execute([(int) $orderId]);
                ++$sent;
            } catch (Throwable $error) {
                $retry = $this->db->prepare(
                    "UPDATE payment_receipts SET status = 'pending', available_at = DATE_ADD(NOW(), INTERVAL 1 MINUTE),
                        locked_until = NULL, last_error = ?
                     WHERE order_id = ? AND status = 'sending'"
                );
                $retry->execute([substr($error->getMessage(), 0, 255), (int) $orderId]);
                error_log('Payment receipt delivery failed for order ' . $orderId . ': ' . $error->getMessage());
            }
        }

        return $sent;
    }

    public function reconcileReturn(string $orderCode, string $paymentId, array $payment): array
    {
        if (preg_match('/^ORD-[0-9]{8}-[A-F0-9]{8}$/D', $orderCode) !== 1
            || preg_match('/^[0-9]{1,18}$/D', $paymentId) !== 1
            || (string) ($payment['id'] ?? '') !== $paymentId
            || (string) ($payment['external_reference'] ?? '') !== $orderCode) {
            throw new RuntimeException('El pago no coincide con el pedido de retorno.');
        }

        $orderQuery = $this->db->prepare('SELECT estado, mp_payment_id FROM ordenes WHERE codigo_orden = ? LIMIT 1');
        $orderQuery->execute([$orderCode]);
        $order = $orderQuery->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            throw new RuntimeException('El pedido de retorno no existe.');
        }
        if (($payment['status'] ?? '') !== 'approved'
            || ($order['estado'] === 'PAGADA' && (string) $order['mp_payment_id'] === $paymentId)) {
            return $this->orderStatus($orderCode);
        }

        $requestId = 'return-' . hash('sha256', $orderCode . ':' . $paymentId);
        $rawPayload = json_encode([
            'type' => 'payment',
            'data' => ['id' => $paymentId],
            'source' => 'verified_return',
        ], JSON_THROW_ON_ERROR);
        $token = bin2hex(random_bytes(16));

        $this->db->beginTransaction();
        try {
            $insert = $this->db->prepare(
                'INSERT INTO mp_webhook_events (request_id, payment_id, raw_payload) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE request_id = VALUES(request_id)'
            );
            $insert->execute([$requestId, $paymentId, $rawPayload]);
            $eventQuery = $this->db->prepare('SELECT id, processed_at FROM mp_webhook_events WHERE request_id = ? FOR UPDATE');
            $eventQuery->execute([$requestId]);
            $storedEvent = $eventQuery->fetch(PDO::FETCH_ASSOC);
            if (!$storedEvent || $storedEvent['processed_at'] !== null) {
                $this->db->commit();
                return $this->orderStatus($orderCode);
            }

            $claim = $this->db->prepare(
                'UPDATE mp_webhook_events
                 SET lock_token = ?, locked_until = DATE_ADD(NOW(), INTERVAL 2 MINUTE), attempts = attempts + 1
                 WHERE id = ? AND processed_at IS NULL AND available_at <= NOW()
                   AND (locked_until IS NULL OR locked_until < NOW())'
            );
            $claim->execute([$token, $storedEvent['id']]);
            if ($claim->rowCount() !== 1) {
                $this->db->commit();
                return $this->orderStatus($orderCode);
            }

            $eventQuery = $this->db->prepare('SELECT id, payment_id, raw_payload FROM mp_webhook_events WHERE id = ? AND lock_token = ?');
            $eventQuery->execute([$storedEvent['id'], $token]);
            $event = $eventQuery->fetch(PDO::FETCH_ASSOC);
            if (!$event) {
                throw new RuntimeException('No se pudo reservar la confirmación de retorno.');
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }

        try {
            $this->apply($event, $token, $payment);
        } catch (Throwable $error) {
            $retry = $this->db->prepare(
                'UPDATE mp_webhook_events
                 SET last_error = ?, available_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE),
                     locked_until = NULL, lock_token = NULL
                 WHERE id = ? AND lock_token = ? AND processed_at IS NULL'
            );
            $retry->execute([substr($error->getMessage(), 0, 255), $event['id'], $token]);
            throw $error;
        }

        return $this->orderStatus($orderCode);
    }

    private function orderStatus(string $orderCode): array
    {
        $query = $this->db->prepare(
            'SELECT codigo_orden, monto_total, estado, actualizado_en FROM ordenes WHERE codigo_orden = ? LIMIT 1'
        );
        $query->execute([$orderCode]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            throw new RuntimeException('El pedido de retorno no existe.');
        }
        return $order;
    }

    public function apply(array $event, string $token, array $payment): void
    {
        $paymentId = (string) ($payment['id'] ?? '');
        $status = (string) ($payment['status'] ?? '');
        $detail = (string) ($payment['status_detail'] ?? '');
        $reference = (string) ($payment['external_reference'] ?? '');
        $amount = $payment['transaction_amount'] ?? null;
        if ($paymentId !== (string) $event['payment_id'] || $status === '' || strlen($status) > 64
            || strlen($detail) > 255 || preg_match('/^ORD-[0-9]{8}-[A-F0-9]{8}$/D', $reference) !== 1
            || (!is_int($amount) && !is_float($amount)) || ($payment['currency_id'] ?? '') !== 'CLP') {
            throw new RuntimeException('Datos del pago inválidos o no verificables.');
        }
        $audit = json_encode(['notification' => json_decode((string) $event['raw_payload'], true, 32, JSON_THROW_ON_ERROR),
            'payment' => ['id' => $paymentId, 'status' => $status, 'status_detail' => $detail,
                'external_reference' => $reference, 'transaction_amount' => $amount, 'currency_id' => 'CLP']], JSON_THROW_ON_ERROR);
        $log = $this->db->prepare('INSERT INTO payment_logs (event_id, mp_payment_id, status, status_detail, raw_payload) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), status_detail = VALUES(status_detail), raw_payload = VALUES(raw_payload)');
        $log->execute([$event['id'], $paymentId, $status, $detail, $audit]);
        $alert = null;
        $confirmedOrderId = null;
        try {
            $this->db->beginTransaction();
            $lock = $this->db->prepare('SELECT id FROM mp_webhook_events WHERE id = ? AND lock_token = ? AND processed_at IS NULL FOR UPDATE');
            $lock->execute([$event['id'], $token]);
            if (!$lock->fetchColumn()) {
                throw new RuntimeException('Evento reclamado por otro trabajador.');
            }
            $query = $this->db->prepare('SELECT id, codigo_orden, monto_total, estado, mp_payment_id, mp_idempotency_key, expira_en > NOW() AS reservation_active FROM ordenes WHERE codigo_orden = ? FOR UPDATE');
            $query->execute([$reference]);
            $order = $query->fetch(PDO::FETCH_ASSOC);
            if (!$order || !hash_equals((string) $order['codigo_orden'], $reference) || !$order['mp_idempotency_key']) {
                throw new RuntimeException('Orden o monto no coinciden; requiere conciliación.');
            }
            $duplicate = $status === 'approved' && in_array($order['estado'], ['PAGADA', 'paid_out_of_stock', 'refunded'], true)
                && (string) $order['mp_payment_id'] !== $paymentId;
            if (!$duplicate && (float) $amount !== (float) $order['monto_total']) {
                throw new RuntimeException('Orden o monto no coinciden; requiere conciliación.');
            }
            $this->db->prepare('UPDATE payment_logs SET orden_id = ? WHERE event_id = ?')->execute([$order['id'], $event['id']]);
            if ($status === 'approved' && in_array($order['estado'], ['PAGADA', 'paid_out_of_stock', 'refunded'], true)) {
                if ((string) $order['mp_payment_id'] !== $paymentId) {
                    $this->db->prepare("UPDATE payment_logs SET status = 'duplicate_requires_refund' WHERE event_id = ?")->execute([$event['id']]);
                    $alert = 'duplicate_requires_refund';
                } elseif ($order['estado'] === 'paid_out_of_stock') {
                    $this->db->prepare("UPDATE payment_logs SET status = 'paid_out_of_stock' WHERE event_id = ?")->execute([$event['id']]);
                }
            } elseif ($status === 'approved') {
                if ($order['estado'] !== 'PENDIENTE' && !($order['estado'] === 'ANULADA' && !(int) $order['reservation_active'])) {
                    throw new RuntimeException('Pago aprobado con orden vencida o conflicto; requiere conciliación.');
                } else {
                    $items = $this->db->prepare('SELECT oi.producto_id, oi.cantidad, p.stock FROM orden_items oi JOIN productos p ON p.id = oi.producto_id WHERE oi.orden_id = ? ORDER BY p.sku FOR UPDATE');
                    $items->execute([$order['id']]);
                    $rows = $items->fetchAll(PDO::FETCH_ASSOC);
                    if ($rows === []) {
                        throw new RuntimeException('Orden sin artículos; requiere conciliación.');
                    }
                    $available = true;
                    foreach ($rows as $item) {
                        if ((int) $item['stock'] < (int) $item['cantidad']) {
                            $available = false;
                            break;
                        }
                    }
                    if (!$available) {
                        $this->db->prepare("UPDATE ordenes SET estado = 'paid_out_of_stock', mp_payment_id = ? WHERE id = ?")->execute([$paymentId, $order['id']]);
                        $this->db->prepare("UPDATE payment_logs SET status = 'paid_out_of_stock' WHERE event_id = ?")->execute([$event['id']]);
                        $this->db->prepare('INSERT IGNORE INTO payment_receipts (order_id) VALUES (?)')->execute([$order['id']]);
                        $alert = 'paid_out_of_stock';
                    } else {
                        if (!(int) $order['reservation_active']) {
                            throw new RuntimeException('Pago aprobado con orden vencida o conflicto; requiere conciliación.');
                        }
                        $stock = $this->db->prepare('UPDATE productos SET stock = stock - ? WHERE id = ? AND stock >= ?');
                        foreach ($rows as $item) {
                            $stock->execute([(int) $item['cantidad'], (int) $item['producto_id'], (int) $item['cantidad']]);
                            if ($stock->rowCount() !== 1) {
                                throw new RuntimeException('No se pudo actualizar el stock.');
                            }
                        }
                        $this->db->prepare("UPDATE ordenes SET estado = 'PAGADA', mp_payment_id = ?, dte_estado = 'pending_retry' WHERE id = ?")->execute([$paymentId, $order['id']]);
                        $this->db->prepare('INSERT IGNORE INTO payment_receipts (order_id) VALUES (?)')->execute([$order['id']]);
                        $confirmedOrderId = (int) $order['id'];
                    }
                }
            } elseif (in_array($status, ['refunded', 'charged_back'], true) && in_array($order['estado'], ['PAGADA', 'paid_out_of_stock'], true)
                && (string) $order['mp_payment_id'] === $paymentId) {
                $this->db->prepare("UPDATE ordenes SET estado = 'refunded' WHERE id = ?")->execute([$order['id']]);
                $alert = 'payment_' . $status;
            }
            $done = $this->db->prepare('UPDATE mp_webhook_events SET processed_at = NOW(), lock_token = NULL, locked_until = NULL, last_error = NULL WHERE id = ? AND lock_token = ?');
            $done->execute([$event['id'], $token]);
            $this->db->commit();
            if ($alert !== null) {
                error_log('CRITICAL Mercado Pago ' . $alert . ' order=' . $reference . ' payment=' . $paymentId . ' event=' . $event['id']);
            }
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        if ($confirmedOrderId !== null) {
            $this->issueDocument($confirmedOrderId);
        }
    }

    // Corre tras el commit: un fallo del DTE nunca revierte pago ni stock.
    private function issueDocument(int $orderId): void
    {
        try {
            $claim = $this->db->prepare("UPDATE ordenes SET dte_estado = 'EMITIENDO' WHERE id = ? AND estado = 'PAGADA' AND dte_estado = 'pending_retry'");
            $claim->execute([$orderId]);
            if ($claim->rowCount() !== 1) {
                return;
            }
            $query = $this->db->prepare('SELECT * FROM ordenes WHERE id = ?');
            $query->execute([$orderId]);
            $order = $query->fetch(PDO::FETCH_ASSOC);
            $itemsQuery = $this->db->prepare(
                'SELECT oi.producto_id, oi.cantidad, oi.precio_unitario, p.sku, p.nombre
                 FROM orden_items oi JOIN productos p ON p.id = oi.producto_id WHERE oi.orden_id = ? ORDER BY p.id'
            );
            $itemsQuery->execute([$orderId]);
            $document = ($this->documentIssuer)($order, $itemsQuery->fetchAll(PDO::FETCH_ASSOC));
            $this->db->prepare("UPDATE ordenes SET dte_estado = 'EMITIDO', dte_referencia = ? WHERE id = ? AND dte_estado = 'EMITIENDO'")
                ->execute([$document['id'] ?? $document['folio'] ?? null, $orderId]);
        } catch (Throwable $error) {
            error_log('DTE emission failed for order ' . $orderId . ': ' . $error->getMessage());
            try {
                $this->db->prepare("UPDATE ordenes SET dte_estado = 'pending_retry' WHERE id = ? AND dte_estado = 'EMITIENDO'")->execute([$orderId]);
            } catch (Throwable $inner) {
                error_log('DTE state reset failed for order ' . $orderId . ': ' . $inner->getMessage());
            }
        }
    }
}