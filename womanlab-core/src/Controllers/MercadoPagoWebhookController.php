<?php
declare(strict_types=1);

namespace WomanLab\Controllers;

use PDO;
use Throwable;
use WomanLab\Services\MercadoPagoSignature;
use WomanLab\Support\ApiResponse;

final class MercadoPagoWebhookController
{
    public static function handle(PDO $db): never
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            ApiResponse::fail('method_not_allowed', 405);
        }
        $secret = (string) ($_ENV['MP_WEBHOOK_SECRET'] ?? '');
        if ($secret === '') {
            ApiResponse::fail('webhook_not_configured', 503);
        }
        $requestId = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
        $paymentId = $_GET['data_id'] ?? '';
        if (!is_string($paymentId) || !MercadoPagoSignature::valid(
            (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''), $requestId, $paymentId, $secret
        )) {
            ApiResponse::fail('invalid_signature', 401);
        }
        $raw = file_get_contents('php://input', false, null, 0, 65537);
        if (!is_string($raw) || strlen($raw) > 65536) {
            ApiResponse::fail('invalid_payload', 400);
        }
        try {
            $payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            ApiResponse::fail('invalid_payload', 400);
        }
        if (!is_array($payload)) {
            ApiResponse::fail('invalid_payload', 400);
        }
        if (($payload['type'] ?? '') !== 'payment') {
            ApiResponse::json(['ok' => true]);
        }
        if (preg_match('/^[0-9]{1,64}$/D', $paymentId) !== 1
            || (string) ($payload['data']['id'] ?? '') !== $paymentId
            || preg_match('/^[A-Za-z0-9._:-]{1,200}$/D', $requestId) !== 1) {
            ApiResponse::fail('invalid_payload', 400);
        }
        try {
            $insert = $db->prepare('INSERT INTO mp_webhook_events (request_id, payment_id, raw_payload) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE request_id = request_id');
            $insert->execute([$requestId, $paymentId, $raw]);
        } catch (Throwable $error) {
            error_log('Mercado Pago webhook persistence failed: ' . get_class($error));
            ApiResponse::fail('service_unavailable', 503);
        }
        ApiResponse::json(['ok' => true]);
    }
}