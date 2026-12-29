<?php

declare(strict_types=1);

namespace QualitySystem\Domain\GovernedDocument;

/** Status rules for a document version. No database access. */
final class DocumentWorkflow
{
    public const TYPES = ['policy', 'manual', 'regulation', 'procedure', 'form'];
    public const CODE_PREFIXES = ['policy' => 'POL', 'manual' => 'MAN', 'regulation' => 'REG', 'procedure' => 'PRO', 'form' => 'FRM'];
    /** Versions still being worked on. A document has at most one. */
    public const OPEN = ['Draft', 'In Review', 'Ready for Committee', 'Approved'];

    /** action => [permission, allowed current statuses, next status] */
    private const TRANSITIONS = [
        'submit' => ['update', ['Draft'], 'In Review'],
        'endorse' => ['review', ['In Review'], 'Ready for Committee'],
        'return' => ['review', ['In Review', 'Ready for Committee'], 'Draft'],
        'approve' => ['approve', ['Ready for Committee'], 'Approved'],
        'committee_return' => ['approve', ['Ready for Committee'], 'Draft'],
        'publish' => ['approve', ['Approved'], 'Published'],
    ];

    public static function permission(string $action): ?string
    {
        return self::TRANSITIONS[$action][0] ?? null;
    }

    public static function next(string $action, string $current): ?string
    {
        $rule = self::TRANSITIONS[$action] ?? null;
        return $rule !== null && in_array($current, $rule[1], true) ? $rule[2] : null;
    }

    /** More than the committee's quorum percentage must attend, and never more than all members. */
    public static function requiredAttendance(int $members, int $quorumPercent): int
    {
        if ($members < 1) return 1;
        return min($members, intdiv($members * max(0, min(100, $quorumPercent)), 100) + 1);
    }

    /** @return array{int,int} */
    public static function nextVersion(int $major, int $minor, string $changeType): array
    {
        return $changeType === 'Minor' ? [$major, $minor + 1] : [$major + 1, 0];
    }

    /** Adds months and stays inside the target month (31 January + 1 month = 28/29 February). */
    public static function reviewDate(string $effectiveDate, int $months): string
    {
        $date = new \DateTimeImmutable($effectiveDate);
        $target = $date->modify('first day of this month')->modify('+' . $months . ' months');
        $day = min((int)$date->format('j'), (int)$target->format('t'));
        return $target->format('Y-m-') . str_pad((string)$day, 2, '0', STR_PAD_LEFT);
    }

    public static function contentHash(string $title, array $sections, ?string $fileHash): string
    {
        $content = [$title];
        foreach ($sections as $section) $content[] = [(string)$section['heading'], (string)($section['body'] ?? '')];
        $content[] = $fileHash;
        return hash('sha256', json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
