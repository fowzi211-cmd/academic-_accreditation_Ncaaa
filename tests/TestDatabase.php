<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PDO;
use PHPUnit\Framework\Assert;

/**
 * Connection for tests that need a database. They insert and delete rows, so they never
 * read the installed configuration: a dedicated database named *_test must be given.
 */
final class TestDatabase
{
    /** @return array{host: string, port: string, name: string, user: string, password: string} */
    public static function config(): array
    {
        $name = (string)getenv('TEST_DB_NAME');
        if ($name === '') {
            Assert::markTestSkipped('Set TEST_DB_NAME, TEST_DB_USER and TEST_DB_PASSWORD to run database tests. See README.md.');
        }
        if (!str_ends_with($name, '_test')) {
            Assert::fail('TEST_DB_NAME must end in "_test"; refusing to run against another database.');
        }
        return [
            'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('TEST_DB_PORT') ?: '3306',
            'name' => $name,
            'user' => (string)getenv('TEST_DB_USER'),
            'password' => (string)getenv('TEST_DB_PASSWORD'),
        ];
    }

    public static function connect(): PDO
    {
        $c = self::config();
        return new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** Environment for a child process that loads db.php. @return array<string, string> */
    public static function environment(): array
    {
        $c = self::config();
        return ['DB_HOST' => $c['host'], 'DB_PORT' => $c['port'], 'DB_NAME' => $c['name'], 'DB_USER' => $c['user'], 'DB_PASSWORD' => $c['password']] + getenv();
    }
}
