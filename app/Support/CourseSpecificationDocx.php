<?php

declare(strict_types=1);

namespace QualitySystem\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use PDO;

/** Reads the NCAAA course specification form (DOCX) for both import pages. */
final class CourseSpecificationDocx
{
    private const NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** Top-level tables only: a table nested in a cell would shift the numbers of the tables after it. */
    public static function tables(string $documentXml): array
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadXML($documentXml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::NS);

        $tables = [];
        foreach ($xpath->query('//w:tbl[not(ancestor::w:tbl)]') as $tableNode) {
            $table = [];
            foreach ($xpath->query('./w:tr|./w:sdt/w:sdtContent/w:tr', $tableNode) as $rowNode) {
                $row = [];
                foreach ($xpath->query('./w:tc|./w:sdt/w:sdtContent/w:tc', $rowNode) as $cellNode) {
                    $lines = [];
                    foreach ($xpath->query('.//w:p', $cellNode) as $paragraph) {
                        $lines[] = self::paragraph($xpath, $paragraph);
                    }
                    $row[] = trim(implode("\n", array_filter($lines, static fn(string $line): bool => $line !== '')));
                }
                if (implode('', $row) !== '') {
                    $table[] = $row;
                }
            }
            if ($table) {
                $tables[] = $table;
            }
        }

        if (isset($tables[4])) {
            $tables[4] = self::outcomeRows($tables[4]);
        }
        if (isset($tables[5])) {
            $tables[5] = self::topicRows($tables[5]);
        }

        $category = '';
        foreach ($tables[7] ?? [] as $index => $row) {
            // A second reference line under a merged heading has an empty first cell.
            $category = $row[0] !== '' ? $row[0] : $category;
            $tables[7][$index][0] = $category;
        }

