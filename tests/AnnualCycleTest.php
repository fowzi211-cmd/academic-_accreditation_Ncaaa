<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\AnnualCycle\AnnualCycleRules;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Support\Translator;

final class AnnualCycleTest extends TestCase
{
    private const YEAR = ['starts_on' => '2026-08-23', 'ends_on' => '2027-06-30'];

    private static function row(string $key, string $state, string $due = '2027-06-30', bool $late = false): array
    {
        return ['catalogue_key' => $key, 'state' => $state, 'due' => $due, 'late' => $late];
    }

    /** @return array<string,array> */
    private static function steps(array ...$rows): array
    {
        return array_column(AnnualCycleRules::steps(array_values($rows)), null, 'key');
    }

    public function testEveryStepUsesSuggestedRequirementsOnce(): void
    {
        $known = array_column(RequirementCatalogue::requirements(), 'catalogue_key');
        $used = array_merge(...array_values(AnnualCycleRules::STEPS));
        self::assertSame([], array_diff($used, $known));
        self::assertSame(count($used), count(array_unique($used)));
        self::assertContains(AnnualCycleRules::REPORT_REQUIREMENT, AnnualCycleRules::STEPS['report']);
        self::assertContains(AnnualCycleRules::PLAN_REQUIREMENT, AnnualCycleRules::STEPS['improvement']);
    }

    public function testStateOfAStep(): void
    {
        $state = static fn(array ...$rows): string => self::steps(...$rows)['kpis']['state'];
        self::assertSame('missing', $state(self::row('1-2-2.1', 'missing'), self::row('1-2-2.2', 'missing')));
        self::assertSame('progress', $state(self::row('1-2-2.1', 'complete'), self::row('1-2-2.2', 'missing')));
        self::assertSame('awaiting', $state(self::row('1-2-2.1', 'complete'), self::row('1-2-2.2', 'awaiting')));
        self::assertSame('complete', $state(self::row('1-2-2.1', 'complete')));
        self::assertSame('late', $state(self::row('1-2-2.1', 'awaiting', '2026-09-22', true), self::row('1-2-2.2', 'complete')));
    }

    public function testRemovedRequirementsDoNotCount(): void
    {
        $steps = self::steps(self::row('1-2-2.1', 'not_applicable'), self::row('2-3-1.1', 'missing', '2027-01-10'), self::row('2-3-5.2', 'complete', '2026-10-01'), ['catalogue_key' => null] + self::row('x', 'missing'));
        self::assertSame(['courses'], array_keys($steps));
        self::assertSame([1, 2, '2027-01-10'], [$steps['courses']['done'], $steps['courses']['total'], $steps['courses']['due']]);
    }

    public function testActionNeedsTitleMeasureOwnerAndDateInTheYear(): void
    {
        $good = ['title' => ' إضافة تدريب ', 'target' => 'رضا 80%', 'source_type' => 'kpi', 'owner_user_id' => '5', 'due_date' => '2027-01-01', 'substandard_id' => '3'];
        $read = static fn(array $changes): array => AnnualCycleRules::read($changes + $good, [5], [3], self::YEAR);
        self::assertSame([], $read([])[1]);
        self::assertSame('إضافة تدريب', $read([])[0]['title']);
        foreach (['error_action_title' => ['title' => ' '], 'error_action_target' => ['target' => ''], 'error_action_source' => ['source_type' => 'x'], 'error_action_owner' => ['owner_user_id' => '6'], 'error_criterion' => ['substandard_id' => '9'], 'error_date' => ['due_date' => '2027-02-30'], 'error_action_reason' => ['reason' => str_repeat('ب', 5001)]] as $problem => $input) self::assertSame([[$problem]], $read($input)[1], $problem);
        self::assertSame('error_action_date', $read(['due_date' => '2027-07-01'])[1][0][0]);
        self::assertNotSame([], $read(['title' => ['x']])[1]);
    }

    public function testShareCountsOnlyWhatStillMatters(): void
    {
        self::assertSame(0, AnnualCycleRules::percent([]));
        self::assertSame(50, AnnualCycleRules::percent(['Verified', 'Done', 'Cancelled', 'Carried']));
        self::assertSame(66, AnnualCycleRules::percent(['Verified', 'Verified', 'Open']));
    }

    public function testPreviousYearAndUnwrittenSections(): void
    {
        $cycles = [['id' => 3, 'starts_on' => '2027-08-01'], ['id' => 2] + self::YEAR, ['id' => 1, 'starts_on' => '2025-08-24']];
        self::assertSame(2, AnnualCycleRules::previous($cycles, $cycles[0])['id']);
        self::assertNull(AnnualCycleRules::previous($cycles, $cycles[2]));
        self::assertSame(['achievements', 'outcomes', 'challenges'], AnnualCycleRules::unwritten(['summary' => 'x', 'outcomes' => " \n"]));
    }

    public function testEveryChoiceHasAText(): void
    {
        foreach (['ar', 'en'] as $language) {
            $t = new Translator($language);
            foreach (['yearstep_' => array_keys(AnnualCycleRules::STEPS), 'stepstate_' => ['complete', 'awaiting', 'progress', 'missing', 'late'], 'source_' => AnnualCycleRules::SOURCES, 'action_' => AnnualCycleRules::STATES, 'report_' => array_keys(AnnualCycleRules::SECTIONS), 'update_' => ['created', 'changed', 'progress', 'done', 'verified', 'returned', 'cancelled', 'carried']] as $prefix => $keys) foreach ($keys as $key) self::assertNotSame($prefix . $key, $t->get($prefix . $key));
            foreach (array_keys(AnnualCycleRules::SECTIONS) as $key) self::assertNotSame("report_{$key}_hint", $t->get("report_{$key}_hint"));
        }
    }

    public function testFacultyOnlyFollowTheirOwnActions(): void
    {
        self::assertTrue(PermissionMatrix::allows('Faculty', 'annual_cycle', 'view'));
        foreach (['view_all', 'plan', 'verify', 'approve'] as $action) self::assertFalse(PermissionMatrix::allows('Faculty', 'annual_cycle', $action));
        self::assertTrue(PermissionMatrix::allows('Reviewer', 'annual_cycle', 'verify'));
        self::assertFalse(PermissionMatrix::allows('Reviewer', 'annual_cycle', 'plan'));
    }
}
