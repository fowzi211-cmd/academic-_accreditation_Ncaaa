<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Mail;

use DateTimeImmutable;
use QualitySystem\Domain\Portal\PortalRules;
use QualitySystem\Support\Translator;

/** Checks the mail settings and decides when somebody is due a message. No database access. */
final class MailRules
{
    public const SECURITY = ['tls', 'ssl', 'none'];
    public const RHYTHMS = ['days', 'week', 'off'];
    public const MAX_TRIES = 3;

    /**
     * @param bool $kept whether the stored password stays when its field is left empty
     * @return array{0:array<string,mixed>,1:string,2:list<array>} settings, newly typed password, problems
     */
    public static function read(array $input, bool $kept): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $days = array_values(array_unique(array_filter((array)($input['send_days'] ?? []), static fn(mixed $day): bool => is_string($day) && preg_match('/^[0-6]$/D', $day) === 1)));
        sort($days);
        $values = ['is_enabled' => empty($input['is_enabled']) ? 0 : 1, 'host' => strtolower($text('host')), 'port' => ctype_digit($text('port')) ? (int)substr($text('port'), 0, 6) : 0, 'security' => $text('security'), 'username' => $text('username'), 'from_address' => $text('from_address'), 'from_name' => $text('from_name'), 'language' => $text('language'), 'send_days' => implode(',', $days), 'send_hour' => ctype_digit($text('send_hour')) ? (int)substr($text('send_hour'), 0, 3) : 99, 'platform_address' => $text('platform_address')];
        $password = is_string($input['mail_password'] ?? null) ? $input['mail_password'] : '';
        $problems = [];
        if ($values['host'] !== '' && !self::isHost($values['host'])) $problems[] = ['error_mail_host'];
        if ($values['port'] < 1 || $values['port'] > 65535) $problems[] = ['error_mail_port'];
        if (!in_array($values['security'], self::SECURITY, true)) $problems[] = ['error_mail_security'];
        if (strlen($values['username']) > 190 || preg_match('/[\x00-\x1f\x7f]/', $values['username']) || strlen($password) > 500 || preg_match('/[\x00-\x1f\x7f]/', $password)) $problems[] = ['error_mail_account'];
        if ($values['from_address'] !== '' && !self::isAddress($values['from_address'])) $problems[] = ['error_mail_from'];
        if (mb_strlen($values['from_name']) > 150 || preg_match('/[\x00-\x1f\x7f]/', $values['from_name'])) $problems[] = ['error_mail_from_name'];
        if (!in_array($values['language'], Translator::LANGUAGES, true)) $problems[] = ['error_mail_language'];
        if ($days === []) $problems[] = ['error_mail_days'];
        if ($values['send_hour'] > 23) $problems[] = ['error_mail_hour'];
        if ($values['platform_address'] !== '') {
            $address = PortalRules::address($values['platform_address']);
            // Links go to other people's computers, where "localhost" is their own machine.
            if ($address === null || preg_match('/^(?:localhost|127\..*|\[::1\])$/D', (string)parse_url($address, PHP_URL_HOST))) $problems[] = ['error_mail_platform'];
            else $values['platform_address'] = $address;
        }
        $secret = $password !== '' || ($kept && $values['username'] !== '');
        // A password must never cross the network readable.
        if ($values['security'] === 'none' && ($values['username'] !== '' || $password !== '')) $problems[] = ['error_mail_open'];
        elseif (($values['username'] !== '') !== $secret) $problems[] = ['error_mail_pair'];
        if ($values['is_enabled'] === 1 && ($values['host'] === '' || $values['from_address'] === '')) $problems[] = ['error_mail_incomplete'];
        return [$values, $password, array_values(array_unique($problems, SORT_REGULAR))];
    }

    public static function isAddress(string $address): bool
    {
        return strlen($address) <= 190 && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function isHost(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false || (strlen($host) <= 190 && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false);
    }

    /** Whether the chosen day and hour have come. A computer that was off sends later the same day. */
    public static function isTime(array $settings, DateTimeImmutable $now): bool
    {
        return in_array($now->format('w'), explode(',', $settings['send_days']), true) && (int)$now->format('G') >= (int)$settings['send_hour'];
    }

    /** First day of the week, Sunday. Someone who chose one message a week gets the next one after it. */
    public static function weekStart(DateTimeImmutable $now): string
    {
        return $now->modify('-' . $now->format('w') . ' days')->format('Y-m-d');
    }

    /** @param ?string $lastSent date of the last message that was sent */
    public static function wants(string $rhythm, ?string $lastSent, DateTimeImmutable $now): bool
    {
        return match ($rhythm) {
            'off' => false,
            'week' => $lastSent === null || $lastSent < self::weekStart($now),
            default => true,
        };
    }
}
