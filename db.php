<?php

require_once __DIR__ . '/schema_readiness.php';
require_once __DIR__ . '/app/Support/DatabaseConfig.php';
require_once __DIR__ . '/app/Support/TimeZone.php';

$databaseConfig = \QualitySystem\Support\DatabaseConfig::load();
$host = $databaseConfig['host'];
$port = $databaseConfig['port'];
$dbname = $databaseConfig['name'];
$username = $databaseConfig['user'];
$password = $databaseConfig['password'];

if ($username === '' || $password === '') {
    throw new RuntimeException('Database credentials are not configured. See .env.example.');
}

try {
    // ===============================
    // Create PDO connection
    // ===============================
    $conn = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
    \QualitySystem\Support\TimeZone::apply($conn);

} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(503);
    exit('The database is temporarily unavailable. Please try again later.');
}