        return $tables;
    }

    /** Values of the "General information" table, found by their labels instead of fixed row numbers. */
    public static function general(array $table): array
    {
        $lines = array_map(static fn(array $row): string => implode("\n", $row), $table);
        $find = static function (string $pattern) use ($lines): ?int {
            foreach ($lines as $index => $line) {
                if (preg_match($pattern, $line)) {
                    return $index;
                }
            }
            return null;
        };
        $between = static function (?int $from, ?int $to) use ($lines): string {
            if ($from === null) {
                return '';
            }
            $end = $to ?? count($lines);
            return trim(implode("\n", array_slice($lines, $from + 1, max(0, $end - $from - 1))));
        };
        $checked = static function (string $pattern) use ($table, $find): string {
            foreach ($table[$find($pattern) ?? -1] ?? [] as $cell) {
                if (str_contains($cell, '☒')) {
                    return trim(str_replace('☒', '', $cell));
                }
            }
            return '';
        };

        $creditRow = $find('/^1\.\s*Credit hours/i');
        $credit = $creditRow === null ? 0.0 : self::number(preg_replace('/^1\.\s*Credit hours\s*:?/i', '', $lines[$creditRow]));
        $hoursText = $creditRow === null ? '' : ($lines[$creditRow + 1] ?? '');
        $theoretical = self::hoursBefore('theor|theroi', $hoursText);
        $practical = self::hoursBefore('practical', $hoursText);

        $levelRow = $find('/^3\.\s*Level/i');
        $level = $levelRow === null ? '' : preg_replace('/^3\.\s*Level[^:]*:/i', '', $lines[$levelRow]);

        $description = $find('/^4\.\s*Course (general )?desc/i');
        $prerequisites = $find('/^5\.\s*Pre/i');
        $corequisites = $find('/^6\.\s*(Co|Pre)/i');
        $objectives = $find('/^7\.\s*Course main/i');

        return [
            'credit_hours' => $credit,
            'theoretical_hours' => $theoretical,
            'practical_hours' => $practical,
            'level' => trim((string)preg_replace('/\s+/u', ' ', (string)$level), " ()."),
            'scope' => $checked('/^A\./'),
            'requirement' => $checked('/^B\./'),
            'description' => $between($description, $prerequisites),
            'prerequisites' => $between($prerequisites, $corequisites),
            'corequisites' => $between($corequisites, $objectives),
            'objectives' => $between($objectives, null),
        ];
    }

    /** "15_HP2003_Introduction.docx" gives HP2003; an underscore does not count as a word boundary in \b. */
    public static function codeFromFilename(string $filename): string
    {
        return preg_match('/(?<![A-Z0-9])([A-Z]{2,6})\s*(\d{3,5}[A-Z]?)(?![A-Z0-9])/', strtoupper($filename), $match)
            ? $match[1] . $match[2]
            : '';
    }

    /** The older view page reads these columns and tables; keep them equal to the imported values. */
    public static function syncOlderFields(PDO $pdo, int $id, float $practicalHours): void
    {
        $pdo->prepare('UPDATE course_specifications SET practical_hours=:practical, specification_version=version_no,
            level_year=course_level_year, course_type_a=course_type_scope, course_type_b=requirement_type,
            course_description=course_general_description, course_objectives=course_main_objectives WHERE id=:id')
            ->execute([':practical' => $practicalHours, ':id' => $id]);
        $pdo->prepare('UPDATE course_specification_resources SET resource_text=resource_details WHERE course_specification_id=:id')->execute([':id' => $id]);
        $pdo->prepare('UPDATE course_specification_facilities SET facility_resources=required_resources WHERE course_specification_id=:id')->execute([':id' => $id]);
        $pdo->prepare('DELETE FROM course_specification_quality_assessment WHERE course_specification_id=:id')->execute([':id' => $id]);
        $pdo->prepare('INSERT INTO course_specification_quality_assessment(course_specification_id,assessment_area,assessor,assessment_methods,display_order)
            SELECT course_specification_id,assessment_area,assessor,assessment_method,display_order FROM course_specification_quality WHERE course_specification_id=:id')->execute([':id' => $id]);
    }

    private static function paragraph(DOMXPath $xpath, DOMElement $paragraph): string
    {
        $text = '';
        foreach ($xpath->query('.//w:t|.//w:tab[parent::w:r]|.//w:br', $paragraph) as $node) {
            $text .= $node->localName === 't' ? $node->nodeValue : ($node->localName === 'br' ? "\n" : ' ');
        }
        $lines = array_map(static fn(string $line): string => trim((string)preg_replace('/\s+/u', ' ', $line)), explode("\n", $text));
        return implode("\n", array_filter($lines, static fn(string $line): bool => $line !== ''));
    }

    /** A form shared by two programs has two PLO columns; the first belongs to this program. */
    private static function outcomeRows(array $rows): array
    {
        return array_map(static function (array $row): array {
            if (count($row) === 6 && preg_match('/^[123]\.\d+$/', $row[0])) {
                array_splice($row, 3, 1);
            }
            return $row;
        }, $rows);
    }

    private static function topicRows(array $rows): array
    {
        $hasNumberedTopics = false;
        foreach ($rows as $row) {
            $hasNumberedTopics = $hasNumberedTopics || preg_match('/^Topic \d/i', $row[1] ?? '') || preg_match('/^\d+\.$/', $row[0]);
        }
        $practical = false;
        $result = [];
        foreach ($rows as $row) {
            $row = array_pad($row, 3, '');
            if (strtolower($row[0]) === 'no') {
                $practical = stripos($row[1], 'practical') !== false;
            } elseif ($row[1] === '' && $row[0] !== '' && !is_numeric($row[0]) && stripos($row[0], 'total') === false) {
                $row = ['', $row[0], $row[2]];
            }
            if ($hasNumberedTopics && preg_match('/^Module \d+\s*:/i', $row[1])) {
                $row[2] = ''; // The module row repeats the sum of its topics.
            }
            if ($practical && $row[1] !== '' && strtolower($row[0]) !== 'no' && stripos($row[0], 'total') === false) {
                $row[1] = 'Practical: ' . $row[1];
            }
            $result[] = $row;
        }
        return $result;
    }

    private static function hoursBefore(string $words, string $text): float
    {
        return preg_match('/(\d+(?:\.\d+)?)\s*(?:credit\s*)?(?:h(?:ou)?rs?)?\s*,?\s*(?:' . $words . ')/i', $text, $match) ? (float)$match[1] : 0.0;
    }

    private static function number(?string $text): float
    {
        return preg_match('/\d+(?:\.\d+)?/', (string)$text, $match) ? (float)$match[0] : 0.0;
    }
}
