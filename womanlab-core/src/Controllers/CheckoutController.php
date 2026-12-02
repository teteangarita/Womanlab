<?php
declare(strict_types=1);

namespace WomanLab\Controllers;

use PDO;
use Throwable;
use WomanLab\Services\CartService;
use WomanLab\Services\CheckoutException;
use WomanLab\Services\MercadoPagoClient;
use WomanLab\Services\MercadoPagoCheckoutAttempt;
use WomanLab\Support\ApiResponse;
use WomanLab\Support\Auth;
use WomanLab\Support\DebugLog;

final class CheckoutController
{
    public static function checkoutEnabled(array $env): bool
    {
        return ($env['MP_CHECKOUT_ENABLED'] ?? '') === '1'
            && !empty($env['MP_ACCESS_TOKEN'])
            && !empty($env['MP_WEBHOOK_SECRET']);
    }

    public static function create(PDO $db): never
    {
        try {
            DebugLog::write('CHECKOUT 1 recibido', [
                'method' => $_SERVER['REQUEST_METHOD'] ?? null,
                'uri' => $_SERVER['REQUEST_URI'] ?? null,
                'origin' => $_SERVER['HTTP_ORIGIN'] ?? null,
                'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'APP_URL' => $_ENV['APP_URL'] ?? null,
                'APP_ENV' => $_ENV['APP_ENV'] ?? null,
                'enabled' => self::checkoutEnabled($_ENV),
            ]);
            if (!self::checkoutEnabled($_ENV)) {
                ApiResponse::json(['error' => 'payment_not_available', 'message' => 'El pago en línea aún no está habilitado.'], 503);
            }
            $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
            if ($origin !== '') {
                $expected = parse_url($_ENV['APP_URL'] ?? '');
                $received = parse_url($origin);
                $expectedScheme = strtolower((string) ($expected['scheme'] ?? ''));
                $receivedScheme = strtolower((string) ($received['scheme'] ?? ''));
                $expectedPort = $expected['port'] ?? ($expectedScheme === 'https' ? 443 : 80);
                $receivedPort = $received['port'] ?? ($receivedScheme === 'https' ? 443 : 80);
                if ($expectedScheme === '' || $receivedScheme !== $expectedScheme
                    || strtolower((string) ($received['host'] ?? '')) !== strtolower((string) ($expected['host'] ?? ''))
                    || $receivedPort !== $expectedPort) {
                    ApiResponse::fail('origin_not_allowed', 403);
                }
            }
            $user = Auth::requireRole();
            if (($user['rol'] ?? '') !== 'cliente') {
                ApiResponse::fail('forbidden', 403);
            }
            $customerQuery = $db->prepare(
                "SELECT nombre, email, telefono, direccion FROM usuarios WHERE id = ? AND rol = 'cliente' AND activo = 1 LIMIT 1"
            );
            $customerQuery->execute([(int) $user['id']]);
            $customer = $customerQuery->fetch(PDO::FETCH_ASSOC);
            if (!$customer) {
                ApiResponse::fail('authentication_required', 401);
            }
            $name = trim((string) $customer['nombre']);
            $email = strtolower(trim((string) $customer['email']));
            $phone = preg_replace('/[^0-9+() .-]/', '', (string) $customer['telefono']) ?? '';
            $address = trim((string) $customer['direccion']);
            if ($name === '' || mb_strlen($name) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || strlen($email) > 190 || strlen($phone) < 8 || strlen($phone) > 40
                || $address === '' || mb_strlen($address) > 255) {
                ApiResponse::fail('customer_profile_incomplete', 422);
            }

            $payload = ApiResponse::input();
            $items = $payload['items'] ?? null;
            if (!is_array($items)) {
                ApiResponse::fail('invalid_items', 422);
            }

            $requestKey = $payload['checkout_attempt_id'] ?? '';
            if (!is_string($requestKey) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $requestKey) !== 1) {
                ApiResponse::fail('invalid_checkout_attempt', 422);
            }
            $attempts = new MercadoPagoCheckoutAttempt($db);
            $payloadHash = hash('sha256', json_encode([
                'items' => $items, 'nombre' => $name, 'email' => $email, 'telefono' => $phone,
                'usuario_id' => (int) $user['id'],
            ], JSON_THROW_ON_ERROR));
            try {
                $attempt = $attempts->claim($requestKey, $payloadHash);
            } catch (\RuntimeException $error) {
                if ($error->getMessage() === 'checkout_idempotency_conflict') {
                    ApiResponse::fail('checkout_idempotency_conflict', 409);
                }
                throw $error;
            }
            if (!$attempt['created']) {
                if ($attempt['state'] === 'ready' && $attempt['order_state'] === 'PENDIENTE' && (int) $attempt['reservation_active'] === 1) {
                    ApiResponse::json(['success' => true, 'codigo_orden' => $attempt['codigo_orden'], 'payment_url' => $attempt['payment_url']], 200);
                }
                ApiResponse::json(['error' => 'checkout_attempt_unavailable', 'codigo_orden' => $attempt['codigo_orden'],
                    'message' => 'Este intento está pendiente o venció. Contacta a la tienda antes de volver a pagar.'], 409);
            }
            $order = (new CartService($db))->createPendingOrder($items, [
                'nombre' => $name,
                'email' => $email,
                'telefono' => $phone,
            ], (int) $user['id']);

            try {
                $key = MercadoPagoClient::uuid();
                $attempts->attachOrder($requestKey, $order['id'], $key);
                $payment = (new MercadoPagoClient((string) $_ENV['MP_ACCESS_TOKEN']))->createPreference($order, (string) ($_ENV['APP_URL'] ?? ''), $key);
                $preferenceId = $payment['id'] ?? null;
                $paymentUrl = $payment['init_point'] ?? null;
                $host = is_string($paymentUrl) ? strtolower((string) parse_url($paymentUrl, PHP_URL_HOST)) : '';
                if (!is_string($preferenceId) || $preferenceId === '' || strlen($preferenceId) > 255
                    || !is_string($paymentUrl) || parse_url($paymentUrl, PHP_URL_SCHEME) !== 'https'
                    || !($host === 'mercadopago.cl' || str_ends_with($host, '.mercadopago.cl'))) {
                    throw new \RuntimeException('Respuesta de preferencia inválida.');
                }
                if (strlen($paymentUrl) > 2048) {
                    throw new \RuntimeException('URL de pago demasiado larga.');
                }
                $attempts->complete($requestKey, $order['id'], $preferenceId, $paymentUrl);
            } catch (Throwable $error) {
                error_log('Mercado Pago preference failed for order ' . $order['codigo_orden'] . ': ' . $error->getMessage());
                ApiResponse::json(['error' => 'payment_provider_error', 'codigo_orden' => $order['codigo_orden'],
                    'message' => 'No se pudo iniciar el pago. Conserva el código del pedido y contacta a la tienda antes de volver a intentarlo.'], 503);
            }

            ApiResponse::json([
                'success' => true,
                'codigo_orden' => $order['codigo_orden'],
                'payment_url' => $paymentUrl,
            ], 201);
        } catch (Throwable $error) {
            error_log('Checkout failed: ' . $error->getMessage());
            DebugLog::write('CHECKOUT ERROR final', ['class' => $error::class, 'message' => $error->getMessage(), 'file' => $error->getFile() . ':' . $error->getLine(), 'trace' => $error->getTraceAsString()]);
            if ($error instanceof CheckoutException) {
                ApiResponse::json(['error' => $error->getMessage()], $error->httpStatus);
            }
            ApiResponse::json([
                'error' => 'payment_provider_error',
                'message' => 'No se pudo crear la sesión de pago. Contacta a la tienda.',
            ], 503);
        }
    }
}