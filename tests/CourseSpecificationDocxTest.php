<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Support\CourseSpecificationDocx;

final class CourseSpecificationDocxTest extends TestCase
{
    public function testGeneralValuesAreFoundByLabel(): void
    {
        $general = CourseSpecificationDocx::general([
            ['1. Credit hours: ( 3 )'], ['3 Hrs = 2 Theoretical + 1 Practical'], ['2. Course type'],
            ['A.', '☐ College', '☒ Department'], ['B.', '☒Required', '☐ Elective'],
            ['3. Level/year at which this course is offered: Level 5/ Third Year)'],
            ['4. Course general Description:'], ['About the course'],
            ['5. Pre-requirements for this course (if any):'],
            ['6. Co-requisites for this course (if any):'], ['N/A'],
            ['7. Course Main Objective(s):'], ['Objective'],
        ]);

        self::assertSame([3.0, 2.0, 1.0], [$general['credit_hours'], $general['theoretical_hours'], $general['practical_hours']]);
        self::assertSame(['Level 5/ Third Year', 'Department', 'Required'], [$general['level'], $general['scope'], $general['requirement']]);
        self::assertSame(['About the course', '', 'N/A', 'Objective'], [$general['description'], $general['prerequisites'], $general['corequisites'], $general['objectives']]);
    }

    public function testNestedTablesDoNotShiftTheFollowingTables(): void
    {
        $tables = CourseSpecificationDocx::tables($this->document(
            $this->table([['first<nested/>']]) . $this->table([['second']])
        ));

        self::assertCount(2, $tables);
        self::assertSame('second', $tables[1][0][0]);
    }

    public function testSharedOutcomeColumnsAndModuleHours(): void
    {
        $empty = $this->table([['x']]);
        $tables = CourseSpecificationDocx::tables($this->document(str_repeat($empty, 4)
            . $this->table([['1.1', 'Outcome', 'K1', 'S9', 'Lecture', 'Exam']])
            . $this->table([['No', 'List of Topics', 'Hours'], ['', 'Module 1: Basics', '8'], ['', 'Topic 1.1: One', '4'], ['', 'Topic 1.2: Two', '4'], ['Total', '8']])));

        self::assertSame(['1.1', 'Outcome', 'K1', 'Lecture', 'Exam'], $tables[4][0]);
        self::assertSame(['', '4', '4'], array_column(array_slice($tables[5], 1, 3), 2));
    }

    public function testCourseCodeFromFilename(): void
    {
        self::assertSame('HP2003', CourseSpecificationDocx::codeFromFilename('15_HP2003_Introduction_V2.docx'));
        self::assertSame('EPI2004', CourseSpecificationDocx::codeFromFilename('19_Epi2004_Basic.docx'));
        self::assertSame('HP4026', CourseSpecificationDocx::codeFromFilename('48_HP4026-Islamic.docx'));
        self::assertSame('', CourseSpecificationDocx::codeFromFilename('notes.docx'));
    }

    public function testNoShowStatementUsesAPlaceholder(): void
    {
        foreach (glob(dirname(__DIR__) . '/*.php') ?: [] as $file) {
            self::assertDoesNotMatchRegularExpression('/SHOW (TABLES|COLUMNS)[^"\']*LIKE\s*[:?]/', (string)file_get_contents($file), basename($file) . ': MariaDB rejects this with native prepares.');
        }
    }

    private function table(array $rows): string
    {
        $xml = '';
        foreach ($rows as $row) {
            $xml .= '<w:tr>';
            foreach ($row as $cell) {
                $nested = str_contains($cell, '<nested/>') ? '<w:tbl><w:tr><w:tc><w:p><w:r><w:t>inner</w:t></w:r></w:p></w:tc></w:tr></w:tbl>' : '';
                $xml .= '<w:tc><w:p><w:r><w:t>' . str_replace('<nested/>', '', $cell) . '</w:t></w:r></w:p>' . $nested . '</w:tc>';
            }
            $xml .= '</w:tr>';
        }
        return '<w:tbl>' . $xml . '</w:tbl>';
    }

    private function document(string $body): string
    {
        return '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>' . $body . '</w:body></w:document>';
    }
}
