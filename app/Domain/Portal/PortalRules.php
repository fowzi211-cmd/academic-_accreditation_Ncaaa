<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Portal;

/** A university on the public entry page: its names and the address of its own copy. */
final class PortalRules
{
    /** @return array{0:array<string,mixed>,1:list<array>} values and problems */
    public static function read(array $input): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $address = self::address($text('address'));
        $values = ['name_ar' => $text('name_ar'), 'name_en' => $text('name_en'), 'address' => $address ?? $text('address'), 'is_listed' => empty($input['is_listed']) ? 0 : 1];
        $problems = [];
        if ($values['name_ar'] === '' || mb_strlen($values['name_ar']) > 255 || mb_strlen($values['name_en']) > 255) $problems[] = ['error_portal_name'];
        if ($address === null) $problems[] = ['error_portal_address'];
        return [$values, $problems];
    }

    /** A secure address without account details, query or fragment, and without a slash at the end. */
    public static function address(string $address): ?string
    {
        if (strlen($address) > 190 || filter_var($address, FILTER_VALIDATE_URL) === false) return null;
        $parts = parse_url($address);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '' || array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment']))) return null;
        return 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '') . rtrim($parts['path'] ?? '', '/');
    }
}
