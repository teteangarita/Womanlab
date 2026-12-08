<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MailerMimeTest extends TestCase
{
    public function testBothTransportsEncodeAllMessageTypesWithinSmtpLineLimits(): void
    {
        $code = <<<'PHP'
namespace WomanLab\Services {
    function mail($to, $subject, $body, $headers) {
        $GLOBALS['messages'][] = $headers . "\r\n\r\n" . $body;
        return true;
    }
    function curl_init($url) { return \curl_init(); }
    function curl_setopt_array($curl, $options) {
        $reader = $options[CURLOPT_READFUNCTION];
        $message = '';
        while (($chunk = $reader($curl, null, 97)) !== '') $message .= $chunk;
        $GLOBALS['messages'][] = $message;
        return true;
    }
    function curl_exec($curl) { return ''; }
    function curl_errno($curl) { return 0; }
    function curl_getinfo($curl, $option) { return 250; }
    function curl_close($curl) { \curl_close($curl); }
}
namespace {
    require $argv[1];
    ini_set('log_errors', '0');
    $_ENV['APP_URL'] = 'https://example.test';
    $_ENV['MAIL_FROM'] = 'sender@example.test';
    $_ENV['MAIL_SMTP_HOST'] = 'mail.example.test';
    $_ENV['MAIL_SMTP_PORT'] = '465';
    $_ENV['MAIL_SMTP_USERNAME'] = 'sender@example.test';
    $_ENV['MAIL_SMTP_PASSWORD'] = 'fake-password';
    $name = str_repeat('ñ', 120);
    $token = str_repeat('a', 64);
    $mailer = new \WomanLab\Services\Mailer();
    foreach (['mail', 'smtp'] as $transport) {
        $_ENV['MAIL_TRANSPORT'] = $transport;
        $mailer->sendVerification('recipient@example.test', $name, $token);
        $mailer->sendPasswordReset('recipient@example.test', $name, $token);
        $mailer->sendPurchaseConfirmation('recipient@example.test', $name, 'ORDER-TEST',
            [['nombre' => str_repeat('á', 3000), 'cantidad' => 1, 'precio_unitario' => 1000]], 1000);
    }
    foreach ($GLOBALS['messages'] as $message) {
        foreach (explode("\r\n", $message) as $line) {
            if (strlen($line) > 998) throw new \LogicException('SMTP line exceeds 998 octets');
        }
        if (!preg_match('/boundary="([^"]+)"/', $message, $boundary)) throw new \LogicException('Missing boundary');
        $parts = explode('--' . $boundary[1], $message);
        if (count($parts) !== 4) throw new \LogicException('Invalid multipart structure');
        foreach ([1 => 'text/plain', 2 => 'text/html'] as $index => $type) {
            if (!str_contains($parts[$index], 'Content-Type: ' . $type)
                || !str_contains($parts[$index], 'Content-Transfer-Encoding: base64')) {
                throw new \LogicException('Incorrect part headers');
            }
            $encoded = explode("\r\n\r\n", $parts[$index], 2)[1] ?? '';
            foreach (explode("\r\n", trim($encoded)) as $line) {
                if (strlen($line) > 76) throw new \LogicException('Base64 line exceeds 76 characters');
            }
            $decoded = base64_decode($encoded, true);
            if ($decoded === false || !str_contains($decoded, $name) || !mb_check_encoding($decoded, 'UTF-8')) {
                throw new \LogicException('Body was not preserved');
            }
        }
    }
    if (count($GLOBALS['messages']) !== 6) throw new \LogicException('Missing message');
    echo 'ok';
}
PHP;
        $process = proc_open([PHP_BINARY, '-r', $code, dirname(__DIR__, 3) . '/vendor/autoload.php'], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertSame('ok', $output);
    }
}
