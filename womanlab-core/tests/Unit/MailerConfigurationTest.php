<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use WomanLab\Services\Mailer;

final class MailerConfigurationTest extends TestCase
{
    public function testPasswordResetRejectsAnInvalidPublicUrl(): void
    {
        $environment = $_ENV;
        try {
            $_ENV['APP_URL'] = 'not-a-url';
            $_ENV['MAIL_FROM'] = 'sender@example.test';
            $this->expectException(RuntimeException::class);
            (new Mailer())->sendPasswordReset('recipient@example.test', 'Prueba', str_repeat('a', 64));
        } finally {
            $_ENV = $environment;
        }
    }

    public function testPasswordResetRejectsAnInvalidSender(): void
    {
        $environment = $_ENV;
        try {
            $_ENV['APP_URL'] = 'https://example.test';
            $_ENV['MAIL_FROM'] = "sender@example.test\r\nBcc: other@example.test";
            $this->expectException(RuntimeException::class);
            (new Mailer())->sendPasswordReset('recipient@example.test', 'Prueba', str_repeat('a', 64));
        } finally {
            $_ENV = $environment;
        }
    }
}
