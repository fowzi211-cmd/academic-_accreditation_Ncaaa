<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\Setup\SetupRules;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Support\DatabaseConfig;
use RuntimeException;
use Throwable;

/** First use of a new installation. Closed for good as soon as the first account exists. */
final class SetupService
{
    private const FIELDS = ['institution_name', 'college_name', 'department_name', 'program_name', 'program_code', 'qualification_level', 'time_zone', 'label', 'starts_on', 'ends_on', 'full_name', 'email'];

    public function __construct(private readonly PDO $pdo) {}

    public static function isOpen(PDO $pdo): bool
    {
        return $pdo->query('SELECT id FROM users LIMIT 1')->fetchColumn() === false;
    }

    /** Whoever installed the server holds the code, so a passing visitor cannot take over a new installation. */
    public static function codeMatches(string $code): bool
    {
        $hash = DatabaseConfig::file('application')['setup_code_hash'] ?? '';
        return is_string($hash) && $hash !== '' && hash_equals($hash, hash('sha256', strtolower(preg_replace('/[\s-]+/', '', $code) ?? '')));
    }

    /** @return array<string, string> */
    public static function read(array $input): array
    {
        $values = [];
        foreach (self::FIELDS as $field) $values[$field] = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        return $values;
    }

    public function run(array $input): void
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';
        if (!self::codeMatches($text('code'))) throw new DocumentValidationException([['error_setup_code']]);
        $this->open(self::read($input), $text('password'), $text('password_repeat'));
    }

    /** Creates the first account, program and year. Who may do so is checked by the caller. */
    public function open(array $values, string $password, string $repeated): void
    {
        $problems = SetupRules::problems($values, $password, $repeated);
        if ($problems) throw new DocumentValidationException($problems);

        // Two people sending the form together must not both become the first administrator.
        if ((int)$this->pdo->query("SELECT GET_LOCK('quality_system_setup', 5)")->fetchColumn() !== 1) throw new RuntimeException('Setup is busy.');
        try {
            if (!self::isOpen($this->pdo)) throw new RuntimeException('Not found', 404);
            $this->pdo->beginTransaction();
            try {
                $this->save($values, $password);
                $this->pdo->commit();
            } catch (Throwable $error) {
                $this->pdo->rollBack();
                throw $error;
            }
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('quality_system_setup')")->fetchAll();
        }
        AuditLogger::record($this->pdo, 'installation_set_up', 'allowed', 'Setup');
    }

    private function save(array $values, string $password): void
    {
        $repo = new RequirementRepository($this->pdo);
        $names = array_intersect_key($values, array_flip(['institution_name', 'college_name', 'department_name', 'program_name']));
        $this->pdo->exec('DELETE FROM system_settings');
        $repo->insert('system_settings', $names + ['default_academic_year' => $values['label'], 'time_zone' => $values['time_zone']]);
        $repo->insert('users', ['full_name' => $values['full_name'], 'email' => $values['email'], 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => 'Admin', 'status' => 'Active']);
        $program = $repo->insert('program_specifications', $names + ['specification_title' => $values['program_name'], 'program_code' => $values['program_code'] ?: null, 'qualification_level' => $values['qualification_level'] ?: null, 'academic_year' => $values['label'], 'status' => 'Draft', 'approval_status' => 'Draft']);
        $repo->saveCycle($program, $values['label'], $values['starts_on'], $values['ends_on']);
        foreach ($repo->missingSuggestions() as $item) $repo->insert('criterion_requirements', $item);
    }
}
