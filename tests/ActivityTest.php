<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\RequirementService;
use QualitySystem\Support\Translator;

final class ActivityTest extends TestCase
{
    private const TODAY = '2026-12-31';
    private const CRITERIA = ['2-3-2' => 7, '4-0-5' => 9, '3-0-5' => 11];

    private static function read(array $changes = []): array
    {
        return ActivityRules::read($changes + ['title' => ' ورشة ', 'type_key' => 'workshop', 'activity_date' => self::TODAY], self::CRITERIA, self::TODAY);
    }

    public function testThreeFieldsAreEnough(): void
    {
        [$values, $problems] = self::read();
        self::assertSame([], $problems);
        self::assertSame('ورشة', $values['title']);
        self::assertSame(9, $values['substandard_id'], 'suggested from the type');
        self::assertNull($values['participants']);
        self::assertNull(self::read(['type_key' => 'other'])[0]['substandard_id']);
        self::assertSame(7, self::read(['substandard_id' => '7'])[0]['substandard_id']);
    }

    public function testWrongEntriesAreRefused(): void
    {
        foreach (['error_activity_title' => ['title' => ' '], 'error_activity_type' => ['type_key' => 'x'], 'error_date' => ['activity_date' => '2026-02-30'], 'error_activity_date' => ['activity_date' => '2027-01-01'], 'error_participants' => ['participants' => '-1'], 'error_criterion' => ['substandard_id' => '999'], 'error_activity_details' => ['details' => str_repeat('ب', 5001)]] as $problem => $input) {
            self::assertSame([[$problem]], self::read($input)[1], $problem);
        }
        self::assertSame([['error_activity_date']], self::read(['activity_date' => '2021-12-30'])[1]);
        self::assertNotSame([], self::read(['title' => ['x']])[1]);
    }

    public function testSuggestedCriteriaExist(): void
    {
        foreach (ActivityRules::TYPES as $type => $codes) foreach ($codes as $code) self::assertNotNull(RequirementCatalogue::criterionTitle($code, 'ar'), "$type $code");
    }

    public function testTheYearIsTheOneOfTheActivity(): void
    {
        $cycles = [['id' => 2, 'starts_on' => '2026-08-23', 'ends_on' => '2027-06-30'], ['id' => 1, 'starts_on' => '2025-08-24', 'ends_on' => '2026-06-30']];
        self::assertSame(2, ActivityRules::cycleOf($cycles, self::TODAY)['id']);
        self::assertSame(1, ActivityRules::cycleOf($cycles, '2026-06-30')['id']);
        self::assertNull(ActivityRules::cycleOf($cycles, '2026-07-15'));
    }

    public function testSeveralFilesFromOneField(): void
    {
        $field = ['name' => ['a.pdf', ''], 'tmp_name' => ['/t/1', ''], 'size' => [5, 0], 'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE]];
        self::assertSame([['name' => 'a.pdf', 'tmp_name' => '/t/1', 'size' => 5, 'error' => UPLOAD_ERR_OK]], ActivityRules::fileList($field));
        self::assertSame([], ActivityRules::fileList(['name' => 'a.pdf']));
        self::assertSame([], ActivityRules::fileList(null));
    }

    public function testNobodyReviewsTheirOwnActivity(): void
    {
        $row = ['links' => [['added_by_user_id' => 5, 'activity_author_id' => 8]]];
        self::assertTrue(RequirementService::isOwnProof(5, $row));
        self::assertTrue(RequirementService::isOwnProof(8, $row));
        self::assertFalse(RequirementService::isOwnProof(6, $row));
    }

    public function testReviewersReadButDoNotRecord(): void
    {
        self::assertTrue(PermissionMatrix::allows('Reviewer', 'activities', 'view_all'));
        self::assertFalse(PermissionMatrix::allows('Reviewer', 'activities', 'create'));
        self::assertTrue(PermissionMatrix::allows('Faculty', 'activities', 'create'));
        self::assertFalse(PermissionMatrix::allows('Faculty', 'activities', 'view_all'));
    }

    public function testEveryTextExistsInBothLanguages(): void
    {
        $keys = ['todo_activity_decide', 'todo_activity_returned'];
        foreach (array_keys(ActivityRules::TYPES) as $type) $keys[] = "activity_type_$type";
        foreach (ActivityRules::STATES as $state) $keys[] = "activity_$state";
        foreach (glob(dirname(__DIR__) . '/templates/activities/*.php') as $file) {
            preg_match_all('/(?:\$t|get)\(\'(\w+)\'[,)]/', (string)file_get_contents($file), $found);
            $keys = array_merge($keys, $found[1]);
        }
        foreach (Translator::LANGUAGES as $language) {
            $translator = new Translator($language);
            foreach (array_unique($keys) as $key) self::assertNotSame($key, $translator->get($key), "$language $key");
        }
    }
}
