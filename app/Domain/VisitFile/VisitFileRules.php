<?php

declare(strict_types=1);

namespace QualitySystem\Domain\VisitFile;

/** Decides what may be handed to a visiting committee and under which name. No database access. */
final class VisitFileRules
{
    private const NAME_LENGTH = 80;

    /** Why a linked file stays out of the visit file, or null when it was checked and goes in. */
    public static function fileProblem(?string $review, int $files): ?string
    {
        if ($files === 0) return 'nofile';
        return match ($review) { 'Accepted' => null, 'Returned' => 'returned', default => 'unreviewed' };
    }

    /** The same question for a policy or manual: only the version in force goes in. */
    public static function documentProblem(bool $published, bool $active, ?string $reviewDue, string $today): ?string
    {
        if (!$published || !$active) return 'unpublished';
        return $reviewDue !== null && $reviewDue < $today ? 'expired' : null;
    }

    /** A name that Windows, a USB stick and a zip tool all accept. */
    public static function safeName(string $name): string
    {
        $name = (string)preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', '_', mb_scrub($name, 'UTF-8'));
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $extension = preg_match('/^[A-Za-z0-9]{1,5}$/D', $extension) ? '.' . strtolower($extension) : '';
        $base = trim(mb_substr($name, 0, mb_strlen($name) - mb_strlen($extension)), " ._\t");
        return rtrim(mb_substr($base === '' ? 'file' : $base, 0, self::NAME_LENGTH), ' .') . $extension;
    }

    /** What a visitor is told: internal states such as late or returned stay inside the program. */
    public static function outsideState(string $state): string
    {
        return in_array($state, ['complete', 'not_applicable'], true) ? $state : 'pending';
    }

    public static function size(int $bytes): string
    {
        if ($bytes < 1024 * 1024) return max(1, (int)ceil($bytes / 1024)) . ' KB';
        return round($bytes / 1024 / 1024, 1) . ' MB';
    }
}
