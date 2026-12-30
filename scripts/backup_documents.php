<?php

declare(strict_types=1);

// Backs up the stored documents. Runs after the nightly database backup, and can be run by hand.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/storage.php';

$log = storageRoot() . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'documents-backup.log';
try {
    $result = (new \QualitySystem\Support\DocumentBackup(storageRoot(), $argv[1] ?? storageRoot() . DIRECTORY_SEPARATOR . 'backups'))->run();
    $line = sprintf('%s %s (%d documents, %.1f MB)', $result['created'] ? 'Created' : 'No change since', basename($result['file']), $result['documents'], $result['bytes'] / 1048576);
    $code = 0;
} catch (Throwable $error) {
    $line = 'FAILED: ' . $error->getMessage();
    $code = 1;
}
if (is_dir(dirname($log))) @file_put_contents($log, gmdate(DATE_ATOM) . ' ' . $line . PHP_EOL, FILE_APPEND);
echo $line, PHP_EOL;
exit($code);
