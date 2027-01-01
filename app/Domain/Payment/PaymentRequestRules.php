<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Payment;

final class PaymentRequestRules
{
    /** Currencies divided into 1000 parts. The others here have 100. */
    private const THOUSANDTHS = ['BHD', 'JOD', 'KWD', 'OMR'];
    /** Smallest amount the provider accepts, in the smallest unit of the currency. */
    private const SMALLEST = 100;
    private const LARGEST = 99_999_999_999;
    public const STATUSES = ['initiated', 'paid', 'failed', 'refunded', 'canceled', 'on_hold', 'expired', 'voided'];
    /** States in which the payer may still pay. */
    public const OPEN = ['initiated', 'failed'];
    /** Nothing more is expected after these, apart from a refund. */
    public const SETTLED = ['paid', 'refunded', 'canceled', 'expired', 'voided'];
    private const AFTER_PAID = ['paid', 'refunded', 'voided'];

    public static function decimals(string $currency): int
    {
        return in_array($currency, self::THOUSANDTHS, true) ? 3 : 2;
    }

    /** The amount in the smallest unit, or null when it is not a clear number. Never passes through a float. */
    public static function minor(string $amount, string $currency): ?int
    {
        $amount = strtr(trim($amount), array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩٫'), mb_str_split('0123456789.')));
        $decimals = self::decimals($currency);
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,' . $decimals . '}))?$/D', $amount, $part)) return null;
        $minor = (int)($part[1] . str_pad($part[2] ?? '', $decimals, '0'));
        return $minor >= self::SMALLEST && $minor <= self::LARGEST ? $minor : null;
    }

    public static function format(int $minor, string $currency): string
    {
        $decimals = self::decimals($currency);
        $digits = str_pad((string)$minor, $decimals + 1, '0', STR_PAD_LEFT);
        return preg_replace('/\B(?=(\d{3})+$)/', ',', substr($digits, 0, -$decimals)) . '.' . substr($digits, -$decimals) . ' ' . $currency;
    }

    /** @return array{0:array<string,mixed>,1:list<array>} */
    public static function read(array $input, string $currency, string $today): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $values = ['payer_name' => $text('payer_name'), 'description' => $text('description'), 'amount_minor' => self::minor($text('amount'), $currency), 'expires_on' => $text('expires_on') === '' ? null : $text('expires_on')];
        $problems = [];
        if ($values['payer_name'] === '' || mb_strlen($values['payer_name']) > 255) $problems[] = ['error_pay_payer'];
        if ($values['description'] === '' || mb_strlen($values['description']) > 250) $problems[] = ['error_pay_description'];
        if ($values['amount_minor'] === null) $problems[] = ['error_pay_amount', ['least' => self::format(self::SMALLEST, $currency)]];
        $date = $values['expires_on'];
        if ($date !== null) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($parsed === false || $parsed->format('Y-m-d') !== $date || $date < $today) $problems[] = ['error_pay_expiry'];
        }
        return [$values, $problems];
    }

    /** A late or repeated answer must not turn a paid request back into an unpaid one. */
    public static function next(string $now, string $answer): string
    {
        return in_array($now, self::AFTER_PAID, true) && !in_array($answer, self::AFTER_PAID, true) ? $now : $answer;
    }
}
