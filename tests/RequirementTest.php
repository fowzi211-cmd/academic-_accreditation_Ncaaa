<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\GovernedDocument\DocumentWorkflow;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Repositories\RequirementChecks;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\RequirementService;
use QualitySystem\Support\Translator;

final class RequirementTest extends TestCase
{
    private const TODAY = '2026-12-29';

    private static function state(string $kind, array $record = [], array $documents = [], int $evidence = 0, int $files = 0, ?array $check = null): string
    {
        return RequirementRules::state(['kind' => $kind], $record, $documents, $evidence, $files, $check, self::TODAY);
    }

    public function testAFileCountsOnlyAfterReview(): void
    {
        self::assertSame('missing', self::state('file'));
        self::assertSame('progress', self::state('file', [], [], 1));
        self::assertSame('awaiting', self::state('file', [], [], 1, 1));
        self::assertSame('complete', self::state('file', ['review_status' => 'Accepted'], [], 1, 1));
        self::assertSame('returned', self::state('file', ['review_status' => 'Returned'], [], 1, 1));
        self::assertSame('progress', self::state('file', ['review_status' => 'Accepted'], [], 1, 0), 'acceptance without a file proves nothing');
        self::assertSame('not_applicable', self::state('file', ['not_applicable_reason' => 'لا يوجد تدريب']));
    }

    public function testADocumentCountsWhilePublishedAndInDate(): void
    {
        $document = ['published' => true, 'review_due' => '2027-01-01', 'open' => false];
        self::assertSame('complete', self::state('doc', [], [$document]));
        self::assertSame('complete', self::state('doc', [], [['review_due' => self::TODAY] + $document]));
        self::assertSame('expired', self::state('doc', [], [['review_due' => '2026-12-28'] + $document]));
        self::assertSame('progress', self::state('doc', [], [['published' => false, 'open' => true] + $document]));
    }

    public function testAutomaticChecksNeedEverything(): void
    {
        self::assertSame('missing', self::state('check', check: [0, 50]));
        self::assertSame('progress', self::state('check', check: [49, 50]));
        self::assertSame('complete', self::state('check', check: [50, 50]));
        self::assertSame('missing', self::state('check', check: [0, 0]));
        self::assertSame('complete', self::state('check', ['review_status' => 'Accepted'], check: [10, 50]));
    }

    public function testDueDatesFollowTheCycle(): void
    {
        $cycle = ['starts_on' => '2026-08-23', 'ends_on' => '2027-06-30'];
        self::assertSame('2026-09-22', RequirementRules::dueDate(null, $cycle, 'start'));
        self::assertSame('2027-06-30', RequirementRules::dueDate(null, $cycle, 'end'));
        self::assertSame('2027-01-10', RequirementRules::dueDate('2027-01-10', $cycle, 'end'));
        self::assertNull(RequirementRules::dueDate(null, null, 'mid'));
        self::assertTrue(RequirementRules::isLate('awaiting', '2026-12-28', self::TODAY));
        self::assertFalse(RequirementRules::isLate('missing', self::TODAY, self::TODAY));
        self::assertFalse(RequirementRules::isLate('complete', '2026-12-01', self::TODAY));
    }

    public function testCompletionIgnoresWhatDoesNotApplyAndNeverRoundsUp(): void
    {
        self::assertSame(50, RequirementRules::percent(['complete', 'missing', 'not_applicable']));
        self::assertSame(99, RequirementRules::percent([...array_fill(0, 199, 'complete'), 'missing']));
        self::assertSame(0, RequirementRules::percent(['not_applicable']));
    }

    public function testCatalogueIsComplete(): void
    {
        $items = RequirementCatalogue::requirements();
        self::assertCount(count($items), array_unique(array_column($items, 'catalogue_key')));
        self::assertCount(48, array_unique(array_column($items, 'criterion')));
        $ar = new Translator('ar');
        foreach ($items as $item) {
            $key = $item['catalogue_key'];
            self::assertNotNull(RequirementCatalogue::criterionTitle($item['criterion'], 'en'), $key);
            self::assertContains($item['function_key'], RequirementRules::FUNCTIONS, $key);
            self::assertNotSame('', $item['title_ar'], $key);
            self::assertNotSame('', $item['title_en'], $key);
            if ($item['kind'] === 'check') self::assertContains($item['kind_detail'], RequirementChecks::KEYS, $key);
            if ($item['kind'] === 'doc') self::assertContains($item['kind_detail'], DocumentWorkflow::TYPES, $key);
        }
        foreach (RequirementChecks::KEYS as $key) {
            self::assertNotSame("check_$key", $ar->get("check_$key"));
            self::assertArrayHasKey($key, RequirementChecks::PAGES);
        }
        foreach (RequirementRules::FUNCTIONS as $key) self::assertNotSame("function_$key", $ar->get("function_$key"));
        foreach (RequirementRules::STATES as $key) self::assertNotSame("reqstate_$key", $ar->get("reqstate_$key"));
    }

    public function testRolesAreLimited(): void
    {
        self::assertTrue(RequirementService::mayContribute('Faculty', 7, ['owner_id' => 7]));
        self::assertFalse(RequirementService::mayContribute('Faculty', 7, ['owner_id' => 8]));
        self::assertFalse(RequirementService::mayContribute('Reviewer', 7, ['owner_id' => null]));
        self::assertFalse(PermissionMatrix::allows('Faculty', 'requirements', 'view_all'));
        self::assertFalse(PermissionMatrix::allows('Program Leader', 'requirements', 'review'));
        self::assertFalse(PermissionMatrix::allows('Program Leader', 'requirements', 'catalogue'));
    }
}
