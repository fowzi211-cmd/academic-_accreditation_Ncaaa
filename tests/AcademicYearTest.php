<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\AcademicYear\AcademicYearRules;

final class AcademicYearTest extends TestCase
{
    private const YEAR = ['id' => 1, 'label' => '2026-2027', 'starts_on' => '2026-08-23', 'ends_on' => '2027-06-30'];

    public function testAcceptsAYearThatFollowsAnother(): void
    {
        self::assertSame([], AcademicYearRules::problems('2027-2028', '2027-08-22', '2028-06-30', [self::YEAR]));
        self::assertSame([], AcademicYearRules::problems('1448', '2027-07-01', '2028-06-30', [self::YEAR]));
    }

    public function testRefusesWrongYears(): void
    {
        $codes = static fn(string $label, string $start, string $end): array => array_column(AcademicYearRules::problems($label, $start, $end, [self::YEAR]), 0);
        self::assertSame(['error_cycle_label'], $codes('<b>', '2027-08-22', '2028-06-30'));
        self::assertSame(['error_cycle_dates'], $codes('2027-2028', '2028-06-30', '2027-08-22'));
        self::assertSame(['error_cycle_dates'], $codes('2027-2028', '2027-02-30', '2028-06-30'));
        self::assertSame(['error_year_exists'], $codes('2026-2027', '2027-08-22', '2028-06-30'));
        self::assertSame(['error_year_long'], $codes('2027-2028', '2027-08-22', '2037-06-30'));
        self::assertSame(['error_year_overlap'], $codes('2027-2028', '2027-06-30', '2028-06-30'));
    }

    public function testKnowsWhichYearIsCurrent(): void
    {
        self::assertSame(['upcoming', 'current', 'current', 'past'], array_map(static fn(string $day): string => AcademicYearRules::state(self::YEAR, $day), ['2026-08-22', '2026-08-23', '2027-06-30', '2027-07-01']));
    }

    public function testSuggestsTheNextYear(): void
    {
        self::assertSame([], AcademicYearRules::next([]));
        self::assertSame(['label' => '2027-2028', 'starts_on' => '2027-08-23', 'ends_on' => '2028-06-30'], AcademicYearRules::next([self::YEAR]));
        self::assertSame('2029-02-28', AcademicYearRules::next([['label' => 'A', 'starts_on' => '2027-08-23', 'ends_on' => '2028-02-29']])['ends_on']);
    }

    public function testTellsPlannersWhenAYearIsNeeded(): void
    {
        self::assertSame('missing', AcademicYearRules::gap([], '2026-09-01'));
        self::assertNull(AcademicYearRules::gap([self::YEAR], '2026-09-01'));
        self::assertSame('ending', AcademicYearRules::gap([self::YEAR], '2027-06-10'));
        self::assertSame('ended', AcademicYearRules::gap([self::YEAR], '2027-07-01'));
    }
}
