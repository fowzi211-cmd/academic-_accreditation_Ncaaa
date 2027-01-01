<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\AcademicYear\AcademicYearRules;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Security\PermissionMatrix;
use RuntimeException;

/** Adds, corrects and removes the academic years of a program. Callers pass only programs within the user's reach. */
final class AcademicYearService
{
    public function __construct(private readonly PDO $pdo, private readonly RequirementRepository $repo, private readonly string $role) {}

    public static function mayManage(string $role): bool
    {
        return PermissionMatrix::allows($role, 'requirements', 'plan');
    }

    /**
     * @param list<int> $others further programs that get the same year when it fits them
     * @return int number of programs that received the year
     */
    public function add(int $program, array $input, array $others = []): int
    {
        $this->authorize();
        [$label, $start, $end] = $this->read($input);
        $problems = AcademicYearRules::problems($label, $start, $end, $this->repo->cycles($program));
        if ($problems) throw new DocumentValidationException($problems);
        $saved = 0;
        foreach (array_unique([$program, ...$others]) as $id) {
            if (AcademicYearRules::problems($label, $start, $end, $this->repo->cycles($id))) continue;
            $this->repo->saveCycle($id, $label, $start, $end);
            $this->audit('cycle_saved', $id, $label);
            $saved++;
        }
        return $saved;
    }

    public function change(int $program, int $id, array $input): void
    {
        $this->authorize();
        $year = $this->find($program, $id);
        [$label, $start, $end] = $this->read($input);
        $problems = AcademicYearRules::problems($label, $start, $end, array_filter($this->repo->cycles($program), static fn(array $item): bool => (int)$item['id'] !== $id));
        // Recorded proof is filed under the name of the year.
        if ($label !== $year['label'] && $this->inUse($program, $year)) $problems[] = ['error_year_rename'];
        if ($problems) throw new DocumentValidationException($problems);
        $this->repo->changeCycle($id, $label, $start, $end);
        $this->audit('cycle_changed', $program, $label);
    }

    public function delete(int $program, int $id): void
    {
        $this->authorize();
        $year = $this->find($program, $id);
        if ($this->inUse($program, $year)) throw new DocumentValidationException([['error_year_used']]);
        $this->repo->deleteCycle($id);
        $this->audit('cycle_deleted', $program, $year['label']);
    }

    public function inUse(int $program, array $year): bool
    {
        return $this->repo->cycleInUse($program, (int)$year['id'], $year['label']);
    }

    private function find(int $program, int $id): array
    {
        foreach ($this->repo->cycles($program) as $year) if ((int)$year['id'] === $id) return $year;
        throw new RuntimeException('Not found', 404);
    }

    /** @return array{0:string,1:string,2:string} */
    private function read(array $input): array
    {
        return array_map(static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '', ['label', 'starts_on', 'ends_on']);
    }

    private function authorize(): void
    {
        if (!self::mayManage($this->role)) throw new RuntimeException('Forbidden', 403);
    }

    private function audit(string $event, int $program, string $label): void
    {
        AuditLogger::record($this->pdo, 'requirement_' . $event, 'allowed', 'Accreditation Requirements', ['program' => $program, 'cycle' => $label], 'criterion_requirement', null);
    }
}
