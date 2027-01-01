<?php

declare(strict_types=1);

namespace QualitySystem\Services;

/** The part of the Moyasar API that payment requests need: https://docs.moyasar.com/api/invoices/01-create-invoice */
final class MoyasarClient
{
    private const ADDRESS = 'https://api.moyasar.com/v1';

    private readonly string $address;

    public function __construct(#[\SensitiveParameter] private readonly string $secretKey)
    {
        // Tests use a local stand-in. Any other host is ignored, so the key cannot be sent elsewhere.
        $local = (string)getenv('MOYASAR_TEST_ADDRESS');
        $this->address = preg_match('#^http://127\.0\.0\.1:\d+$#D', $local) && str_starts_with($secretKey, 'sk_test_') ? $local : self::ADDRESS;
    }

    public function create(array $invoice): array
    {
        return $this->call('POST', '/invoices', $invoice);
    }

    public function show(string $reference): array
    {
        return $this->call('GET', '/invoices/' . rawurlencode($reference));
    }

    public function cancel(string $reference): array
    {
        return $this->call('PUT', '/invoices/' . rawurlencode($reference) . '/cancel');
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $request = curl_init($this->address . $path);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_USERPWD => $this->secretKey . ':',
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC, CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
        ];
        if ($method !== 'GET') $options[CURLOPT_POSTFIELDS] = $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        curl_setopt_array($request, $options);
        $answer = curl_exec($request);
        $code = (int)curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        $failure = curl_error($request);
        curl_close($request);
        $data = is_string($answer) ? json_decode($answer, true) : null;
        if ($code >= 200 && $code < 300 && is_array($data)) return $data;
        $type = is_array($data) && is_string($data['type'] ?? null) ? substr($data['type'], 0, 60) : '';
        error_log("Moyasar $method failed: status $code $type $failure");
        throw new PaymentGatewayException(match (true) {
            $code === 401, $code === 403 => 'error_pay_key',
            $code === 404 => 'error_pay_unknown',
            $code === 405 => 'error_pay_account',
            $code >= 400 && $code < 429 => 'error_pay_refused',
            default => 'error_pay_unreachable',
        }, $code);
    }
}
