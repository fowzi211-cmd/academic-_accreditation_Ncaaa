<?php

declare(strict_types=1);

namespace QualitySystem\Support;

/**
 * Connection settings shared by db.php and the backup pages, so that a backup
 * always targets the database the application is connected to.
 */
final class DatabaseConfig
{
    /** Private configuration lives next to the project folder, outside the web root. */
    public static function directory(): string
    {
        return rtrim((string)(getenv('QUALITY_CONFIG_DIR') ?: dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'quality_system_config'), '\\/');
    }

    /** @return array<string, mixed> one of the private files, empty when it does not exist */
    public static function file(string $name): array
    {
        $file = self::directory() . DIRECTORY_SEPARATOR . $name . '.php';
        $values = is_file($file) ? require $file : [];
        return is_array($values) ? $values : [];
    }

    /** @return array{host: string, port: int, name: string, user: string, password: string} */
    public static function load(?string $configFile = null): array
    {
        $local = $configFile === null ? self::file('database') : (is_file($configFile) ? require $configFile : []);
        $password = getenv('DB_PASSWORD');

        return [
            'host' => (string)(getenv('DB_HOST') ?: ($local['host'] ?? 'localhost')),
            'port' => (int)(getenv('DB_PORT') ?: ($local['port'] ?? 3306)),
            'name' => (string)(getenv('DB_NAME') ?: ($local['name'] ?? 'quality_system')),
            'user' => (string)(getenv('DB_USER') ?: ($local['user'] ?? '')),
            'password' => (string)($password !== false ? $password : ($local['password'] ?? '')),
        ];
    }
}
