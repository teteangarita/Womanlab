<?php
declare(strict_types=1);

namespace WomanLab\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WomanLab\Services\CartService;
use WomanLab\Services\MercadoPagoClient;
use WomanLab\Services\MercadoPagoProcessor;

final class MercadoPagoProcessorTest extends TestCase
{
    private PDO $db;
    private array $order;
    private string $sku;
    private string $token = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private array $events = [];

    protected function setUp(): void
    {
        $dsn = getenv('WOMANLAB_TEST_DSN');
        if (!$dsn) {
            self::markTestSkipped('Configura WOMANLAB_TEST_DSN para ejecutar pruebas MariaDB aisladas.');
        }
        $this->db = new PDO($dsn, getenv('WOMANLAB_TEST_DB_USER') ?: '', getenv('WOMANLAB_TEST_DB_PASSWORD') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->sku = 'mp-test-' . bin2hex(random_bytes(8));
        $this->db->prepare('INSERT INTO productos (sku, nombre, descripcion, precio, stock, activo) VALUES (?, ?, ?, ?, ?, 1)')
            ->execute([$this->sku, 'Producto de prueba', 'Prueba', 12345, 2]);
        $this->order = (new CartService($this->db))->createPendingOrder(
            [['id' => $this->sku, 'cantidad' => 1]],
            ['nombre' => 'Cliente Test', 'email' => 'cliente@example.test', 'telefono' => '+56912345678']
        );
        $this->db->prepare('UPDATE ordenes SET mp_idempotency_key = ? WHERE id = ?')->execute([MercadoPagoClient::uuid(), $this->order['id']]);
    }

    protected function tearDown(): void
    {
        if (!isset($this->db)) {
            return;
        }
        foreach ($this->events as $eventId) {
            $this->db->prepare('DELETE FROM payment_logs WHERE event_id = ?')->execute([$eventId]);
            $this->db->prepare('DELETE FROM mp_webhook_events WHERE id = ?')->execute([$eventId]);
        }
        if (isset($this->order)) {
            $this->db->prepare('DELETE FROM ordenes WHERE id = ?')->execute([$this->order['id']]);
        }
        if (isset($this->sku)) {
            $this->db->prepare('DELETE FROM productos WHERE sku = ?')->execute([$this->sku]);
        }
    }

    public function testRepeatedApprovalDeductsStockOnce(): void
    {
        $processor = new MercadoPagoProcessor($this->db, new MercadoPagoClient('test'));
        $processor->apply($this->event(), $this->token, $this->payment());
        $processor->apply($this->event(), $this->token, $this->payment());
        self::assertSame('PAGADA', $this->state());
        self::assertSame(1, $this->stock());
    }

    public function testApprovedReturnConfirmsOrderAndIsIdempotent(): void
    {
        $payment = $this->payment();
        $processor = $this->processor();
        $processor->reconcileReturn($this->order['codigo_orden'], (string) $payment['id'], $payment);
        $processor->reconcileReturn($this->order['codigo_orden'], (string) $payment['id'], $payment);

        self::assertSame('PAGADA', $this->state());
        self::assertSame(1, $this->stock());
        $requestId = 'return-' . hash('sha256', $this->order['codigo_orden'] . ':' . $payment['id']);
        $query = $this->db->prepare('SELECT id FROM mp_webhook_events WHERE request_id = ?');
        $query->execute([$requestId]);
        $eventId = (int) $query->fetchColumn();
        self::assertGreaterThan(0, $eventId);
        $this->events[] = $eventId;
        $receipt = $this->db->prepare('SELECT status FROM payment_receipts WHERE order_id = ?');
        $receipt->execute([$this->order['id']]);
        self::assertSame('pending', $receipt->fetchColumn());
    }

    public function testReturnRejectsPaymentForAnotherOrder(): void
    {
        $payment = $this->payment();
        $payment['external_reference'] = 'ORD-20261202-ABCDEF01';

        try {
            $this->processor()->reconcileReturn($this->order['codigo_orden'], (string) $payment['id'], $payment);
            self::fail('El retorno no debe confirmar un pago asociado a otro pedido.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('no coincide', $error->getMessage());
        }

        self::assertSame('PENDIENTE', $this->state());
        self::assertSame(2, $this->stock());
    }

    public function testWrongAmountDoesNotCreditOrderAndIsAudited(): void
    {
        $event = $this->event();
        $payment = $this->payment();
        $payment['transaction_amount'] = 1;
        try {
            (new MercadoPagoProcessor($this->db, new MercadoPagoClient('test')))->apply($event, $this->token, $payment);
            self::fail('El monto incorrecto debe rechazarse.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('conciliación', $error->getMessage());
        }
        self::assertSame('PENDIENTE', $this->state());
        self::assertSame(2, $this->stock());
        $query = $this->db->prepare('SELECT COUNT(*) FROM payment_logs WHERE event_id = ?');
        $query->execute([$event['id']]);
        self::assertSame(1, (int) $query->fetchColumn());
    }

    public function testRejectedAttemptCanBeFollowedByApproval(): void
    {
        $processor = new MercadoPagoProcessor($this->db, new MercadoPagoClient('test'));
        $rejected = $this->payment();
        $rejected['status'] = 'rejected';
        $processor->apply($this->event(), $this->token, $rejected);
        self::assertSame('PENDIENTE', $this->state());
        self::assertSame(2, $this->stock());
        $approved = $this->payment();
        $approved['id'] = 123457;
        $processor->apply($this->event('123457'), $this->token, $approved);
        self::assertSame('PAGADA', $this->state());
        self::assertSame(1, $this->stock());
    }

    public function testSecondApprovedPaymentRequiresReconciliation(): void
    {
        $processor = new MercadoPagoProcessor($this->db, new MercadoPagoClient('test'));
        $processor->apply($this->event(), $this->token, $this->payment());
        $duplicate = $this->payment();
        $duplicate['id'] = 123457;
        $duplicate['transaction_amount'] = 12344;
        $event = $this->event('123457');
        $processor->apply($event, $this->token, $duplicate);
        $query = $this->db->prepare('SELECT status FROM payment_logs WHERE event_id = ?');
        $query->execute([$event['id']]);
        self::assertSame('duplicate_requires_refund', $query->fetchColumn());
        self::assertSame('PAGADA', $this->state());
        self::assertSame(1, $this->stock());
    }

    public function testPaidWithoutStockIsRecordedWithoutDeductions(): void
    {
        $this->db->prepare('UPDATE productos SET stock = 0 WHERE sku = ?')->execute([$this->sku]);
        $processor = new MercadoPagoProcessor($this->db, new MercadoPagoClient('test'));
        $event = $this->event();
        $processor->apply($event, $this->token, $this->payment());
        self::assertSame('paid_out_of_stock', $this->state());
        self::assertSame(0, $this->stock());
        $query = $this->db->prepare('SELECT status FROM payment_logs WHERE event_id = ?');
        $query->execute([$event['id']]);
        self::assertSame('paid_out_of_stock', $query->fetchColumn());
        $processor->apply($this->event(), $this->token, $this->payment());
        self::assertSame(0, $this->stock());
    }

    public function testInsufficientStockDoesNotPartiallyDeductOtherProducts(): void
    {
        $otherSku = 'mp-test-other-' . bin2hex(random_bytes(8));
        $this->db->prepare('INSERT INTO productos (sku, nombre, descripcion, precio, stock, activo) VALUES (?, ?, ?, ?, ?, 1)')
            ->execute([$otherSku, 'Otro producto', 'Prueba', 100, 2]);
        $otherId = (int) $this->db->lastInsertId();
        try {
            $this->db->prepare('INSERT INTO orden_items (orden_id, producto_id, cantidad, precio_unitario) VALUES (?, ?, 1, 100)')
                ->execute([$this->order['id'], $otherId]);
            $this->db->prepare('UPDATE ordenes SET monto_total = 12445 WHERE id = ?')->execute([$this->order['id']]);
            $this->db->prepare('UPDATE productos SET stock = 0 WHERE id = ?')->execute([$otherId]);
            $payment = $this->payment();
            $payment['transaction_amount'] = 12445;
            (new MercadoPagoProcessor($this->db, new MercadoPagoClient('test')))->apply($this->event(), $this->token, $payment);
            self::assertSame('paid_out_of_stock', $this->state());
            self::assertSame(2, $this->stock());
            $query = $this->db->prepare('SELECT stock FROM productos WHERE id = ?');
            $query->execute([$otherId]);
            self::assertSame(0, (int) $query->fetchColumn());
        } finally {
            $this->db->prepare('DELETE FROM orden_items WHERE orden_id = ? AND producto_id = ?')->execute([$this->order['id'], $otherId]);
            $this->db->prepare('DELETE FROM productos WHERE id = ?')->execute([$otherId]);
        }
    }

    public function testRefundMarksOrderRefundedWithoutRestockingAndIsAudited(): void
    {
        $processor = $this->processor();
        $processor->apply($this->event(), $this->token, $this->payment());
        $refunded = $this->payment();
        $refunded['status'] = 'refunded';
        $event = $this->event();
        $processor->apply($event, $this->token, $refunded);
        self::assertSame('refunded', $this->state());
        self::assertSame(1, $this->stock());
        $query = $this->db->prepare('SELECT status FROM payment_logs WHERE event_id = ?');
        $query->execute([$event['id']]);
        self::assertSame('refunded', $query->fetchColumn());
    }

    public function testChargebackMarksOrderRefunded(): void
    {
        $processor = $this->processor();
        $processor->apply($this->event(), $this->token, $this->payment());
        $chargeback = $this->payment();
        $chargeback['status'] = 'charged_back';
        $processor->apply($this->event(), $this->token, $chargeback);
        self::assertSame('refunded', $this->state());
        self::assertSame(1, $this->stock());
    }

    public function testRefundOfDuplicatePaymentDoesNotChangePaidOrder(): void
    {
        $processor = $this->processor();
        $processor->apply($this->event(), $this->token, $this->payment());
        $other = $this->payment();
        $other['id'] = 123457;
        $other['status'] = 'refunded';
        $processor->apply($this->event('123457'), $this->token, $other);
        self::assertSame('PAGADA', $this->state());
    }

    public function testDocumentIsIssuedAfterConfirmation(): void
    {
        $calls = 0;
        $processor = $this->processor(function (array $order, array $items) use (&$calls): array {
            ++$calls;
            self::assertSame($this->order['codigo_orden'], $order['codigo_orden']);
            self::assertCount(1, $items);
            return ['folio' => 'F-100'];
        });
        $processor->apply($this->event(), $this->token, $this->payment());
        $processor->apply($this->event(), $this->token, $this->payment());
        self::assertSame(1, $calls);
        self::assertSame(['EMITIDO', 'F-100'], $this->dte());
    }

    public function testApprovedPaymentQueuesAndSendsReceiptOnlyOnce(): void
    {
        $calls = 0;
        $processor = $this->processor(null, function (array $order, array $items) use (&$calls): void {
            ++$calls;
            self::assertSame($this->order['codigo_orden'], $order['codigo_orden']);
            self::assertSame('cliente@example.test', $order['cliente_email']);
            self::assertCount(1, $items);
        });
        $processor->apply($this->event(), $this->token, $this->payment());

        self::assertSame(1, $processor->processPendingReceipts());
        self::assertSame(0, $processor->processPendingReceipts());
        self::assertSame(1, $calls);
        $query = $this->db->prepare('SELECT status, sent_at FROM payment_receipts WHERE order_id = ?');
        $query->execute([$this->order['id']]);
        self::assertSame('sent', $query->fetch()['status']);
    }

    public function testFailedReceiptDeliveryIsQueuedForRetry(): void
    {
        $calls = 0;
        $processor = $this->processor(null, static function () use (&$calls): void {
            ++$calls;
            if ($calls === 1) {
                throw new RuntimeException('Mail provider unavailable');
            }
        });
        $processor->apply($this->event(), $this->token, $this->payment());

        self::assertSame(0, $processor->processPendingReceipts());
        $this->db->prepare('UPDATE payment_receipts SET available_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE order_id = ?')
            ->execute([$this->order['id']]);
        self::assertSame(1, $processor->processPendingReceipts());
        self::assertSame(2, $calls);
        $query = $this->db->prepare('SELECT status, last_error FROM payment_receipts WHERE order_id = ?');
        $query->execute([$this->order['id']]);
        self::assertSame('sent', $query->fetch()['status']);
    }

    public function testDocumentFailureDoesNotRollBackPaymentOrStock(): void
    {
        $processor = $this->processor(static function (): array {
            throw new RuntimeException('DTE provider timeout');
        });
        $event = $this->event();
        $processor->apply($event, $this->token, $this->payment());
        self::assertSame('PAGADA', $this->state());
        self::assertSame(1, $this->stock());
        self::assertSame(['pending_retry', null], $this->dte());
        $query = $this->db->prepare('SELECT processed_at FROM mp_webhook_events WHERE id = ?');
        $query->execute([$event['id']]);
        self::assertNotNull($query->fetchColumn());
    }

    public function testNoDocumentIsIssuedWhenPaidOutOfStock(): void
    {
        $this->db->prepare('UPDATE productos SET stock = 0 WHERE sku = ?')->execute([$this->sku]);
        $calls = 0;
        $this->processor(function () use (&$calls): array {
            ++$calls;
            return [];
        })->apply($this->event(), $this->token, $this->payment());
        self::assertSame(0, $calls);
        self::assertSame([null, null], $this->dte());
    }

    public function testExpiredOrderCannotBeAutomaticallyCredited(): void
    {
        $this->db->prepare('UPDATE ordenes SET expira_en = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?')->execute([$this->order['id']]);
        try {
            (new MercadoPagoProcessor($this->db, new MercadoPagoClient('test')))->apply($this->event(), $this->token, $this->payment());
            self::fail('El pago tardío debe requerir conciliación.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('conciliación', $error->getMessage());
        }
        self::assertSame('PENDIENTE', $this->state());
        self::assertSame(2, $this->stock());
    }

    public function testExpiredOrderWithoutStockIsFlaggedForPriorityReview(): void
    {
        $this->db->prepare("UPDATE ordenes SET estado = 'ANULADA', expira_en = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id = ?")->execute([$this->order['id']]);
        $this->db->prepare('UPDATE productos SET stock = 0 WHERE sku = ?')->execute([$this->sku]);
        (new MercadoPagoProcessor($this->db, new MercadoPagoClient('test')))->apply($this->event(), $this->token, $this->payment());
        self::assertSame('paid_out_of_stock', $this->state());
        self::assertSame(0, $this->stock());
    }

    private function processor(?callable $issuer = null, ?callable $receiptMailer = null): MercadoPagoProcessor
    {
        return new MercadoPagoProcessor(
            $this->db,
            new MercadoPagoClient('test'),
            $issuer ?? static fn (): array => ['folio' => 'F-1'],
            $receiptMailer
        );
    }

    private function dte(): array
    {
        $query = $this->db->prepare('SELECT dte_estado, dte_referencia FROM ordenes WHERE id = ?');
        $query->execute([$this->order['id']]);
        return array_values($query->fetch());
    }

    private function event(string $paymentId = '123456'): array
    {
        $payload = json_encode(['type' => 'payment', 'data' => ['id' => $paymentId]], JSON_THROW_ON_ERROR);
        $this->db->prepare('INSERT INTO mp_webhook_events (request_id, payment_id, raw_payload, lock_token) VALUES (?, ?, ?, ?)')
            ->execute([bin2hex(random_bytes(16)), $paymentId, $payload, $this->token]);
        $id = (int) $this->db->lastInsertId();
        $this->events[] = $id;
        return ['id' => $id, 'payment_id' => $paymentId, 'raw_payload' => $payload];
    }

    private function payment(): array
    {
        return ['id' => 123456, 'status' => 'approved', 'status_detail' => 'accredited',
            'external_reference' => $this->order['codigo_orden'], 'transaction_amount' => 12345, 'currency_id' => 'CLP'];
    }

    private function state(): string
    {
        $query = $this->db->prepare('SELECT estado FROM ordenes WHERE id = ?');
        $query->execute([$this->order['id']]);
        return (string) $query->fetchColumn();
    }

    private function stock(): int
    {
        $query = $this->db->prepare('SELECT stock FROM productos WHERE sku = ?');
        $query->execute([$this->sku]);
        return (int) $query->fetchColumn();
    }
}