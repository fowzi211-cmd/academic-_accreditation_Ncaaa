<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';

use PDO;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\PaymentGatewayException;
use QualitySystem\Services\PaymentRequestService;
use QualitySystem\Support\Translator;
use RuntimeException;

/** /payments is for administrators; the router checks the sign-in first. /pay/{token} is what the payer sees. */
final class PaymentRequestController
{
    private readonly PaymentRequestService $service;
    private readonly Translator $t;

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
        $this->service = new PaymentRequestService($pdo);
        $this->t = Translator::fromRequest();
    }

    public function dispatch(string $path, string $method): void
    {
        header('Cache-Control: no-store');
        if (($_SESSION['role'] ?? '') !== 'Admin') $this->stop(403);
        if (!preg_match('#^/payments(?:/([1-9]\d{0,8})/(refresh|cancel))?$#D', $path, $match)) $this->stop(404);
        $problems = [];
        if ($method === 'POST') {
            try {
                if (isset($match[1])) {
                    $request = $this->service->byId((int)$match[1]);
                    $match[2] === 'cancel' ? $this->service->cancel($request) : $this->service->refresh($request);
                    $done = $match[2] === 'cancel' ? 'cancelled' : 'refreshed';
                } else {
                    $this->service->create($_POST, (string)($_SESSION['full_name'] ?? ''));
                    $done = 'created';
                }
                header('Location: /payments?saved=' . $done, true, 303);
                return;
            } catch (DocumentValidationException $error) {
                $problems = $error->problems;
            } catch (PaymentGatewayException $error) {
                $problems = [[$error->getMessage()]];
            } catch (RuntimeException $error) {
                if ($error->getCode() !== 404) throw $error;
                $this->stop(404);
            }
            http_response_code(422);
        } elseif (isset($match[1])) { header('Allow: POST'); $this->stop(405); }
        $tr = $this->t;
        $settings = $this->service->settings();
        unset($settings['row']);
        $requests = $this->service->all();
        $universities = $this->pdo->query('SELECT name_ar FROM portal_universities ORDER BY name_ar')->fetchAll(PDO::FETCH_COLUMN);
        $input = $problems && !isset($match[1]) ? $_POST : [];
        $pageTitle = $tr->get('payments');
        require $this->root . '/templates/payment/requests.php';
    }

    public function visitor(string $path, string $method): void
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex');
        if ($method !== 'GET' && $method !== 'HEAD') { header('Allow: GET'); $this->stop(405); }
        if (!preg_match('#^/pay/([a-f0-9]{40})$#D', $path, $match)) $this->stop(404);
        try {
            $request = $this->service->byToken($match[1]);
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 404) throw $error;
            $this->stop(404);
        }
        try {
            $request = $this->service->refreshForVisitor($request);
        } catch (PaymentGatewayException) {
            // The page still shows the last known state.
        }
        $tr = $this->t;
        $institution = (string)$this->pdo->query('SELECT institution_name FROM system_settings ORDER BY id LIMIT 1')->fetchColumn();
        require $this->root . '/templates/payment/visitor.php';
    }

    private function stop(int $code): never
    {
        http_response_code($code);
        exit([403 => 'Forbidden', 404 => 'Not found.', 405 => 'Method not allowed.'][$code]);
    }
}
