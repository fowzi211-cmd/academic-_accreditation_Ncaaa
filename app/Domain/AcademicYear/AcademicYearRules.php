<?php

declare(strict_types=1);

namespace QualitySystem\Domain\AcademicYear;

use DateTimeImmutable;

/** Names and dates of the academic year. No database access. */
final class AcademicYearRules
{
    private const LONGEST_DAYS = 550;
    private const WARN_DAYS = 30;

    /**
     * @param list<array> $others the other years of the same program
     * @return list<array> problems, empty when the year can be saved
     */
    public static function problems(string $label, string $start, string $end, array $others): array
    {
        $problems = [];
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} \/-]{0,19}$/u', $label)) $problems[] = ['error_cycle_label'];
        foreach ($others as $other) if (mb_strtolower($other['label']) === mb_strtolower($label)) $problems[] = ['error_year_exists'];
        if (!self::isDate($start) || !self::isDate($end) || $start >= $end) return [...$problems, ['error_cycle_dates']];
        if ((new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days > self::LONGEST_DAYS) $problems[] = ['error_year_long'];
        // A day belongs to one year only, otherwise proof could count twice.
        foreach ($others as $other) if ($other['starts_on'] <= $end && $start <= $other['ends_on']) $problems[] = ['error_year_overlap', ['year' => $other['label']]];
        return $problems;
    }

    public static function state(array $year, string $today): string
    {
        return $year['ends_on'] < $today ? 'past' : ($year['starts_on'] > $today ? 'upcoming' : 'current');
    }

    /** The year after the newest one, as a starting point for the form. */
    public static function next(array $years): array
    {
        if ($years === []) return [];
        $last = array_reduce($years, static fn(?array $a, array $b): array => $a === null || $b['starts_on'] > $a['starts_on'] ? $b : $a);
        return ['label' => (string)preg_replace_callback('/\d{4}/', static fn(array $m): string => (string)((int)$m[0] + 1), $last['label']),
            'starts_on' => self::yearLater($last['starts_on']), 'ends_on' => self::yearLater($last['ends_on'])];
    }

    /** What planners have to do about the years: add the first, or the next one. Null when nothing is needed. */
    public static function gap(array $years, string $today): ?string
    {
        if ($years === []) return 'missing';
        $end = max(array_column($years, 'ends_on'));
        if ($end < $today) return 'ended';
        return $end <= (new DateTimeImmutable($today))->modify('+' . self::WARN_DAYS . ' days')->format('Y-m-d') ? 'ending' : null;
    }

    private static function yearLater(string $date): string
    {
        // 29 February becomes 28 February.
        $later = ((int)substr($date, 0, 4) + 1) . substr($date, 4);
        return self::isDate($later) ? $later : substr($later, 0, 8) . '28';
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value && $value >= '2000-01-01' && $value < '2100-01-01';
    }
}
