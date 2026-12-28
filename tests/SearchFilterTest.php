<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Support\SearchFilter;

final class SearchFilterTest extends TestCase
{
    public function testEachColumnGetsItsOwnPlaceholder(): void
    {
        $params = [':status' => 'Pending'];
        $sql = SearchFilter::condition(['t.task_title', 't.notes'], 'خطة', $params);

        self::assertSame('(t.task_title LIKE :search_0 OR t.notes LIKE :search_1)', $sql);
        self::assertSame([':status' => 'Pending', ':search_0' => '%خطة%', ':search_1' => '%خطة%'], $params);
    }

    public function testNoQueryReusesTheSearchPlaceholder(): void
    {
        $root = dirname(__DIR__);
        $files = array_merge(glob($root . '/*.php') ?: [], glob($root . '/app/*/*.php') ?: [], glob($root . '/app/*/*/*.php') ?: []);
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            self::assertLessThanOrEqual(1, preg_match_all('/LIKE :search\b/', (string)file_get_contents($file)), basename($file) . ' reuses :search; use SearchFilter instead.');
        }
    }
}
