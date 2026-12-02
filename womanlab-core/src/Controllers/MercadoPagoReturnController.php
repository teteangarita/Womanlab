<?php
declare(strict_types=1);

namespace WomanLab\Controllers;

use PDO;
use Throwable;
use WomanLab\Services\MercadoPagoClient;
use WomanLab\Services\MercadoPagoProcessor;
use WomanLab\Support\ApiResponse;

final class MercadoPagoReturnController
{
    public static function handle(PDO $db): never
    {
        $payload = ApiResponse::input();
        $orderCode = $payload['codigo_orden'] ?? null;
        $paymentId = $payload['payment_id'] ?? null;
        if (!is_string($orderCode) || preg_match('/^ORD-[0-9]{8}-[A-F0-9]{8}$/D', $orderCode) !== 1
            || (!is_string($paymentId) && !is_int($paymentId))
            || preg_match('/^[0-9]{1,18}$/D', (string) $paymentId) !== 1) {
            ApiResponse::fail('invalid_payment_return', 400);
        }

        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin !== '' && !self::isAllowedOrigin($origin, (string) ($_ENV['APP_URL'] ?? ''))) {
            ApiResponse::fail('origin_not_allowed', 403);
        }

        if (!CheckoutController::checkoutEnabled($_ENV)) {
            ApiResponse::fail('payment_verification_unavailable', 503);
        }

        try {
            $client = new MercadoPagoClient((string) $_ENV['MP_ACCESS_TOKEN']);
            $payment = $client->payment((string) $paymentId);
            $order = (new MercadoPagoProcessor($db, $client))->reconcileReturn($orderCode, (string) $paymentId, $payment);
            ApiResponse::json($order);
        } catch (Throwable $error) {
            error_log('Mercado Pago return verification failed: ' . $error->getMessage());
            ApiResponse::fail('payment_verification_pending', 503);
        }
    }

    private static function isAllowedOrigin(string $origin, string $appUrl): bool
    {
        $received = parse_url($origin);
        $expected = parse_url($appUrl);
        if (!is_array($received) || !is_array($expected)) {
            return false;
        }

        $receivedScheme = strtolower((string) ($received['scheme'] ?? ''));
        $expectedScheme = strtolower((string) ($expected['scheme'] ?? ''));
        $receivedPort = $received['port'] ?? ($receivedScheme === 'https' ? 443 : 80);
        $expectedPort = $expected['port'] ?? ($expectedScheme === 'https' ? 443 : 80);
        return $receivedScheme !== '' && $receivedScheme === $expectedScheme
            && strtolower((string) ($received['host'] ?? '')) === strtolower((string) ($expected['host'] ?? ''))
            && $receivedPort === $expectedPort;
    }
}
