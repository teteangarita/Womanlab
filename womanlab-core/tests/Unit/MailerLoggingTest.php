<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MailerLoggingTest extends TestCase
{
    public function testAcceptedTransportIsNotReportedAsDelivered(): void
    {
        [$output, $log] = $this->runMail('accepted');
        self::assertSame('accepted', $output);
        self::assertStringContainsString('trace=1234567890abcdef type=password_reset', $log);
        self::assertStringContainsString('app_url=valid mail_from=valid', $log);
        self::assertStringContainsString('event=send_attempt', $log);
        self::assertStringContainsString('event=transport_accepted delivery=unconfirmed', $log);
        $this->assertNoSensitiveData($log);
    }

    public function testRejectedTransportAndInvalidConfigurationAreDistinguishable(): void
    {
        [$output, $log] = $this->runMail('rejected');
        self::assertSame('failed', $output);
        self::assertStringContainsString('event=transport_rejected', $log);
        $this->assertNoSensitiveData($log);

        [$output, $log] = $this->runMail('invalid_url');
        self::assertSame('failed', $output);
        self::assertStringContainsString('app_url=invalid mail_from=valid', $log);
        self::assertStringNotContainsString('event=send_attempt', $log);
        $this->assertNoSensitiveData($log);
    }

    public function testVerificationMailUsesItsOwnTraceType(): void
    {
        [$output, $log] = $this->runMail('verification');
        self::assertSame('accepted', $output);
        self::assertStringContainsString('trace=1234567890abcdef type=verification', $log);
        self::assertStringContainsString('event=transport_accepted delivery=unconfirmed', $log);
        $this->assertNoSensitiveData($log);
    }

    private function runMail(string $mode): array
    {
        $code = <<<'PHP'
namespace WomanLab\Services;
function mail($to, $subject, $message, $headers) { return in_array($GLOBALS['argv'][2], ['accepted', 'verification'], true); }
require $argv[1];
ini_set('log_errors', '1');
ini_set('error_log', 'php://stderr');
$_ENV['APP_URL'] = $argv[2] === 'invalid_url' ? 'invalid-url' : 'https://private.example.test';
$_ENV['MAIL_FROM'] = 'sender@example.test';
try {
    $mailer = new Mailer();
    if ($argv[2] === 'verification') {
        $mailer->sendVerification('recipient@example.test', 'PrivateName', str_repeat('a', 64), '1234567890abcdef');
    } else {
        $mailer->sendPasswordReset('recipient@example.test', 'PrivateName', str_repeat('a', 64), '1234567890abcdef');
    }
    echo 'accepted';
} catch (\RuntimeException $error) {
    echo 'failed';
}
PHP;
        $autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
        $process = proc_open([PHP_BINARY, '-r', $code, $autoload, $mode], [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $log = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $log);
        return [$output, $log];
    }

    private function assertNoSensitiveData(string $log): void
    {
        self::assertStringNotContainsString('recipient@example.test', $log);
        self::assertStringNotContainsString('sender@example.test', $log);
        self::assertStringNotContainsString('PrivateName', $log);
        self::assertStringNotContainsString(str_repeat('a', 64), $log);
        self::assertStringNotContainsString('private.example.test', $log);
    }
}
