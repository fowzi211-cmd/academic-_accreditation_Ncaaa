<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';

use PDO;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\PortalService;
use QualitySystem\Support\Translator;
use RuntimeException;

/** /portal is open to everyone. /portal/manage is for administrators; the router checks the sign-in first. */
final class PortalController
{
    private readonly Translator $t;

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
        $this->t = Translator::fromRequest();
    }

    public function dispatch(string $path, string $method): void
    {
        $tr = $this->t;
        if ($path === '/portal') {
            if ($method !== 'GET' && $method !== 'HEAD') { http_response_code(405); header('Allow: GET'); exit; }
            $universities = (new PortalService($this->pdo))->listed();
            // Without a list there is nothing to choose, so the visitor goes straight to this copy.
            if (!$universities) { header('Location: /login.php', true, 302); return; }
            require $this->root . '/templates/portal/index.php';
            return;
        }
        $service = new PortalService($this->pdo, (string)($_SESSION['role'] ?? ''));
        try {
            if (!preg_match('#^/portal/manage(?:/([1-9]\d{0,8})(/delete)?)?$#D', $path, $match)) throw new RuntimeException('Not found.', 404);
            $id = isset($match[1]) ? (int)$match[1] : null;
            $problems = [];
            if ($method === 'POST') {
                try {
                    isset($match[2]) ? $service->delete((int)$id) : $service->save($id, $_POST);
                    header('Location: /portal/manage?saved=1', true, 303);
                    return;
                } catch (DocumentValidationException $error) {
                    http_response_code(422);
                    $problems = $error->problems;
                }
            } elseif (isset($match[2])) { http_response_code(405); header('Allow: POST'); exit; }
            $universities = $service->all();
            $edited = $id === null ? null : (array_column($universities, null, 'id')[$id] ?? throw new RuntimeException('Not found.', 404));
            $input = $problems ? $_POST + ['is_listed' => 0] : ($edited ?? ['is_listed' => 1]);
            $pageTitle = $tr->get('portal_manage');
            require $this->root . '/templates/portal/manage.php';
        } catch (RuntimeException $error) {
            if (!in_array($error->getCode(), [403, 404], true)) throw $error;
            http_response_code($error->getCode());
            exit($error->getCode() === 403 ? 'Forbidden' : 'Not found.');
        }
    }
}
