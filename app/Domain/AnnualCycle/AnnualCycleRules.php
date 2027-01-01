<?php

declare(strict_types=1);

namespace QualitySystem\Domain\AnnualCycle;

use DateTimeImmutable;
use QualitySystem\Domain\Requirement\RequirementRules;

/** Steps of the quality year, the improvement plan and the annual report. No database access. */
final class AnnualCycleRules
{
    /** Step => suggested requirements that make it up. Requirements a program removed are simply not counted. */
    public const STEPS = [
        'plan' => ['1-1-4.1', '1-2-1.2', '1-1-6.1', '3-0-5.1', '4-0-5.1'],
        'specifications' => ['2-2-1.1', '2-2-2.1', '2-2-2.2', '2-2-4.2'],
        'midyear' => ['2-1-2.2', '2-2-5.1', '3-0-1.2', '3-0-4.1'],
        'courses' => ['2-3-1.1', '2-3-5.2'],
        'surveys' => ['1-1-1.3', '1-1-3.1', '2-3-3.2', '3-0-6.2', '3-0-7.1'],
        'outcomes' => ['2-1-4.2'],
        'kpis' => ['1-2-2.1', '1-2-2.2'],
        'report' => ['1-2-3.1', '1-1-4.2'],
        'committee' => ['1-2-2.3'],
        'improvement' => ['1-2-3.2', '1-1-3.2', '3-0-7.2'],
    ];
    public const REPORT_REQUIREMENT = '1-2-3.1';
    public const PLAN_REQUIREMENT = '1-2-3.2';

    public const SOURCES = ['kpi', 'course_report', 'outcomes', 'survey', 'requirement', 'review', 'committee', 'activity', 'other'];
    public const STATES = ['Open', 'Done', 'Verified', 'Cancelled', 'Carried'];

    /** Report sections in order; the marked ones must be written before approval. */
    public const SECTIONS = ['summary' => true, 'achievements' => true, 'courses' => false, 'outcomes' => true, 'kpis' => false, 'surveys' => false, 'activities' => false, 'requirements' => false, 'challenges' => true, 'improvement' => false];

    /**
     * @param list<array> $rows requirements of the year with state, due and late
     * @return list<array{key:string, done:int, total:int, due:?string, state:string, rows:list<array>}>
     */
    public static function steps(array $rows): array
    {
        $byKey = [];
        foreach ($rows as $row) if ($row['catalogue_key'] !== null && $row['state'] !== 'not_applicable') $byKey[$row['catalogue_key']] = $row;
        $steps = [];
        foreach (self::STEPS as $key => $wanted) {
            $mine = array_values(array_intersect_key($byKey, array_flip($wanted)));
            if (!$mine) continue;
            $open = array_filter($mine, static fn(array $row): bool => !in_array($row['state'], RequirementRules::CLOSED, true));
            $dates = array_filter(array_column($open ?: $mine, 'due'));
            $states = array_column($open, 'state');
            $steps[] = [
                'key' => $key, 'done' => count($mine) - count($open), 'total' => count($mine), 'rows' => $mine,
                // The next date that matters: the first one still open, or the last one when all is done.
                'due' => $dates ? ($open ? min($dates) : max($dates)) : null,
                'state' => match (true) {
                    !$open => 'complete',
                    array_filter(array_column($open, 'late')) !== [] => 'late',
                    array_diff($states, ['awaiting']) === [] => 'awaiting',
                    count($open) < count($mine) || array_diff($states, ['missing']) !== [] => 'progress',
                    default => 'missing',
                },
            ];
        }
        return $steps;
    }

    /**
     * @param list<int> $users who may own an action
     * @param list<int> $criteria known criteria
     * @return array{0:array, 1:list<array>} values and problems
     */
    public static function read(array $input, array $users, array $criteria, array $cycle): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $values = [
            'source_type' => $text('source_type'), 'title' => $text('title'), 'reason' => $text('reason') !== '' ? $text('reason') : null, 'target' => $text('target'),
            'substandard_id' => $text('substandard_id') !== '' ? (int)$text('substandard_id') : null, 'owner_user_id' => (int)$text('owner_user_id'), 'due_date' => $text('due_date'),
        ];
        $problems = [];
        if ($values['title'] === '' || mb_strlen($values['title']) > 200) $problems[] = ['error_action_title'];
        if ($values['target'] === '' || mb_strlen($values['target']) > 500) $problems[] = ['error_action_target'];
        if (mb_strlen((string)$values['reason']) > 5000) $problems[] = ['error_action_reason'];
        if (!in_array($values['source_type'], self::SOURCES, true)) $problems[] = ['error_action_source'];
        if (!in_array($values['owner_user_id'], $users, true)) $problems[] = ['error_action_owner'];
        if ($values['substandard_id'] !== null && !in_array($values['substandard_id'], $criteria, true)) $problems[] = ['error_criterion'];
        if (!self::isDate($values['due_date'])) $problems[] = ['error_date'];
        elseif ($values['due_date'] < $cycle['starts_on'] || $values['due_date'] > $cycle['ends_on']) $problems[] = ['error_action_date', ['from' => $cycle['starts_on'], 'to' => $cycle['ends_on']]];
        return [$values, $problems];
    }

    /** The year that comes right before another one. Newest first in. */
    public static function previous(array $cycles, array $cycle): ?array
    {
        foreach ($cycles as $item) if ($item['starts_on'] < $cycle['starts_on']) return $item;
        return null;
    }

    /** Verified share of the actions that still count, rounded down so 100 means everything. */
    public static function percent(array $states): int
    {
        $counted = array_filter($states, static fn(string $state): bool => !in_array($state, ['Cancelled', 'Carried'], true));
        return $counted ? intdiv(100 * count(array_keys($counted, 'Verified', true)), count($counted)) : 0;
    }

    /** @param array<string,string> $bodies @return list<string> sections still to be written */
    public static function unwritten(array $bodies): array
    {
        return array_values(array_filter(array_keys(array_filter(self::SECTIONS)), static fn(string $key): bool => trim($bodies[$key] ?? '') === ''));
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
