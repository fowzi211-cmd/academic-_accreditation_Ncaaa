<?php

declare(strict_types=1);

namespace QualitySystem\Security;

/**
 * SQL conditions limiting records to those a user may see. Mirrors the scopes used by the repositories
 * so that legacy pages apply the same rules. Only integers and a validated alias are interpolated.
 */
final class RecordScope
{
    private const GLOBAL_ROLES = ['Admin', 'Quality Coordinator'];

    public static function isGlobal(string $role): bool
    {
        return in_array($role, self::GLOBAL_ROLES, true);
    }

    public static function courseReports(string $role, int $userId, string $alias): string
    {
        self::assertAlias($alias);
        if (self::isGlobal($role)) return '(1=1)';
        return "($alias.created_by_user_id = $userId OR $alias.course_specification_id IN "
            . '(SELECT scope_cs.id FROM course_specifications scope_cs WHERE ' . self::courseSpecifications($role, $userId, 'scope_cs') . '))';
    }

    public static function courseSpecifications(string $role, int $userId, string $alias): string
    {
        self::assertAlias($alias);
        if (self::isGlobal($role)) return '(1=1)';
        return "($alias.program_specification_id IN (" . self::grantedPrograms($userId) . '))';
    }

    public static function tasks(string $role, int $userId, string $alias): string
    {
        self::assertAlias($alias);
        if (self::isGlobal($role)) return '(1=1)';
        return "($alias.assigned_user_id = $userId OR $alias.created_by_user_id = $userId"
            . " OR $alias.program_specification_id IN (" . self::grantedPrograms($userId) . '))';
    }

    /** Results without a program are left to the global roles, who assign them. */
    public static function kpiResults(string $role, int $userId, string $alias): string
    {
        self::assertAlias($alias);
        if (self::isGlobal($role)) return '(1=1)';
        return "($alias.program_specification_id IN (" . self::grantedPrograms($userId) . '))';
    }

    private static function grantedPrograms(int $userId): string
    {
        return "SELECT program_specification_id FROM user_program_access WHERE user_id = $userId";
    }

    private static function assertAlias(string $alias): void
    {
        if (preg_match('/^[a-z_]+$/D', $alias) !== 1) throw new \InvalidArgumentException('Invalid SQL alias.');
    }
}
