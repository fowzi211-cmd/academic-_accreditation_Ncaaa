<?php

declare(strict_types=1);

namespace QualitySystem\Support;

/**
 * Builds a text search over several columns with one placeholder per column.
 * Native prepared statements reject a named placeholder that is used more than once.
 */
final class SearchFilter
{
    /**
     * @param non-empty-list<string> $columns Trusted column names, never user input.
     * @param array<string, mixed> $params Receives the value of each placeholder.
     */
    public static function condition(array $columns, string $term, array &$params): string
    {
        $conditions = [];
        foreach ($columns as $index => $column) {
            $conditions[] = "$column LIKE :search_$index";
            $params[":search_$index"] = '%' . $term . '%';
        }
        return '(' . implode(' OR ', $conditions) . ')';
    }
}
