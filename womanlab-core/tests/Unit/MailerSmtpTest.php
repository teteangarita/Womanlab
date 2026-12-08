<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MailerSmtpTest extends TestCase
{
    public function testSmtpUsesAuthenticatedTlsAndReportsAcceptance(): void
    {
        [$output, $log] = $this->runSmtp('accepted');
        self::assertSame('accepted', $output);
        self::assertStringContainsString('transport=smtp event=send_attempt', $log);
        self::assertStringContainsString('event=transport_accepted smtp_code=250 delivery=unconfirmed', $log);
        $this->assertNoSecrets($log);
    }

    public function testAuthenticationFailureAndMissingConfigurationFailWithoutFallback(): void
    {
        [$output, $log] = $this->runSmtp('rejected');
        self::assertSame('failed', $output);
        self::assertStringContainsString('curl_code=67 smtp_code=535', $log);
        self::assertStringNotContainsString('transport=php_mail', $log);
        $this->assertNoSecrets($log);

        [$output, $log] = $this->runSmtp('missing_password');
        self::assertSame('failed', $output);
        self::assertStringContainsString('event=smtp_configuration host=configured port=configured username=configured password=missing', $log);
        self::assertStringContainsString('event=configuration_invalid', $log);
        self::assertStringNotContainsString('event=send_attempt', $log);

        [$output, $log] = $this->runSmtp('invalid_transport');
        self::assertSame('failed', $output);
        self::assertStringContainsString('event=configuration_invalid field=transport', $log);
        self::assertStringNotContainsString('event=send_attempt', $log);
    }

    private function runSmtp(string $mode): array
    {
        $code = <<<'PHP'
namespace WomanLab\Services {
    function curl_init($url) {
        if ($url !== 'smtps://mail.example.test:465') throw new \LogicException('Bad SMTP URL');
        return \curl_init();
    }
    function curl_setopt_array($curl, $options) {
        if ($options[CURLOPT_USERNAME] !== 'sender@example.test' || $options[CURLOPT_PASSWORD] !== 'test-secret'
            || $options[CURLOPT_SSL_VERIFYPEER] !== true || $options[CURLOPT_SSL_VERIFYHOST] !== 2
            || $options[CURLOPT_MAIL_FROM] !== '<sender@example.test>'
            || $options[CURLOPT_MAIL_RCPT] !== ['<recipient@example.test>']) {
            throw new \LogicException('Incorrect SMTP settings');
        }
        $reader = $options[CURLOPT_READFUNCTION];
        $message = '';
        while (($chunk = $reader($curl, null, 100)) !== '') $message .= $chunk;
        if (!str_contains($message, 'To: recipient@example.test') || !str_contains($message, 'multipart/alternative')) {
            throw new \LogicException('Incorrect message');
        }
        return true;
    }
    function curl_exec($curl) { return $GLOBALS['argv'][2] === 'rejected' ? false : ''; }
    function curl_errno($curl) { return $GLOBALS['argv'][2] === 'rejected' ? 67 : 0; }
    function curl_getinfo($curl, $option) { return $GLOBALS['argv'][2] === 'rejected' ? 535 : 250; }
    function curl_close($curl) { \curl_close($curl); }
}
namespace {
    require $argv[1];
    ini_set('log_errors', '1');
    ini_set('error_log', 'php://stderr');
    $_ENV['APP_URL'] = 'https://example.test';
    $_ENV['MAIL_FROM'] = 'sender@example.test';
    $_ENV['MAIL_TRANSPORT'] = $argv[2] === 'invalid_transport' ? 'unknown' : 'smtp';
    $_ENV['MAIL_SMTP_HOST'] = 'mail.example.test';
    $_ENV['MAIL_SMTP_PORT'] = '465';
    $_ENV['MAIL_SMTP_USERNAME'] = 'sender@example.test';
    $_ENV['MAIL_SMTP_PASSWORD'] = $argv[2] === 'missing_password' ? '' : 'test-secret';
    try {
        (new \WomanLab\Services\Mailer())->sendPasswordReset('recipient@example.test', 'PrivateName', str_repeat('a', 64), '1234567890abcdef');
        echo 'accepted';
    } catch (\RuntimeException $error) {
        echo 'failed';
    }
}
PHP;
        $process = proc_open([PHP_BINARY, '-r', $code, dirname(__DIR__, 3) . '/vendor/autoload.php', $mode], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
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

    private function assertNoSecrets(string $log): void
    {
        self::assertStringNotContainsString('test-secret', $log);
        self::assertStringNotContainsString('sender@example.test', $log);
        self::assertStringNotContainsString('recipient@example.test', $log);
        self::assertStringNotContainsString(str_repeat('a', 64), $log);
    }
}
