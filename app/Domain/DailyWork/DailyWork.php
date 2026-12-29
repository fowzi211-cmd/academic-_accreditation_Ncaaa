<?php

declare(strict_types=1);

namespace QualitySystem\Domain\DailyWork;

use DateTimeImmutable;

/** Sorts work into what is late, close, or waiting for a decision. No database access. */
final class DailyWork
{
    public const SECTIONS = ['late', 'week', 'waiting', 'month'];
    /** Counted on the menu. Work due later in the month does not need action today. */
    public const URGENT = ['late', 'week', 'waiting'];

    /** Null means the work is not close enough to show. */
    public static function section(?string $due, string $today, bool $waiting = false): ?string
    {
        if ($due !== null && $due < $today) return 'late';
        if ($waiting) return 'waiting';
        if ($due === null) return null;
        $days = self::days($due, $today);
        return $days <= 7 ? 'week' : ($days <= 30 ? 'month' : null);
    }

    /** Days until the due date, negative when it has passed. */
    public static function days(string $due, string $today): int
    {
        return (int)(new DateTimeImmutable($today))->diff(new DateTimeImmutable($due))->format('%r%a');
    }

    /**
     * @param list<array{due:?string, waiting:bool, ...}> $items
     * @return array{sections:array<string,list<array>>, later:int, urgent:int}
     */
    public static function arrange(array $items, string $today): array
    {
        $sections = array_fill_keys(self::SECTIONS, []);
        $later = 0;
        foreach ($items as $item) {
            $section = self::section($item['due'], $today, $item['waiting']);
            if ($section === null) $later++;
            else $sections[$section][] = $item + ['days' => $item['due'] !== null ? self::days($item['due'], $today) : null];
        }
        foreach ($sections as &$list) usort($list, static fn(array $a, array $b): int => [$a['due'] ?? '9999', $a['title']] <=> [$b['due'] ?? '9999', $b['title']]);
        return ['sections' => $sections, 'later' => $later, 'urgent' => array_sum(array_map(static fn(string $key): int => count($sections[$key]), self::URGENT))];
    }

    /** The academic year in progress; between years, the last one that started. Newest first in, one out. */
    public static function currentCycle(array $cycles, string $today): ?array
    {
        foreach ($cycles as $cycle) if ($cycle['starts_on'] <= $today) return $cycle;
        return $cycles[array_key_last($cycles)] ?? null;
    }
}
