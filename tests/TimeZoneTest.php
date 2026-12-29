<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use QualitySystem\Support\TimeZone;

final class TimeZoneTest extends TestCase
{
    private string $before;

    protected function setUp(): void
    {
        $this->before = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->before);
    }

    public function testOffsetsFollowTheZoneAndTheSeason(): void
    {
        self::assertSame('+03:00', TimeZone::offset('Asia/Riyadh', '2026-12-29'));
        self::assertSame('+02:00', TimeZone::offset('Africa/Cairo', '2026-12-29'));
        self::assertSame('+03:00', TimeZone::offset('Africa/Cairo', '2026-07-01'));
        self::assertFalse(TimeZone::isValid("Asia/Riyadh' OR 1=1"));
        self::assertFalse(TimeZone::isValid(''));
    }

    public function testOnlyOffsetsTheDatabaseAcceptsAreOffered(): void
    {
        foreach (['Pacific/Kiritimati', 'Pacific/Chatham'] as $zone) self::assertFalse(TimeZone::isValid($zone), $zone);
        foreach (['Asia/Riyadh', 'Asia/Dubai', 'Africa/Cairo', 'Asia/Kolkata', 'Europe/London', 'America/New_York', 'Pacific/Pago_Pago', 'Pacific/Auckland', 'UTC'] as $zone) self::assertTrue(TimeZone::isValid($zone), $zone);
        foreach (TimeZone::all() as $zone) {
            foreach (['2026-01-01', '2026-07-01'] as $day) {
                [$hours, $minutes] = array_map('intval', explode(':', TimeZone::offset($zone, $day)));
                self::assertTrue($hours * 60 + $minutes <= 780 && $hours >= -12, $zone);
            }
        }
    }

    public function testTheChosenZoneReachesPhpAndTheDatabase(): void
    {
        self::assertSame(['Asia/Dubai', "SET time_zone = '+04:00'"], $this->applied('Asia/Dubai'));
    }

    public function testAnUnknownValueOrMissingColumnUsesTheDefault(): void
    {
        self::assertSame(['Asia/Riyadh', "SET time_zone = '+03:00'"], $this->applied('Nowhere/City'));
        self::assertSame(['Asia/Riyadh', "SET time_zone = '+03:00'"], $this->applied(null));
    }

    private function applied(?string $stored): array
    {
        date_default_timezone_set('Europe/Berlin');
        $sent = '';
        $pdo = $this->createMock(PDO::class);
        if ($stored === null) {
            $pdo->method('query')->willThrowException(new PDOException('Unknown column'));
        } else {
            $row = $this->createMock(PDOStatement::class);
            $row->method('fetchColumn')->willReturn($stored);
            $pdo->method('query')->willReturn($row);
        }
        $pdo->method('exec')->willReturnCallback(static function (string $sql) use (&$sent): int {
            $sent = $sql;
            return 0;
        });
        TimeZone::apply($pdo);
        return [date_default_timezone_get(), $sent];
    }
}
