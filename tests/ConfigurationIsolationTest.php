<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Support\DatabaseConfig;

final class ConfigurationIsolationTest extends TestCase
{
    public function testTestsNeverReadTheInstalledConfiguration(): void
    {
        foreach (glob(__DIR__ . '/*.php') ?: [] as $file) {
            self::assertDoesNotMatchRegularExpression('/require\s*[\'"][A-Z]:/i', (string)file_get_contents($file), basename($file));
        }
    }

    public function testMigrationsDoNotUseQuotedNullDefaults(): void
    {
        foreach (glob(dirname(__DIR__) . '/database/migrations/*.php') ?: [] as $file) {
            self::assertStringNotContainsString("DEFAULT \\'NULL\\'", (string)file_get_contents($file), basename($file));
        }
    }

    public function testBackupPagesUseTheApplicationConnectionSettings(): void
    {
        foreach (['db.php', 'backup_now.php', 'backup_all_now.php'] as $file) {
            $source = (string)file_get_contents(dirname(__DIR__) . '/' . $file);
            self::assertStringContainsString('DatabaseConfig::load()', $source, $file);
            self::assertStringNotContainsString('quality_system_config', $source, $file);
        }
    }

    public function testEnvironmentOverridesTheConfigurationFile(): void
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'qsc');
        file_put_contents($file, "<?php return ['host' => 'file-host', 'port' => 3307, 'name' => 'file_db', 'user' => 'file_user', 'password' => 'x'];");
        $previous = getenv('DB_HOST');
        try {
            putenv('DB_HOST=env-host');
            $config = DatabaseConfig::load($file);
            self::assertSame('env-host', $config['host']);
            putenv('DB_HOST');
            self::assertSame('file-host', DatabaseConfig::load($file)['host']);
        } finally {
            putenv($previous === false ? 'DB_HOST' : 'DB_HOST=' . $previous);
            unlink($file);
        }
    }
}
