<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Setup\SetupRules;

final class DemoDataTest extends TestCase
{
    private static function content(): array
    {
        return require dirname(__DIR__) . '/database/demo/content.php';
    }

    public function testReferencesPointToExistingEntries(): void
    {
        $c = self::content();
        $known = array_column(RequirementCatalogue::requirements(), 'catalogue_key');
        self::assertNotEmpty($known);
        $used = array_merge(array_keys($c['documents']), array_keys($c['proof']), array_keys($c['not_applicable']), array_values($c['specification_proof']), $c['no_proof'], [$c['amendment'][0]]);
        foreach ($c['activities'] as $activity) if ($activity[5] === 'used') $used[] = $activity[6];
        self::assertSame([], array_values(array_diff($used, $known)));

        $people = array_merge(array_column($c['activities'], 0), array_column($c['improvements'], 4), array_column($c['tasks'], 1), array_filter(array_column($c['staff'], 4)), [$c['carried'][4]]);
        self::assertSame([], array_values(array_diff($people, array_keys($c['people']))));
        self::assertSame([], array_values(array_diff(array_column($c['activities'], 1), array_keys(ActivityRules::TYPES))));
    }

    public function testCurriculumIsConsistent(): void
    {
        $c = self::content();
        $courses = array_merge(...array_values($c['courses']));
        $codes = array_column($courses, 0);
        self::assertSame($codes, array_unique($codes));
        $served = array_unique(array_merge(...array_map(static fn(array $course): array => explode(' ', $course[3]), $courses)));
        self::assertEqualsCanonicalizing(array_keys($c['plos']), array_values($served));
        self::assertSame([], array_diff($c['without_specification'], $codes));
        foreach ($c['course_reports'] as [$code, $students, $passed]) {
            self::assertContains($code, $codes);
            self::assertNotContains($code, $c['without_specification']);
            self::assertLessThanOrEqual($students, $passed);
        }
    }

    public function testUniversityIsInventedAndPassesSetup(): void
    {
        $c = self::content();
        $secret = str_repeat('x', SetupRules::SHORTEST_PASSWORD);
        self::assertSame([], SetupRules::problems($c['setup'] + ['label' => '2026-2027', 'starts_on' => '2026-08-20', 'ends_on' => '2027-08-19', 'full_name' => 'A', 'email' => 'a@demo.example'], $secret, $secret));
        self::assertStringContainsString('عرض', $c['setup']['institution_name']);
        self::assertStringNotContainsString('أم القرى', json_encode($c, JSON_UNESCAPED_UNICODE));
    }

    public function testCommandStopsBeforeWritingWhenAccountsExist(): void
    {
        $script = (string)file_get_contents(dirname(__DIR__) . '/scripts/demo_data.php');
        self::assertNotFalse(strpos($script, 'SetupService::isOpen($conn)'));
        self::assertLessThan(strpos($script, 'new DemoUniversity('), strpos($script, 'SetupService::isOpen($conn)'));
        self::assertStringContainsString("PHP_SAPI !== 'cli'", $script);
    }
}
