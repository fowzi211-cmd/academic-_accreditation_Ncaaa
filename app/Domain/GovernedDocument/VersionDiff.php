<?php

declare(strict_types=1);

namespace QualitySystem\Domain\GovernedDocument;

/** Compares two versions section by section and line by line. */
final class VersionDiff
{
    /** @return list<array{heading:string, status:string, lines:list<array{0:string,1:string}>}> */
    public static function sections(array $old, array $new): array
    {
        $oldByKey = self::keyed($old);
        $newByKey = self::keyed($new);
        $result = [];
        foreach ($newByKey as $key => $section) {
            $before = $oldByKey[$key] ?? null;
            $lines = self::lines((string)($before['body'] ?? ''), (string)($section['body'] ?? ''));
            $changed = (bool)array_filter($lines, static fn(array $line): bool => $line[0] !== '=');
            $result[] = ['heading' => (string)$section['heading'], 'status' => $before === null ? 'added' : ($changed ? 'changed' : 'same'), 'lines' => $lines];
        }
        foreach ($oldByKey as $key => $section) {
            if (!isset($newByKey[$key])) $result[] = ['heading' => (string)$section['heading'], 'status' => 'removed', 'lines' => self::lines((string)($section['body'] ?? ''), '')];
        }
        return $result;
    }

    /** @return list<array{0:string,1:string}> each entry is ['=' | '+' | '-', line] */
    public static function lines(string $old, string $new): array
    {
        $a = self::split($old);
        $b = self::split($new);
        $start = $result = [];
        while ($a && $b && $a[0] === $b[0]) { $start[] = ['=', array_shift($a)]; array_shift($b); }
        $end = [];
        while ($a && $b && end($a) === end($b)) { array_unshift($end, ['=', array_pop($a)]); array_pop($b); }
        $n = count($a);
        $m = count($b);
        if ($n * $m > 1000000) { // Too large for a line match: show as replaced.
            foreach ($a as $line) $result[] = ['-', $line];
            foreach ($b as $line) $result[] = ['+', $line];
            return array_merge($start, $result, $end);
        }
        $length = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) $length[$i][$j] = $a[$i] === $b[$j] ? $length[$i + 1][$j + 1] + 1 : max($length[$i + 1][$j], $length[$i][$j + 1]);
        }
        $i = $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) { $result[] = ['=', $a[$i++]]; $j++; }
            elseif ($i < $n && ($j >= $m || $length[$i + 1][$j] >= $length[$i][$j + 1])) $result[] = ['-', $a[$i++]];
            else $result[] = ['+', $b[$j++]];
        }
        return array_merge($start, $result, $end);
    }

    private static function split(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), static fn(string $line): bool => $line !== ''));
    }

    private static function keyed(array $sections): array
    {
        $keyed = [];
        foreach ($sections as $section) {
            $key = $base = mb_strtolower((string)preg_replace('/\s+/u', ' ', trim((string)$section['heading'])));
            for ($n = 2; isset($keyed[$key]); $n++) $key = $base . '#' . $n;
            $keyed[$key] = $section;
        }
        return $keyed;
    }
}
