<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Support\Translator;
use QualitySystem\Support\WordDocument;

/** Word log of activities by kind, for the annual report and visits. */
final class ActivityReport
{
    public function __construct(private readonly Translator $t) {}

    public function build(array $program, ?array $cycle, array $rows, array $institution): string
    {
        $t = $this->t;
        $title = $t->get('activities') . ($cycle !== null ? ' ' . $cycle['label'] : '');
        $word = new WordDocument($t->direction() === 'rtl', $title, $title . ' · ' . date('Y-m-d'), $t->get('page'));
        $word->paragraph(implode("\n", array_filter([$institution['institution_name'] ?? '', $institution['college_name'] ?? '', $program['program_name'] . ' ' . $program['program_code']])), 'Small');
        $word->paragraph($title, 'Title');
        if (!$rows) $word->paragraph($t->get('no_activities'));
        $kinds = [];
        foreach ($rows as $row) $kinds[$row['type_key']][] = $row;
        $kinds = array_filter(array_replace(array_fill_keys(array_keys(ActivityRules::TYPES), []), $kinds));
        if ($rows) {
            $summary = [[$t->get('activity_type'), $t->get('activities_count'), $t->get('participants'), $t->get('activity_used')]];
            foreach ($kinds as $kind => $items) $summary[] = [$t->get("activity_type_$kind"), (string)count($items), (string)array_sum(array_column($items, 'participants')), (string)count(array_keys(array_column($items, 'state'), 'used', true))];
            $word->table($summary);
        }
        foreach ($kinds as $kind => $items) {
            $word->heading($t->get("activity_type_$kind"));
            $table = [[$t->get('activity_date'), $t->get('activity'), $t->get('person'), $t->get('participants'), $t->get('criterion'), $t->get('state')]];
            foreach ($items as $item) $table[] = [$item['activity_date'], $item['title'] . ($item['details'] !== null ? "\n" . $item['details'] : ''), $item['author_name'], $item['participants'] !== null ? (string)$item['participants'] : '—', $item['substandard_code'] ?? '—', $t->get('activity_' . $item['state'])];
            $word->table($table);
        }
        return $word->bytes();
    }
}
