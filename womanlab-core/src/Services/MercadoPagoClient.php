<?php
declare(strict_types=1);

namespace WomanLab\Services;

use DateTimeImmutable;
use DateTimeZone;
use MercadoPago\Client\Common\RequestOptions;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Net\MPResource;
use RuntimeException;
use Throwable;

/**
 * Wrapper over the official Mercado Pago PHP SDK (mercadopago/dx-php).
 */
final class MercadoPagoClient
{
    private const CONNECTION_TIMEOUT_MS = 15000;

    public function __construct(private readonly string $accessToken)
    {
        if ($accessToken === '') {
            throw new RuntimeException('Mercado Pago no configurado.');
        }
        MercadoPagoConfig::setAccessToken($accessToken);
        MercadoPagoConfig::setRuntimeEnviroment(MercadoPagoConfig::SERVER);
    }

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public function createPreference(array $order, string $appUrl, ?string $idempotencyKey = null): array
    {
        $payload = self::preferencePayload($order, $appUrl);
        return $this->call(fn (RequestOptions $options) => (new PreferenceClient())->create($payload, $options), $idempotencyKey);
    }

    public static function preferencePayload(array $order, string $appUrl, ?DateTimeImmutable $now = null): array
    {
        $base = rtrim($appUrl, '/');
        if (!str_starts_with($base, 'https://')) {
            throw new RuntimeException('APP_URL debe usar HTTPS para Mercado Pago.');
        }
        $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('UTC'));
        $reservationExpiry = new DateTimeImmutable($order['expira_en']);
        $expiry = min($reservationExpiry, $now->modify('+30 minutes'));
        if ($expiry <= $now) {
            throw new RuntimeException('La reserva de la orden ha vencido.');
        }
        $returnUrl = $base . '/pago/resultado.php?codigo_orden=' . rawurlencode($order['codigo_orden']);
        return [
            'items' => array_map(static fn (array $item): array => [
                'id' => $item['sku'], 'title' => $item['nombre'], 'quantity' => $item['cantidad'],
                'currency_id' => 'CLP', 'unit_price' => $item['precio_unitario'],
            ], $order['items']),
            'external_reference' => $order['codigo_orden'],
            'notification_url' => $base . '/api/webhook_mercadopago.php?source_news=webhooks',
            'auto_return' => 'approved',
            'back_urls' => ['success' => $returnUrl, 'pending' => $returnUrl, 'failure' => $returnUrl],
            'expires' => true,
            'expiration_date_from' => $now->format('Y-m-d\TH:i:sP'),
            'expiration_date_to' => $expiry->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP'),
        ];
    }

    public function payment(string $paymentId): array
    {
        if (preg_match('/^[0-9]{1,18}$/D', $paymentId) !== 1) {
            throw new RuntimeException('Identificador de pago inválido.');
        }
        return $this->call(fn (RequestOptions $options) => (new PaymentClient())->get((int) $paymentId, $options));
    }

    /**
     * @param callable(RequestOptions): MPResource $operation
     */
    private function call(callable $operation, ?string $idempotencyKey = null): array
    {
        $options = new RequestOptions($this->accessToken, self::CONNECTION_TIMEOUT_MS);
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $options->setCustomHeaders(['X-Idempotency-Key: ' . $idempotencyKey]);
        }
        try {
            $resource = $operation($options);
        } catch (MPApiException $error) {
            throw new RuntimeException('Error de Mercado Pago (HTTP ' . $error->getStatusCode() . ').', 0, $error);
        } catch (Throwable $error) {
            throw new RuntimeException('Error de conexión con Mercado Pago (' . $error::class . ').', 0, $error);
        }
        $result = $resource->getResponse()->getContent();
        if (!is_array($result) || $result === []) {
            throw new RuntimeException('Respuesta inválida de Mercado Pago.');
        }
        return $result;
    }
}
