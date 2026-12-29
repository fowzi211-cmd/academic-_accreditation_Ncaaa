<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\DailyWork\DailyWork;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Support\Translator;

final class DailyWorkTest extends TestCase
{
    private const TODAY = '2026-12-29';

    public function testWorkIsPlacedByItsDate(): void
    {
        foreach (['2026-12-28' => 'late', self::TODAY => 'week', '2027-01-05' => 'week', '2027-01-06' => 'month', '2027-01-28' => 'month', '2027-01-29' => null] as $due => $section) {
            self::assertSame($section, DailyWork::section($due, self::TODAY), $due);
        }
        self::assertNull(DailyWork::section(null, self::TODAY));
        self::assertSame('waiting', DailyWork::section(null, self::TODAY, true));
        self::assertSame('waiting', DailyWork::section('2027-06-30', self::TODAY, true));
        self::assertSame('late', DailyWork::section('2026-12-01', self::TODAY, true));
    }

    public function testItemsAreSortedAndCounted(): void
    {
        $item = static fn(string $title, ?string $due, bool $waiting = false): array => compact('title', 'due', 'waiting');
        $work = DailyWork::arrange([$item('b', '2026-12-20'), $item('a', '2026-12-01'), $item('soon', '2027-01-20'), $item('decide', null, true), $item('far', '2027-06-01'), $item('undated', null)], self::TODAY);
        self::assertSame(['a', 'b'], array_column($work['sections']['late'], 'title'));
        self::assertSame(-28, $work['sections']['late'][0]['days']);
        self::assertSame(3, $work['urgent']);
        self::assertSame(2, $work['later']);
    }

    public function testTheYearInProgressIsUsed(): void
    {
        $next = ['starts_on' => '2027-08-22'];
        $current = ['starts_on' => '2026-08-23'];
        self::assertSame($current, DailyWork::currentCycle([$next, $current], self::TODAY));
        self::assertSame($next, DailyWork::currentCycle([$next], self::TODAY));
        self::assertNull(DailyWork::currentCycle([], self::TODAY));
    }

    public function testEveryKindHasText(): void
    {
        preg_match_all("/(?:self::item\(|=> |\? |: )'((?:requirement|task|document|manual)(?:_[a-z]+)?)'/", (string)file_get_contents(dirname(__DIR__) . '/app/Services/DailyWorkService.php'), $kinds);
        self::assertGreaterThan(8, count(array_unique($kinds[1])));
        foreach (['ar', 'en'] as $language) {
            $tr = new Translator($language);
            foreach ([...$kinds[1], 'recommendation', 'committee_task'] as $kind) self::assertNotSame("todo_$kind", $tr->get("todo_$kind"));
            foreach (DailyWork::SECTIONS as $section) self::assertNotSame("daily_$section", $tr->get("daily_$section"));
        }
        self::assertFalse(PermissionMatrix::allows('Faculty', 'daily_work', 'team'));
        self::assertFalse(PermissionMatrix::allows('Reviewer', 'daily_work', 'team'));
    }
}
