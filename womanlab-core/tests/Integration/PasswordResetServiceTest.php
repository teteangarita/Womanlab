<?php
declare(strict_types=1);

namespace WomanLab\Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;
use WomanLab\Services\PasswordResetService;
use WomanLab\Services\TokenService;

final class PasswordResetServiceTest extends TestCase
{
    private PDO $db;
    private int $userId;
    private PasswordResetService $service;

    protected function setUp(): void
    {
        $dsn = getenv('WOMANLAB_TEST_DSN');
        if (!$dsn) {
            self::markTestSkipped('Configura WOMANLAB_TEST_DSN para ejecutar pruebas MariaDB aisladas.');
        }
        $this->db = new PDO($dsn, getenv('WOMANLAB_TEST_DB_USER') ?: '', getenv('WOMANLAB_TEST_DB_PASSWORD') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->db->prepare('INSERT INTO usuarios (nombre, email, password_hash, email_verificado_en) VALUES (?, ?, ?, NOW())')
            ->execute(['Prueba', bin2hex(random_bytes(12)) . '@example.test', password_hash('old-password-test', PASSWORD_DEFAULT)]);
        $this->userId = (int) $this->db->lastInsertId();
        $this->service = new PasswordResetService($this->db);
    }

    protected function tearDown(): void
    {
        if (isset($this->db, $this->userId)) {
            $this->db->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$this->userId]);
        }
    }

    public function testTokenIsSingleUseAndChangesPassword(): void
    {
        $token = TokenService::createVerificationToken();
        $this->service->issue($this->userId, $token['hash']);
        self::assertTrue($this->service->consume($token['token'], 'new-password-test'));
        self::assertFalse($this->service->consume($token['token'], 'another-password-test'));
        $query = $this->db->prepare('SELECT password_hash FROM usuarios WHERE id = ?');
        $query->execute([$this->userId]);
        self::assertTrue(password_verify('new-password-test', $query->fetchColumn()));
    }

    public function testExpiredAndReplacedTokensCannotBeUsed(): void
    {
        $first = TokenService::createVerificationToken();
        $second = TokenService::createVerificationToken();
        $this->service->issue($this->userId, $first['hash']);
        $this->service->issue($this->userId, $second['hash']);
        self::assertFalse($this->service->consume($first['token'], 'new-password-test'));
        $this->db->prepare('UPDATE password_resets SET expira_en = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE usuario_id = ?')->execute([$this->userId]);
        self::assertFalse($this->service->consume($second['token'], 'new-password-test'));
    }

    public function testDisabledAccountCannotResetPassword(): void
    {
        $token = TokenService::createVerificationToken();
        $this->service->issue($this->userId, $token['hash']);
        $this->db->prepare('UPDATE usuarios SET activo = 0 WHERE id = ?')->execute([$this->userId]);
        self::assertFalse($this->service->consume($token['token'], 'new-password-test'));
    }
}
