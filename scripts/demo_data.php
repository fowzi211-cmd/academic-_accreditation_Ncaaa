<?php

declare(strict_types=1);

// Fills a new, empty installation with an invented university, for demonstrations and training.
// Usage: php scripts/demo_data.php. Never touches an installation that already has an account.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found.'); }

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/storage.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/database/demo/DemoUniversity.php';

use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\SetupService;
use QualitySystem\Support\Translator;

if (!SetupService::isOpen($conn)) {
    fwrite(STDERR, 'This installation already has accounts, so nothing was added. Demonstration data needs a new, empty installation.' . PHP_EOL);
    exit(1);
}
$password = implode('-', str_split(bin2hex(random_bytes(8)), 4));
try {
    $accounts = (new DemoUniversity($conn, require dirname(__DIR__) . '/database/demo/content.php', $password))->build();
} catch (Throwable $error) {
    $reasons = $error instanceof DocumentValidationException ? implode(' ', array_map(static fn(array $p): string => (new Translator('en'))->get($p[0], $p[1] ?? []), $error->problems)) : $error->getMessage();
    fwrite(STDERR, "The demonstration data is incomplete: $reasons (" . basename($error->getFile()) . ':' . $error->getLine() . ')' . PHP_EOL . 'Remove this installation and create it again before another attempt.' . PHP_EOL);
    exit(1);
}
echo 'The demonstration university is ready. Password of every account below (not shown again): ', $password, PHP_EOL;
foreach ($accounts as $email => $role) echo '  ', str_pad($email, 28), $role, PHP_EOL;
echo 'Use this installation for demonstrations only, and never enter real data in it.', PHP_EOL;
