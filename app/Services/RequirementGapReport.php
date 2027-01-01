<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Support\Translator;
use QualitySystem\Support\WordDocument;

/** Word list of what is still missing, by standard, with owner and due date. */
final class RequirementGapReport
{
    public function __construct(private readonly Translator $t) {}

    public function build(array $program, ?array $cycle, array $rows, array $institution): string
    {
        $t = $this->t;
        $title = $t->get('gap_report') . ($cycle !== null ? ' ' . $cycle['label'] : '');
        $word = new WordDocument($t->direction() === 'rtl', $title, $title . ' · ' . date('Y-m-d'), $t->get('page'));
        $place = array_filter([$institution['institution_name'] ?? '', $institution['college_name'] ?? '', $program['program_name'] . ' ' . $program['program_code']]);
        $word->paragraph(implode("\n", $place), 'Small');
        $word->paragraph($title, 'Title');

        $standards = [];
        foreach ($rows as $row) $standards[RequirementCatalogue::standardName((string)$row['standard_code'], (string)$row['standard_title'], $this->t->language, ' - ')][] = $row;
        $summary = [[$t->get('standard'), $t->get('requirements_count'), $t->get('state_complete'), $t->get('state_late'), $t->get('readiness')]];
        foreach ($standards as $name => $items) {
            $states = array_column($items, 'state');
            $summary[] = [$name, (string)count(array_diff($states, ['not_applicable'])), (string)count(array_keys($states, 'complete', true)), (string)count(array_filter($items, static fn(array $i): bool => $i['late'])), RequirementRules::percent($states) . '%'];
        }
        $word->table($summary);
        foreach ($standards as $name => $items) {
            $gaps = array_filter($items, static fn(array $i): bool => !in_array($i['state'], RequirementRules::CLOSED, true));
            $word->heading($name);
            if (!$gaps) { $word->paragraph($t->get('no_gaps')); continue; }
            $table = [[$t->get('criterion'), $t->get('requirement'), $t->get('owner'), $t->get('due_date'), $t->get('state')]];
            foreach ($gaps as $gap) $table[] = [$gap['substandard_code'], self::title($gap, $t->language), $gap['owner_name'] ?? $t->get('function_' . $gap['function_key']) . ' (' . $t->get('unassigned') . ')', $gap['due'] ?? '—', $t->get('reqstate_' . $gap['state']) . ($gap['late'] ? ' · ' . $t->get('overdue') : '')];
            $word->table($table);
        }
        return $word->bytes();
    }

    public static function title(array $row, string $language): string
    {
        $other = $language === 'en' ? $row['title_ar'] : $row['title_en'];
        return ($language === 'en' ? $row['title_en'] : $row['title_ar']) ?: $other;
    }
}
