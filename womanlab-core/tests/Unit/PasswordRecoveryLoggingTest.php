<?php
declare(strict_types=1);

namespace WomanLab\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class PasswordRecoveryLoggingTest extends TestCase
{
    public function testMissingAndUnverifiedAccountsHaveSamePublicResponse(): void
    {
        [$missingResponse, $missingLog] = $this->runRecovery('missing');
        [$unverifiedResponse, $unverifiedLog] = $this->runRecovery('unverified');

        self::assertSame($missingResponse, $unverifiedResponse);
        self::assertStringContainsString('event=account_not_found', $missingLog);
        self::assertStringContainsString('event=account_unverified', $unverifiedLog);
        self::assertStringNotContainsString('event=send_attempt', $unverifiedLog);
        $this->assertNoSensitiveData($missingLog . $unverifiedLog);
    }

    public function testMailFailureAndSuccessAreTraceableWithoutChangingPublicResponse(): void
    {
        [$successResponse, $successLog] = $this->runRecovery('accepted');
        [$failureResponse, $failureLog] = $this->runRecovery('rejected');

        self::assertSame($successResponse, $failureResponse);
        self::assertStringContainsString('event=token_stored_pending_commit', $successLog);
        self::assertStringContainsString('event=transport_accepted delivery=unconfirmed', $successLog);
        self::assertStringContainsString('event=transaction_committed', $successLog);
        self::assertStringContainsString('event=transport_rejected', $failureLog);
        self::assertStringContainsString('event=failed stage=reset_mail', $failureLog);
        self::assertStringNotContainsString('event=transaction_committed', $failureLog);
        $this->assertNoSensitiveData($successLog . $failureLog);
    }

    private function runRecovery(string $scenario): array
    {
        $code = <<<'PHP'
namespace WomanLab\Services {
    function mail($to, $subject, $message, $headers) { return $GLOBALS['argv'][2] === 'accepted'; }
}
namespace {
    require $argv[1];
    ini_set('log_errors', '1');
    ini_set('error_log', 'php://stderr');
    $_ENV['APP_URL'] = 'https://private.example.test';
    $_ENV['MAIL_FROM'] = 'sender@example.test';
    class FakeStatement extends \PDOStatement {
        public function __construct(private bool $lookup, private string $scenario) {}
        public function execute(?array $params = null): bool { return true; }
        public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
            if (!$this->lookup || $this->scenario === 'missing') return false;
            return ['id' => 1, 'nombre' => 'PrivateName', 'email' => 'recipient@example.test',
                'activo' => 1, 'email_verificado_en' => $this->scenario === 'unverified' ? null : '2026-01-01'];
        }
    }
    class FakeDatabase extends \PDO {
        private bool $active = false;
        public function __construct(private string $scenario) {}
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            return new FakeStatement(str_starts_with($query, 'SELECT id, nombre'), $this->scenario);
        }
        public function beginTransaction(): bool { $this->active = true; return true; }
        public function inTransaction(): bool { return $this->active; }
        public function commit(): bool { $this->active = false; return true; }
        public function rollBack(): bool { $this->active = false; return true; }
    }
    $method = new \ReflectionMethod(\WomanLab\Controllers\AuthController::class, 'forgotPassword');
    $method->invoke(null, new FakeDatabase($argv[2]), ['email' => 'recipient@example.test'], '1234567890abcdef');
}
PHP;
        $autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
        $process = proc_open([PHP_BINARY, '-r', $code, $autoload, $scenario], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $response = stream_get_contents($pipes[1]);
        $log = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $log);
        return [$response, $log];
    }

    private function assertNoSensitiveData(string $log): void
    {
        self::assertStringNotContainsString('recipient@example.test', $log);
        self::assertStringNotContainsString('sender@example.test', $log);
        self::assertStringNotContainsString('PrivateName', $log);
        self::assertStringNotContainsString('private.example.test', $log);
    }
}
