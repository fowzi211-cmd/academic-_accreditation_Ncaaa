<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';

use PDO;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\PaymentSettingsService;
use QualitySystem\Support\Translator;
use RuntimeException;

final class PaymentSettingsController
{
    public function __construct(private readonly PDO $pdo, private readonly string $root) {}

    public function dispatch(string $path, string $method): void
    {
        $tr = Translator::fromRequest();
        try {
            $service = new PaymentSettingsService($this->pdo, (string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['full_name'] ?? ''));
        } catch (RuntimeException) {
            http_response_code(403);
            exit('Forbidden');
        }
        if ($path !== '/payment-settings') { http_response_code(404); exit('Not found.'); }
        header('Cache-Control: no-store');
        $problems = [];
        if ($method === 'POST') {
            try {
                $service->save($_POST);
                header('Location: /payment-settings?saved=1', true, 303);
                return;
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $settings = $service->view();
        // Typed keys are never sent back to the page.
        foreach (['provider', 'provider_name', 'mode', 'currency', 'public_address'] as $key) if ($problems && is_string($_POST[$key] ?? null)) $settings[$key] = $_POST[$key];
        if ($problems) $settings['is_enabled'] = empty($_POST['is_enabled']) ? 0 : 1;
        $pageTitle = $tr->get('payment_settings');
        require $this->root . '/templates/payment/index.php';
    }
}
