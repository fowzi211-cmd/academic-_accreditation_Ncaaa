<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;

final class ApacheConfigTest extends TestCase
{
    public function testHiddenAndInternalPathsAreDenied(): void
    {
        $config = (string)file_get_contents(dirname(__DIR__) . '/deployment/apache/quality-system.conf');
        preg_match_all('~<LocationMatch "([^"]+)">\s*Require all denied~', $config, $matches);
        $denied = static fn(string $path): bool => array_filter($matches[1], static fn(string $rule): bool => preg_match('#' . $rule . '#', $path) === 1) !== [];

        foreach (['/.git/config', '/GIT~1/config', '/assets/.git/HEAD', '/.env.example', '/tmp/pdfs/a.pdf', '/DATABA~1/migrate.php', '/app/x.php', '/templates/tasks/index.php', '/Templates/x.php'] as $path) {
            self::assertTrue($denied($path), $path);
        }
        self::assertStringContainsString('php_admin_flag display_errors off', $config);
        foreach (['/login.php', '/assets/style.css', '/tasks/12/edit', '/program-specifications'] as $path) {
            self::assertFalse($denied($path), $path);
        }
    }
}
