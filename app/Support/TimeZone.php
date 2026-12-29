<?php

declare(strict_types=1);

namespace QualitySystem\Support;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

/** Keeps PHP and the database on the time zone chosen in Settings, so "today" is the same everywhere. */
final class TimeZone
{
    public const DEFAULT = 'Asia/Riyadh';

    public static function apply(PDO $pdo): void
    {
        try {
            $chosen = $pdo->query('SELECT time_zone FROM system_settings ORDER BY id LIMIT 1')->fetchColumn();
        } catch (PDOException) {
            // The column arrives with migration 019; until then the default applies.
            $chosen = false;
        }
        $zone = self::isValid((string)$chosen) ? (string)$chosen : self::DEFAULT;
        date_default_timezone_set($zone);
        // An offset works on every server, while zone names need extra tables in the database.
        $pdo->exec("SET time_zone = '" . self::offset($zone) . "'");
    }

    public static function isValid(string $zone): bool
    {
        return in_array($zone, DateTimeZone::listIdentifiers(), true) && self::fitsDatabase($zone);
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_filter(DateTimeZone::listIdentifiers(), self::fitsDatabase(...)));
    }

    /** MariaDB accepts offsets up to +13:00, so a few Pacific islands beyond it are left out, in both seasons. */
    private static function fitsDatabase(string $zone): bool
    {
        $year = date('Y');
        foreach (["$year-01-01", "$year-07-01"] as $day) {
            if ((new DateTimeImmutable($day, new DateTimeZone($zone)))->getOffset() > 13 * 3600) return false;
        }
        return true;
    }

    /** Current offset, such as +03:00. */
    public static function offset(string $zone, string $at = 'now'): string
    {
        return (new DateTimeImmutable($at, new DateTimeZone($zone)))->format('P');
    }
}
