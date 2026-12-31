<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Activity;

/** Kinds of daily activity and how an entry is checked. No database access. */
final class ActivityRules
{
    /** kind => criteria it usually supports, most likely first */
    public const TYPES = [
        'workshop' => ['4-0-5', '2-3-2'],
        'student' => ['3-0-5'],
        'community' => ['4-0-4'],
        'advising' => ['3-0-3', '3-0-4'],
        'awareness' => ['3-0-2', '1-1-8', '5-0-2'],
        'teaching' => ['2-3-4', '2-3-1', '2-2-5'],
        'assessment' => ['2-3-5', '2-1-4'],
        'training' => ['2-2-6'],
        'research' => ['4-0-3'],
        'partners' => ['1-1-6', '2-1-2', '3-0-6'],
        'survey' => ['3-0-7', '2-3-3', '1-1-3'],
        'curriculum' => ['2-2-1', '2-2-7'],
        'resources' => ['5-0-1', '5-0-3'],
        'other' => [],
    ];
    /** new: nobody has decided yet. used: linked to a requirement. noted: kept without being proof. */
    public const STATES = ['new', 'returned', 'used', 'noted'];
    public const MAX_FILES = 10;
    /** Longest gap allowed between the activity and its entry. */
    private const YEARS_BACK = 5;

    /** @param array<string,int> $criteria criterion code => id */
    public static function suggestedCriterion(string $type, array $criteria): ?int
    {
        foreach (self::TYPES[$type] ?? [] as $code) if (isset($criteria[$code])) return $criteria[$code];
        return null;
    }

    /**
     * @param array<string,int> $criteria
     * @return array{0:array<string,mixed>, 1:list<array{0:string}>} values to store and problems
     */
    public static function read(array $input, array $criteria, string $today): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $problems = [];
        if ($text('title') === '' || mb_strlen($text('title')) > 200) $problems[] = ['error_activity_title'];
        if (!isset(self::TYPES[$text('type_key')])) $problems[] = ['error_activity_type'];
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $text('activity_date'));
        if ($date === false || $date->format('Y-m-d') !== $text('activity_date')) $problems[] = ['error_date'];
        elseif ($text('activity_date') > $today || $date < (new \DateTimeImmutable($today))->modify('-' . self::YEARS_BACK . ' years')) $problems[] = ['error_activity_date'];
        if (mb_strlen($text('details')) > 5000) $problems[] = ['error_activity_details'];
        $people = $text('participants') !== '' ? filter_var($text('participants'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]) : null;
        if ($people === false) $problems[] = ['error_participants'];
        $criterion = $text('substandard_id') !== '' ? (int)$text('substandard_id') : self::suggestedCriterion($text('type_key'), $criteria);
        if ($criterion !== null && !in_array($criterion, $criteria, true)) $problems[] = ['error_criterion'];
        return [['title' => $text('title'), 'type_key' => $text('type_key'), 'activity_date' => $text('activity_date'), 'details' => $text('details') !== '' ? $text('details') : null, 'participants' => $people, 'substandard_id' => $criterion], $problems];
    }

    /** The academic year the activity took place in. */
    public static function cycleOf(array $cycles, string $date): ?array
    {
        foreach ($cycles as $cycle) if ($cycle['starts_on'] <= $date && $date <= $cycle['ends_on']) return $cycle;
        return null;
    }

    /** Turns the browser's list for one multiple file field into one entry per chosen file. */
    public static function fileList(mixed $field): array
    {
        if (!is_array($field) || !is_array($field['name'] ?? null)) return [];
        $files = [];
        foreach (array_keys($field['name']) as $i) {
            if (($field['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $files[] = ['name' => (string)$field['name'][$i], 'tmp_name' => (string)($field['tmp_name'][$i] ?? ''), 'size' => (int)($field['size'][$i] ?? 0), 'error' => (int)$field['error'][$i]];
        }
        return $files;
    }
}
