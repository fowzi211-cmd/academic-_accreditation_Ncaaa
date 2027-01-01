<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

use PDO;
use QualitySystem\Services\PaymentGatewayException;
use QualitySystem\Services\PaymentRequestService;
use RuntimeException;

/**
 * Called by Moyasar after a payment, so it has no session and no form token.
 * The content of the call is ignored: it only makes the platform ask Moyasar about the request.
 */
final class PaymentNoticeController
{
    public const ADDRESS = '#^/pay/([a-f0-9]{40})/notice$#D';

    public function __construct(private readonly PDO $pdo) {}

    public function dispatch(string $path, string $method): void
    {
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=UTF-8');
        if ($method !== 'POST') { http_response_code(405); header('Allow: POST'); return; }
        preg_match(self::ADDRESS, $path, $match);
        try {
            $service = new PaymentRequestService($this->pdo);
            $request = $service->byToken($match[1] ?? '');
            $after = $service->refreshForVisitor($request, 2);
            // Not settled yet: an error status makes Moyasar call again later.
            http_response_code($after['status'] === 'initiated' ? 503 : 200);
        } catch (PaymentGatewayException) {
            http_response_code(503);
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 404) throw $error;
            http_response_code(404);
        }
    }
}
