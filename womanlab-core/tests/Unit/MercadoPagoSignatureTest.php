<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WomanLab\Services\MercadoPagoSignature;

final class MercadoPagoSignatureTest extends TestCase
{
    public function testValidatesManifestAndRejectsTampering(): void
    {
        $digest = hash_hmac('sha256', 'id:abc123;request-id:req-123;ts:1700000000;', 'secret');
        $signature = 'ts=1700000000,v1=' . $digest;
        self::assertTrue(MercadoPagoSignature::valid($signature, 'req-123', 'ABC123', 'secret'));
        self::assertFalse(MercadoPagoSignature::valid($signature, 'req-123', 'other', 'secret'));
        self::assertFalse(MercadoPagoSignature::valid($signature, 'other', 'ABC123', 'secret'));
        self::assertFalse(MercadoPagoSignature::valid($signature, 'req-123', 'ABC123', 'wrong'));
        self::assertFalse(MercadoPagoSignature::valid($signature . ',v1=' . $digest, 'req-123', 'ABC123', 'secret'));
        self::assertFalse(MercadoPagoSignature::valid('', 'req-123', 'ABC123', 'secret'));
    }
}