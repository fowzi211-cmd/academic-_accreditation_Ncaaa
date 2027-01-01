<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found.'); }
require_once dirname(__DIR__) . '/app/Support/DatabaseConfig.php';
$admin = \QualitySystem\Support\DatabaseConfig::file('database-admin');
$application = \QualitySystem\Support\DatabaseConfig::file('database');
echo json_encode([
    'host' => $admin['host'],
    'port' => $admin['port'],
    'user' => $admin['user'],
    'password' => $admin['password'],
    'name' => $application['name'],
], JSON_THROW_ON_ERROR);
