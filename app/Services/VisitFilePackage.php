<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Domain\VisitFile\VisitFileRules;
use QualitySystem\Support\Translator;
use QualitySystem\Support\WordDocument;
use RuntimeException;
use ZipArchive;

/** Word index and the complete zip for the visiting committee. Nothing internal (owners, notes, delays) is written here. */
final class VisitFilePackage
{
    public function __construct(private readonly Translator $t) {}

    public static function percent(array $rows): int
    {
        return RequirementRules::percent(array_column($rows, 'state'));
    }

    /** @param array<string,list<list<string>>> $tables figures of the year, by heading */
    public function index(array $program, array $cycle, array $rows, array $institution, array $tables): string
    {
        $t = $this->t;
        $word = $this->word($t->get('visit_file') . ' ' . $cycle['label'], $program, $institution);
        $summary = [[$t->get('standard'), $t->get('requirements_count'), $t->get('state_complete'), $t->get('visit_files')]];
        foreach ($this->byStandard($rows) as $name => $items) $summary[] = [$name, (string)count(array_filter($items, static fn(array $i): bool => $i['state'] !== 'not_applicable')), (string)count(array_keys(array_column($items, 'state'), 'complete', true)), (string)count(VisitFileService::included($items))];
        $word->table($summary);
        $word->paragraph($t->get('visit_index_note'));
        foreach ($this->byStandard($rows) as $name => $items) {
            $word->heading($name);
            $table = [[$t->get('criterion'), $t->get('requirement'), $t->get('state'), $t->get('visit_proof')]];
            foreach ($items as $row) $table[] = [$row['substandard_code'], RequirementGapReport::title($row, $t->language), $this->state($row), $this->proofText($row)];
            $word->table($table);
        }
        foreach ($tables as $heading => $table) {
            $word->heading($heading);
            $word->table($table);
        }
        return $word->bytes();
    }

    public function selfStudy(array $program, array $cycle, array $sections, array $institution): string
    {
        $word = $this->word($this->t->get('visit_ssr') . ' ' . $cycle['label'], $program, $institution);
        foreach ($sections as $section) {
            $word->heading(RequirementCatalogue::standardName((string)$section['standard_code'], (string)($section['section_title'] ?: $section['standard_title']), $this->t->language, ' - '));
            foreach (['evidence_based_explanation', 'strengths', 'areas_for_improvement', 'action_plan', 'conclusion'] as $part) {
                if (trim((string)$section[$part]) === '') continue;
                $word->paragraph($this->t->get('ssr_' . $part), null, true);
                $word->paragraph(trim((string)$section[$part]));
            }
        }
        return $word->bytes();
    }

    /** @param array<string,string> $extra further files: name => bytes. @return string path of a temporary zip the caller deletes */
    public function zip(array $program, array $cycle, array $rows, array $institution, array $extra): string
    {
        $entries = VisitFileService::included($rows);
        $file = tempnam(sys_get_temp_dir(), 'visit');
        if ($file === false) throw new RuntimeException('Could not create the visit file.');
        // The finished zip needs as much room again while it is being written.
        if (disk_free_space(dirname($file)) < 2 * array_sum(array_column($entries, 'size')) + 50 * 1024 * 1024) {
            unlink($file);
            throw new DocumentValidationException([['error_visit_space']]);
        }
        $zip = new ZipArchive();
        $ok = $zip->open($file, ZipArchive::OVERWRITE) === true;
        $ok = $ok && $zip->addFromString('index.html', $this->html($program, $cycle, $rows, $institution, array_keys($extra)));
        foreach ($extra as $name => $bytes) $ok = $ok && $zip->addFromString($name, $bytes);
        foreach ($entries as $entry) {
            $ok = $ok && (isset($entry['path']) ? $zip->addFile($entry['path'], $entry['entry']) : $zip->addFromString($entry['entry'], $entry['build']()));
            // Office files, PDF and pictures are compressed already.
            if ($ok && isset($entry['path'])) $zip->setCompressionName($entry['entry'], ZipArchive::CM_STORE);
        }
        $ok = $ok && $zip->close();
        if (!$ok) {
            if (is_file($file)) unlink($file);
            throw new RuntimeException('Could not create the visit file.');
        }
        return $file;
    }

