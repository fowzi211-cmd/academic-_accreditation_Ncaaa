<?php
declare(strict_types=1);
namespace QualitySystem\Tests;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use QualitySystem\Security\LoginThrottle;
final class LoginSecurityTest extends TestCase
{
    private PDO $pdo;
    private string $identity;
    protected function setUp(): void
    {
        $this->pdo=TestDatabase::connect();
        $this->identity='phpunit-' . bin2hex(random_bytes(8)) . '@invalid.test';
    }
    protected function tearDown(): void
    {
        if(!isset($this->pdo))return;
        $hash=\QualitySystem\Security\AuditLogger::hash($this->identity); $s=$this->pdo->prepare('DELETE FROM login_attempts WHERE identity_hash=:hash'); $s->execute([':hash'=>$hash]);
    }
    #[Group('database')]
    public function testFiveFailuresTriggerDistributedThrottle(): void
    {
        $throttle=new LoginThrottle($this->pdo);
        for($i=0;$i<5;$i++) $throttle->record($this->identity,'192.0.2.10',false);
        self::assertTrue($throttle->isBlocked($this->identity,'192.0.2.11'));
    }
}
