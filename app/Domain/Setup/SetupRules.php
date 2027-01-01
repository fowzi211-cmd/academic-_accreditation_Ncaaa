<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Setup;

use QualitySystem\Domain\AcademicYear\AcademicYearRules;
use QualitySystem\Support\TimeZone;

/** What the first-use form of a new installation must contain. No database access. */
final class SetupRules
{
    /** Field => longest value the database keeps. */
    public const REQUIRED = ['institution_name' => 255, 'college_name' => 255, 'department_name' => 255, 'program_name' => 255, 'full_name' => 150];
    public const LEVELS = ['Diploma', 'Bachelor', 'Higher Diploma', 'Master', 'Doctorate'];
    public const SHORTEST_PASSWORD = 12;

    /** @return list<array> problems, empty when the installation can start */
    public static function problems(array $input, string $password, string $repeated): array
    {
        $problems = [];
        foreach (self::REQUIRED as $field => $longest) {
            if ($input[$field] === '' || mb_strlen($input[$field]) > $longest) $problems[] = ['error_setup_' . $field];
        }
        if (mb_strlen($input['program_code']) > 100) $problems[] = ['error_setup_program_code'];
        if ($input['qualification_level'] !== '' && !in_array($input['qualification_level'], self::LEVELS, true)) $problems[] = ['error_choices'];
        if (!TimeZone::isValid($input['time_zone'])) $problems[] = ['error_setup_time_zone'];
        $problems = [...$problems, ...AcademicYearRules::problems($input['label'], $input['starts_on'], $input['ends_on'], [])];
        if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($input['email']) > 150) $problems[] = ['error_setup_email'];
        if (mb_strlen($password) < self::SHORTEST_PASSWORD) $problems[] = ['error_setup_password', ['count' => self::SHORTEST_PASSWORD]];
        elseif ($password !== $repeated) $problems[] = ['error_setup_repeat'];
        return $problems;
    }
}
