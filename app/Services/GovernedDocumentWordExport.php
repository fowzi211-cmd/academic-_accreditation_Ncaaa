<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use QualitySystem\Domain\GovernedDocument\DocumentText;
use QualitySystem\Support\Translator;
use QualitySystem\Support\WordDocument;

/** Word copy of one version with its approval record and version history. */
final class GovernedDocumentWordExport
{
    public function __construct(private readonly Translator $t) {}

    public function build(array $document, array $version, array $sections, array $decisions, array $versions, array $institution): string
    {
        $t = $this->t;
        $label = GovernedDocumentService::label($version);
        $word = new WordDocument($t->direction() === 'rtl', $version['title'], $document['doc_code'] . ' · ' . $version['title'] . ' · ' . $t->get('version') . ' ' . $label . ' · ' . $t->get('status_' . $version['status']), $t->get('page'));
        $place = array_filter([$institution['institution_name'] ?? '', $institution['college_name'] ?? '', $institution['department_name'] ?? '', $document['program_name'] ?? '']);
        if ($place) $word->paragraph(implode("\n", $place), 'Small');
        $word->paragraph($version['title'], 'Title');
        $word->table([
            [$t->get('code'), $document['doc_code']],
            [$t->get('type'), $t->get('type_' . $document['doc_type'])],
            [$t->get('version'), $label . ' · ' . $t->get('status_' . $version['status'])],
            [$t->get('owner'), $document['owner_name'] ?? '—'],
            [$t->get('effective_date'), $version['effective_date'] ?? '—'],
            [$t->get('next_review'), $version['next_review_date'] ?? '—'],
        ], true);
        foreach ($sections as $index => $section) {
            $word->heading(($index + 1) . '. ' . $section['heading']);
            foreach (DocumentText::blocks((string)$section['body']) as $block) {
                match ($block['type']) {
                    'table' => $word->table($block['rows']),
                    'text' => $word->paragraph($block['text']),
                    default => $word->items($block['items'], $block['type'] === 'numbers'),
                };
            }
        }
        if (!$sections) $word->paragraph($t->get('content_in_file') . ' ' . ($version['file_original_name'] ?? ''));

        $word->heading($t->get('approval_record'));
        $approvals = [];
        foreach ($decisions as $decision) if ($decision['decision'] === 'Approved') $approvals[(int)$decision['version_id']] = $decision;
        $approval = $approvals[(int)$version['id']] ?? null;
        if ($approval === null) $word->paragraph($t->get('not_approved_yet'));
        else $word->table([
            [$t->get('committee'), $approval['committee_name']],
            [$t->get('meeting'), $approval['meeting_title'] . ' · ' . $approval['meeting_date']],
            [$t->get('decision_reference'), $approval['decision_reference']],
            [$t->get('prepared_by'), $version['prepared_by_name'] ?? '—'],
            [$t->get('reviewed_by'), $version['reviewed_by_name'] ?? '—'],
        ], true);

        $word->heading($t->get('version_history'));
        $rows = [[$t->get('version'), $t->get('state'), $t->get('effective_date'), $t->get('approved_in'), $t->get('change_summary')]];
        foreach ($versions as $row) {
            $own = $approvals[(int)$row['id']] ?? null;
            $rows[] = [GovernedDocumentService::label($row), $t->get('status_' . $row['status']), $row['effective_date'] ?? '—', $own ? $own['committee_name'] . ' · ' . $own['meeting_date'] . ' · ' . $own['decision_reference'] : '—', $row['change_summary'] ?? '—'];
        }
        $word->table($rows);
        return $word->bytes();
    }
}
