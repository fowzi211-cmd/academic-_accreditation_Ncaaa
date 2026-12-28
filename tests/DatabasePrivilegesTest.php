<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class DatabasePrivilegesTest extends TestCase
{
    #[Group('database')]
    public function testApplicationAccountCannotAlterSchema(): void
    {
        $pdo = TestDatabase::connect();

        $grants = implode("\n", $pdo->query('SHOW GRANTS FOR CURRENT_USER')->fetchAll(PDO::FETCH_COLUMN));
        self::assertStringContainsString('SELECT, INSERT, UPDATE, DELETE', $grants);
        self::assertStringNotContainsString('ALL PRIVILEGES', $grants);
        self::assertStringNotContainsString('ALTER', $grants);
        self::assertStringNotContainsString('DROP', $grants);
    }
}
