<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Payment;

use QualitySystem\Domain\Portal\PortalRules;

final class PaymentRules
{
    public const PROVIDERS = ['moyasar', 'hyperpay', 'tap', 'paytabs', 'stripe', 'other'];
    public const MODES = ['test', 'live'];
    public const CURRENCIES = ['SAR', 'AED', 'BHD', 'EGP', 'JOD', 'KWD', 'OMR', 'QAR', 'USD'];
    public const KEYS = ['public_key', 'secret_key', 'webhook_secret'];

    /**
     * @param array<string,bool> $kept which keys stay stored when their field is left empty
     * @return array{0:array<string,mixed>,1:array<string,string>,2:list<array>} settings, newly typed keys, problems
     */
    public static function read(array $input, array $kept): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $values = ['is_enabled' => empty($input['is_enabled']) ? 0 : 1, 'provider' => $text('provider'), 'provider_name' => $text('provider') === 'other' ? $text('provider_name') : '', 'mode' => $text('mode'), 'currency' => $text('currency'), 'public_address' => $text('public_address')];
        $typed = $problems = [];
        if ($values['public_address'] !== '') {
            $address = PortalRules::address($values['public_address']);
            // The provider calls this address from outside, so a name that only works on this computer is useless.
            if ($address === null || !str_contains((string)parse_url($address, PHP_URL_HOST), '.')) $problems[] = ['error_payment_address'];
            else $values['public_address'] = $address;
        }
        if ($values['provider'] !== '' && !in_array($values['provider'], self::PROVIDERS, true)) $problems[] = ['error_payment_provider'];
        if ($values['provider'] === 'other' && ($values['provider_name'] === '' || mb_strlen($values['provider_name']) > 100)) $problems[] = ['error_payment_provider_name'];
        if (!in_array($values['mode'], self::MODES, true)) $problems[] = ['error_payment_mode'];
        if (!in_array($values['currency'], self::CURRENCIES, true)) $problems[] = ['error_payment_currency'];
        foreach (self::MODES as $mode) foreach (self::KEYS as $key) {
            $value = $text("{$mode}_$key");
            if ($value === '') continue;
            if (strlen($value) > 500 || preg_match('/[^\x21-\x7e]/', $value)) $problems[] = ['error_payment_key'];
            // Providers that name the mode inside the key make a mix-up visible before it costs money.
            elseif (str_contains($value, $mode === 'test' ? '_live_' : '_test_')) $problems[] = ['error_payment_key_' . $mode];
            elseif ($key === 'public_key' && str_starts_with($value, 'sk_')) $problems[] = ['error_payment_key_public'];
            elseif ($values['provider'] === 'moyasar' && $key !== 'webhook_secret' && !str_starts_with($value, ($key === 'public_key' ? 'pk_' : 'sk_') . $mode . '_')) $problems[] = ['error_payment_key_moyasar'];
            else $typed["{$mode}_$key"] = $value;
        }
        if ($typed !== [] && $values['provider'] === '') $problems[] = ['error_payment_provider'];
        if ($values['is_enabled'] === 1 && !$problems) {
            $has = static fn(string $key): bool => isset($typed[$key]) || !empty($kept[$key]);
            if ($values['provider'] === '' || !$has($values['mode'] . '_public_key') || !$has($values['mode'] . '_secret_key')) $problems[] = ['error_payment_incomplete'];
        }
        return [$values, $typed, array_values(array_unique($problems, SORT_REGULAR))];
    }
}
