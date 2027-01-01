<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;

/** Requirements the platform can check from its own records. Each check returns [done, total]. */
final class RequirementChecks
{
    public const KEYS = ['program_spec', 'plos', 'study_plan', 'course_specs', 'plo_map', 'clo_map', 'course_reports', 'kpi_results', 'program_manual', 'committee_meetings'];
    /** Where the user completes the work. */
    public const PAGES = ['program_spec' => '/program-specifications', 'plos' => '/program-specifications', 'study_plan' => '/study_plans.php', 'course_specs' => '/course_specifications.php', 'plo_map' => '/program_specification_plo_mapping.php', 'clo_map' => '/course_specifications.php', 'course_reports' => '/course-reports', 'kpi_results' => '/kpi_results.php', 'program_manual' => '/program-manuals', 'committee_meetings' => '/committees'];

    public function __construct(private readonly PDO $pdo, private readonly int $program, private readonly ?array $cycle) {}

    /** @return array{0:int,1:int} */
    public function run(string $key): array
    {
        $courses = "(SELECT DISTINCT UPPER(REPLACE(course_code, ' ', '')) code FROM program_specification_courses WHERE program_specification_id = {$this->program})";
        $planned = fn(): int => max(1, $this->number("SELECT COUNT(*) FROM $courses c"));
        $code = "UPPER(REPLACE(x.course_code, ' ', ''))";
        $year = $this->cycle['label'] ?? '';
        return match ($key) {
            'program_spec' => [$this->number("SELECT COUNT(*) FROM program_specifications WHERE id = {$this->program} AND (approval_status = 'Approved' OR status = 'Approved')"), 1],
            'plos' => [min(1, $this->number("SELECT COUNT(*) FROM program_specification_plos WHERE program_specification_id = {$this->program}")), 1],
            'study_plan' => [$this->number("SELECT COUNT(*) FROM program_specifications p JOIN study_plans s ON s.id = p.study_plan_id WHERE p.id = {$this->program} AND s.approval_status = 'Approved'"), 1],
            'course_specs' => [$this->number("SELECT COUNT(*) FROM $courses c WHERE EXISTS (SELECT 1 FROM course_specifications x WHERE x.program_specification_id = {$this->program} AND $code = c.code AND (x.approval_status = 'Approved' OR x.status = 'Approved'))"), $planned()],
            'plo_map' => [$this->number("SELECT COUNT(*) FROM $courses c WHERE EXISTS (SELECT 1 FROM program_specification_plo_course_mapping x WHERE x.program_specification_id = {$this->program} AND $code = c.code)"), $planned()],
            'clo_map' => $this->outcomeLinks(),
            'course_reports' => [$this->number("SELECT COUNT(*) FROM $courses c WHERE EXISTS (SELECT 1 FROM course_reports x WHERE $code = c.code AND x.academic_year = :year AND x.status = 'Approved')", [':year' => $year]), $planned()],
            'kpi_results' => [$this->number("SELECT COUNT(DISTINCT k.id) FROM kpis k JOIN kpi_results r ON r.kpi_id = k.id WHERE k.status = 'Active' AND r.program_specification_id = {$this->program} AND r.academic_year = :year AND r.actual_value IS NOT NULL AND r.status <> 'Draft'", [':year' => $year]), max(1, $this->number("SELECT COUNT(*) FROM kpis WHERE status = 'Active'"))],
            'program_manual' => [min(1, $this->number("SELECT COUNT(*) FROM program_manuals WHERE program_specification_id = {$this->program} AND status = 'Approved' AND (next_review_date IS NULL OR next_review_date >= CURDATE())")), 1],
            'committee_meetings' => [$this->cycle === null ? 0 : min(1, $this->number("SELECT COUNT(*) FROM committee_meetings m JOIN committees c ON c.id = m.committee_id WHERE m.status = 'Closed' AND (c.program_specification_id IS NULL OR c.program_specification_id = {$this->program}) AND m.meeting_date BETWEEN :from AND :to AND EXISTS (SELECT 1 FROM committee_meeting_attendance a WHERE a.meeting_id = m.id)", [':from' => $this->cycle['starts_on'], ':to' => $this->cycle['ends_on']])), 1],
            default => [0, 1],
        };
    }

    /** Course specifications whose outcomes all point to outcomes of this program. */
    private function outcomeLinks(): array
    {
        $plos = array_flip($this->pdo->query("SELECT UPPER(REPLACE(REPLACE(plo_code, ' ', ''), '.', '')) FROM program_specification_plos WHERE program_specification_id = {$this->program}")->fetchAll(PDO::FETCH_COLUMN));
        $courses = [];
        foreach ($this->pdo->query("SELECT x.id, c.aligned_plo_code FROM course_specifications x LEFT JOIN course_specification_clos c ON c.course_specification_id = x.id WHERE x.program_specification_id = {$this->program}") as $row) {
            $codes = preg_split('/[,،;\/\s]+/u', strtoupper(str_replace('.', '', (string)$row['aligned_plo_code'])), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $valid = $codes !== [] && array_diff($codes, array_map('strval', array_keys($plos))) === [];
            $courses[$row['id']] = ($courses[$row['id']] ?? true) && $valid;
        }
        return [count(array_filter($courses)), max(1, count($courses))];
    }

    private function number(string $sql, array $values = []): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return (int)$statement->fetchColumn();
    }
}
