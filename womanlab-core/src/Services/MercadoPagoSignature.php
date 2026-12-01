<?php
declare(strict_types=1);

namespace WomanLab\Services;

use MercadoPago\Webhook\WebhookSignatureValidator;
use Throwable;

/**
 * Validates Mercado Pago webhook signatures using the official SDK validator.
 */
final class MercadoPagoSignature
{
    /** Maximum accepted clock drift between Mercado Pago and this server. */
    public const TOLERANCE_SECONDS = 600;

    public static function valid(string $signature, string $requestId, string $dataId, string $secret, ?int $toleranceSeconds = null): bool
    {
        if ($secret === '' || $requestId === '' || $dataId === '' || strlen($requestId) > 200 || strlen($dataId) > 100) {
            return false;
        }
        try {
            WebhookSignatureValidator::validate($signature, $requestId, strtolower($dataId), $secret, $toleranceSeconds);
            return true;
        } catch (Throwable) {
            return false;
        }
    }
}