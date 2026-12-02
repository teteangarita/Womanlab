<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;
use DateTimeImmutable;
use RuntimeException;
use WomanLab\Services\MercadoPagoClient;

final class MercadoPagoClientTest extends TestCase
{
    public function testIdempotencyKeysAreUniqueVersionFourUuids(): void
    {
        $first = MercadoPagoClient::uuid();
        $second = MercadoPagoClient::uuid();
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $first);
        self::assertNotSame($first, $second);
    }

    public function testPreferenceExpiryNeverExceedsReservationOrThirtyMinutes(): void
    {
        $now = new DateTimeImmutable('2026-11-15T12:00:00-03:00');
        $order = ['codigo_orden' => 'ORD-20261115-12345678', 'items' => [], 'expira_en' => '2026-11-15T13:00:00-03:00'];
        $payload = MercadoPagoClient::preferencePayload($order, 'https://example.test', $now);
        self::assertTrue($payload['expires']);
        self::assertSame('approved', $payload['auto_return']);
        self::assertSame('2026-11-15T15:00:00+00:00', $payload['expiration_date_from']);
        self::assertSame('2026-11-15T15:30:00+00:00', $payload['expiration_date_to']);
        $order['expira_en'] = '2026-11-15T12:12:00-03:00';
        $payload = MercadoPagoClient::preferencePayload($order, 'https://example.test', $now);
        self::assertSame('2026-11-15T15:12:00+00:00', $payload['expiration_date_to']);
    }

    public function testPreferenceCannotBeCreatedAfterReservationExpires(): void
    {
        $this->expectException(RuntimeException::class);
        MercadoPagoClient::preferencePayload(
            ['codigo_orden' => 'ORD-20261115-12345678', 'items' => [], 'expira_en' => '2026-11-15T12:00:00-03:00'],
            'https://example.test',
            new DateTimeImmutable('2026-11-15T12:00:00-03:00')
        );
    }
}