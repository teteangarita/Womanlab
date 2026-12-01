<?php
declare(strict_types=1);

namespace WomanLab\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WomanLab\Services\CartService;
use WomanLab\Services\MercadoPagoCheckoutAttempt;
use WomanLab\Services\MercadoPagoClient;

final class MercadoPagoCheckoutAttemptTest extends TestCase
{
    private PDO $db;
    private string $key;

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
        $this->key = MercadoPagoClient::uuid();
    }

    protected function tearDown(): void
    {
        if (isset($this->db, $this->key)) {
            $this->db->prepare('DELETE FROM mp_checkout_attempts WHERE request_key = ?')->execute([$this->key]);
        }
    }

    public function testRetryClaimsOnlyOnceAndRejectsDifferentPayload(): void
    {
        $service = new MercadoPagoCheckoutAttempt($this->db);
        $hash = hash('sha256', 'same payload');
        self::assertTrue($service->claim($this->key, $hash)['created']);
        $retry = $service->claim($this->key, $hash);
        self::assertFalse($retry['created']);
        self::assertSame('processing', $retry['state']);
        $this->expectException(RuntimeException::class);
        $service->claim($this->key, hash('sha256', 'different payload'));
    }

    public function testCompletedAttemptReturnsTheSamePreferenceOnRetry(): void
    {
        $sku = 'mp-attempt-' . bin2hex(random_bytes(8));
        $this->db->prepare('INSERT INTO productos (sku, nombre, descripcion, precio, stock, activo) VALUES (?, ?, ?, ?, ?, 1)')
            ->execute([$sku, 'Producto', 'Prueba', 100, 1]);
        $order = null;
        try {
            $service = new MercadoPagoCheckoutAttempt($this->db);
            $hash = hash('sha256', 'payload');
            self::assertTrue($service->claim($this->key, $hash)['created']);
            $order = (new CartService($this->db))->createPendingOrder(
                [['id' => $sku, 'cantidad' => 1]],
                ['nombre' => 'Cliente Test', 'email' => 'test@example.test', 'telefono' => '+56912345678']
            );
            $service->attachOrder($this->key, $order['id'], MercadoPagoClient::uuid());
            $service->complete($this->key, $order['id'], 'preference-1', 'https://mercadopago.cl/checkout');
            $retry = $service->claim($this->key, $hash);
            self::assertFalse($retry['created']);
            self::assertSame('ready', $retry['state']);
            self::assertSame($order['codigo_orden'], $retry['codigo_orden']);
            self::assertSame('PENDIENTE', $retry['order_state']);
            self::assertSame('https://mercadopago.cl/checkout', $retry['payment_url']);
            self::assertSame(1, (int) $retry['reservation_active']);
        } finally {
            $this->db->prepare('DELETE FROM mp_checkout_attempts WHERE request_key = ?')->execute([$this->key]);
            if ($order !== null) {
                $this->db->prepare('DELETE FROM ordenes WHERE id = ?')->execute([$order['id']]);
            }
            $this->db->prepare('DELETE FROM productos WHERE sku = ?')->execute([$sku]);
        }
    }
}