<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WomanLab\Controllers\CheckoutController;

final class CheckoutSandboxTest extends TestCase
{
    public function testCheckoutRequiresExplicitCompleteConfigurationWithoutSandboxLock(): void
    {
        $env = [
            'APP_ENV' => 'production',
            'MP_CHECKOUT_ENABLED' => '1',
            'MP_ACCESS_TOKEN' => 'test-token',
            'MP_WEBHOOK_SECRET' => 'test-secret',
        ];
        self::assertTrue(CheckoutController::checkoutEnabled($env));
        foreach (['MP_CHECKOUT_ENABLED' => '0', 'MP_ACCESS_TOKEN' => '', 'MP_WEBHOOK_SECRET' => ''] as $name => $value) {
            $invalid = $env;
            $invalid[$name] = $value;
            self::assertFalse(CheckoutController::checkoutEnabled($invalid));
        }
    }
}