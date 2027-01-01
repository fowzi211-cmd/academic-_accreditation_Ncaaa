<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';

use PDO;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\SetupService;
use QualitySystem\Support\Translator;

/** The only page that works without an account, and only while there is none. */
final class SetupController
{
    public function __construct(private readonly PDO $pdo, private readonly string $root) {}

    public function dispatch(string $path, string $method): void
    {
        if ($path !== '/setup' || !SetupService::isOpen($this->pdo)) { http_response_code(404); exit('Not found.'); }
        $problems = [];
        if ($method === 'POST') {
            try {
                (new SetupService($this->pdo))->run($_POST);
                session_regenerate_id(true);
                header('Location: /login.php?ready=1', true, 303);
                return;
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $tr = Translator::fromRequest();
        $input = SetupService::read($method === 'POST' ? $_POST : ['time_zone' => 'Asia/Riyadh']);
        require $this->root . '/templates/setup/index.php';
    }
}
