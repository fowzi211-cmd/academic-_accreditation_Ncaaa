<?php

declare(strict_types=1);

// Prepares a new, empty installation: private configuration, database, limited accounts, tables and the one-time setup code.
// Usage: php scripts/new_installation.php [host] [port] [database] [administrator account]
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found.'); }

require_once dirname(__DIR__) . '/app/Support/DatabaseConfig.php';
require_once dirname(__DIR__) . '/storage.php';

use QualitySystem\Support\DatabaseConfig;

$fail = static function (string $message): never { fwrite(STDERR, $message . PHP_EOL); exit(1); };
$host = $argv[1] ?? '127.0.0.1';
$port = (int)($argv[2] ?? 3306);
$name = $argv[3] ?? 'quality_system';
$administrator = $argv[4] ?? 'root';
if (!preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $name)) $fail('The database name may only hold small letters, digits and underscores.');

$folder = DatabaseConfig::directory();
foreach (['database', 'database-admin', 'application'] as $file) {
    if (is_file("$folder/$file.php")) $fail("$folder/$file.php already exists, so this server is already installed. Nothing was changed.");
}

fwrite(STDOUT, "Password of the database administrator \"$administrator\" (used once, not stored): ");
$password = rtrim((string)fgets(STDIN), "\r\n");
fwrite(STDOUT, PHP_EOL);
try {
    $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $administrator, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
} catch (PDOException) {
    $fail('The database server refused the connection. Check the address, account and password.');
}
$found = $pdo->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?');
$found->execute([$name]);
if ((int)$found->fetchColumn() > 0) $fail("The database $name already exists. Nothing was changed; give another name as the third value.");

// Account names carry the database name, so several installations can share one database server.
$accounts = ['database' => substr($name, 0, 28) . '_app', 'database-admin' => substr($name, 0, 28) . '_admin'];
$taken = $pdo->prepare('SELECT COUNT(*) FROM mysql.user WHERE User IN (?, ?)');
$taken->execute(array_values($accounts));
if ((int)$taken->fetchColumn() > 0) $fail('A database account named ' . implode(' or ', $accounts) . ' already exists. Nothing was changed.');

$secrets = ['database' => bin2hex(random_bytes(24)), 'database-admin' => bin2hex(random_bytes(24))];
$code = strtoupper(bin2hex(random_bytes(8)));
$files = [
    'database' => ['host' => $host, 'port' => $port, 'name' => $name, 'user' => $accounts['database'], 'password' => $secrets['database']],
    'database-admin' => ['host' => $host, 'port' => $port, 'user' => $accounts['database-admin'], 'password' => $secrets['database-admin']],
    'application' => ['production' => true, 'audit_key' => bin2hex(random_bytes(32)), 'setup_code_hash' => hash('sha256', strtolower($code))],
];
if (!is_dir($folder) && !mkdir($folder, 0750, true)) $fail("Could not create $folder.");
foreach ($files as $file => $values) {
    if (file_put_contents("$folder/$file.php", "<?php\nreturn " . var_export($values, true) . ";\n", LOCK_EX) === false) $fail("Could not write $folder/$file.php.");
    @chmod("$folder/$file.php", 0640);
}

$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
// Underscores are wildcards in grants.
$scope = '`' . str_replace('_', '\\_', $name) . '`.*';
foreach (['database' => 'SELECT, INSERT, UPDATE, DELETE', 'database-admin' => 'ALL PRIVILEGES'] as $file => $rights) {
    foreach (in_array($host, ['localhost', '127.0.0.1', '::1'], true) ? ['localhost', '127.0.0.1', '::1'] : ['%'] as $from) {
        $pdo->exec("CREATE USER '{$accounts[$file]}'@'$from' IDENTIFIED BY '{$secrets[$file]}'");
        $pdo->exec("GRANT $rights ON $scope TO '{$accounts[$file]}'@'$from'");
    }
}
ensureStorageDirectory('logs');

passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/database/migrate.php'), $status);
if ($status !== 0) $fail('The tables could not be created. See the message above.');

echo PHP_EOL, "Private configuration: $folder", PHP_EOL, 'Files and backups: ', storageRoot(), PHP_EOL;
echo 'Setup code: ', implode('-', str_split($code, 4)), PHP_EOL;
echo 'Open /setup in the browser and enter this code with the details of the university. It is not shown again.', PHP_EOL;
