<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Requirement;

/** Decides the state of a requirement from what is linked to it. No database access. */
final class RequirementRules
{
    public const FUNCTIONS = ['leader', 'quality', 'curriculum', 'assessment', 'courses', 'advising', 'training', 'development', 'activities', 'resources', 'alumni', 'affairs'];
    public const STATES = ['missing', 'expired', 'returned', 'progress', 'awaiting', 'complete', 'not_applicable'];
    public const CLOSED = ['complete', 'not_applicable'];

    /**
     * @param array{kind:string} $requirement
     * @param array{not_applicable_reason?:?string, review_status?:?string} $record
     * @param list<array{published:bool, review_due:?string, open:bool}> $documents
     * @param int $files number of files in the linked evidence
     * @param int $evidence number of linked evidence items
     * @param array{0:int,1:int}|null $check done and total of an automatic check
     */
    public static function state(array $requirement, array $record, array $documents, int $evidence, int $files, ?array $check, string $today): string
    {
        if (trim((string)($record['not_applicable_reason'] ?? '')) !== '') return 'not_applicable';
        $review = $record['review_status'] ?? null;
        if ($requirement['kind'] === 'check') {
            [$done, $total] = $check ?? [0, 1];
            if ($total > 0 && $done >= $total) return 'complete';
            if ($review === 'Accepted') return 'complete';
            if ($review === 'Returned') return 'returned';
            if ($files > 0) return 'awaiting';
            return $done > 0 ? 'progress' : 'missing';
        }
        $expired = $open = false;
        foreach ($documents as $document) {
            if ($document['published'] && ($document['review_due'] === null || $document['review_due'] >= $today)) return 'complete';
            $expired = $expired || $document['published'];
            $open = $open || $document['open'];
        }
        if ($files > 0) return match ($review) { 'Accepted' => 'complete', 'Returned' => 'returned', default => 'awaiting' };
        if ($expired) return 'expired';
        return $open || $evidence > 0 ? 'progress' : 'missing';
    }

    public static function dueDate(?string $override, ?array $cycle, string $phase): ?string
    {
        if ($override !== null) return $override;
        if ($cycle === null) return null;
        $start = new \DateTimeImmutable($cycle['starts_on']);
        $end = new \DateTimeImmutable($cycle['ends_on']);
        $days = (int)$start->diff($end)->days;
        $due = match ($phase) {
            'start' => $start->modify('+' . min(30, $days) . ' days'),
            'mid' => $start->modify('+' . intdiv($days, 2) . ' days'),
            default => $end,
        };
        return $due->format('Y-m-d');
    }

    public static function isLate(string $state, ?string $due, string $today): bool
    {
        return $due !== null && $due < $today && !in_array($state, self::CLOSED, true);
    }

    /** Share of applicable requirements that are complete, rounded down so 100 means everything. */
    public static function percent(array $states): int
    {
        $applicable = array_filter($states, static fn(string $state): bool => $state !== 'not_applicable');
        if (!$applicable) return 0;
        return intdiv(100 * count(array_keys($applicable, 'complete', true)), count($applicable));
    }
}
