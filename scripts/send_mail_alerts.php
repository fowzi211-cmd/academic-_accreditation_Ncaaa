<?php

declare(strict_types=1);

// Sends the e-mail alerts that are due. Called every five minutes by monitor_health.ps1, and can be run by hand.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require dirname(__DIR__) . '/vendor/autoload.php';
\QualitySystem\Support\AppLogger::install();
require dirname(__DIR__) . '/db.php';

$result = (new \QualitySystem\Services\MailAlertService($conn, dirname(__DIR__)))->run();
if ($result['sent'] + $result['failed'] > 0) \QualitySystem\Support\AppLogger::write('mail_alerts', $result);
echo json_encode($result), PHP_EOL;