    /** First page of the zip. It works without a network and links to every file. */
    private function html(array $program, array $cycle, array $rows, array $institution, array $extra): string
    {
        $h = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $t = fn(string $key, array $values = []): string => $h($this->t->get($key, $values));
        $href = static fn(string $entry): string => $h(implode('/', array_map('rawurlencode', explode('/', $entry))));
        $title = $t('visit_file') . ' <bdi>' . $h($cycle['label']) . '</bdi>';
        $html = '<!doctype html><html lang="' . $this->t->language . '" dir="' . $this->t->direction() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . strip_tags($title) . '</title><style>body{font-family:"Segoe UI",Tahoma,Arial,sans-serif;line-height:1.6;max-width:1100px;margin:0 auto;padding:1rem;color:#1f2d3a}h1{margin-bottom:0}table{width:100%;border-collapse:collapse;margin-bottom:2rem}th,td{text-align:start;vertical-align:top;border-bottom:1px solid #d7dce1;padding:.5rem}th{background:#eef1f4}ul{margin:0;padding-inline-start:1.1rem}.place{color:#55606b}td:first-child{white-space:nowrap}</style></head><body>';
        $html .= '<p class="place">' . implode('<br>', array_map(static fn(string $line): string => '<bdi>' . $h($line) . '</bdi>', $this->place($program, $institution))) . '</p><h1>' . $title . '</h1><p>' . $t('visit_index_note') . '</p><ul>';
        foreach ($extra as $name) $html .= '<li><a href="' . $href($name) . '"><bdi>' . $h($name) . '</bdi></a></li>';
        $html .= '</ul>';
        foreach ($this->byStandard($rows) as $name => $items) {
            $html .= '<h2><bdi>' . $h($name) . '</bdi></h2><table><thead><tr><th>' . $t('criterion') . '</th><th>' . $t('requirement') . '</th><th>' . $t('state') . '</th><th>' . $t('visit_proof') . '</th></tr></thead><tbody>';
            foreach ($items as $row) {
                $links = '';
                foreach (VisitFileService::included([$row]) as $proof) $links .= '<li><a href="' . $href($proof['entry']) . '"><bdi>' . $h(basename($proof['entry'])) . '</bdi></a></li>';
                $html .= '<tr><td><bdi>' . $h($row['substandard_code']) . '</bdi></td><td><bdi>' . $h(RequirementGapReport::title($row, $this->t->language)) . '</bdi></td><td>' . $h($this->state($row)) . '</td><td>' . ($links !== '' ? "<ul>$links</ul>" : $h($this->proofText($row))) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        }
        return $html . '<p class="place"><bdi>' . date('Y-m-d') . '</bdi></p></body></html>';
    }

    private function word(string $title, array $program, array $institution): WordDocument
    {
        $word = new WordDocument($this->t->direction() === 'rtl', $title, $title . ' · ' . date('Y-m-d'), $this->t->get('page'));
        $word->paragraph(implode("\n", $this->place($program, $institution)), 'Small');
        $word->paragraph($title, 'Title');
        return $word;
    }

    /** @return list<string> */
    private function place(array $program, array $institution): array
    {
        return array_values(array_filter([$institution['institution_name'] ?? '', $institution['college_name'] ?? '', $program['program_name'] . ' ' . $program['program_code']]));
    }

    private function byStandard(array $rows): array
    {
        $standards = [];
        foreach ($rows as $row) $standards[RequirementCatalogue::standardName((string)$row['standard_code'], (string)$row['standard_title'], $this->t->language, ' - ')][] = $row;
        return $standards;
    }

    private function state(array $row): string
    {
        return $this->t->get('visitstate_' . VisitFileRules::outsideState($row['state']));
    }

    private function proofText(array $row): string
    {
        if ($row['state'] === 'not_applicable') return (string)$row['not_applicable_reason'];
        $names = array_map(static fn(array $proof): string => $proof['entry'], VisitFileService::included([$row]));
        if ($names) return implode("\n", $names);
        return $row['state'] === 'complete' && $row['check'] !== null ? $this->t->get('visit_from_records', ['done' => $row['check'][0], 'total' => $row['check'][1]]) : '—';
    }
}
