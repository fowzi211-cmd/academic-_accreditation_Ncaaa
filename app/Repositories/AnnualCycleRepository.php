<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;

final class AnnualCycleRepository
{
    private const TABLES = ['improvement_actions', 'improvement_action_updates', 'annual_reports'];
    private const ACTION = "SELECT a.*, u.full_name owner_name, b.substandard_code, c.label cycle_label, c.starts_on, c.ends_on,
            (SELECT x.kind FROM improvement_action_updates x WHERE x.action_id = a.id AND x.kind <> 'progress' ORDER BY x.id DESC LIMIT 1) last_event,
            (SELECT x.user_id FROM improvement_action_updates x WHERE x.action_id = a.id AND x.kind = 'done' ORDER BY x.id DESC LIMIT 1) finished_by
        FROM improvement_actions a JOIN criterion_cycles c ON c.id = a.cycle_id LEFT JOIN users u ON u.id = a.owner_user_id LEFT JOIN substandards b ON b.id = a.substandard_id";

    public function __construct(private readonly PDO $pdo) {}

    public function action(int $id): ?array
    {
        return $this->rows(self::ACTION . ' WHERE a.id = :id', [':id' => $id])[0] ?? null;
    }

    /** Locks the action until the end of the transaction, then reads it fresh. */
    public function lockAction(int $id): ?array
    {
        $this->rows('SELECT id FROM improvement_actions WHERE id = :id FOR UPDATE', [':id' => $id]);
        return $this->action($id);
    }

    public function actions(int $cycle): array
    {
        return $this->rows(self::ACTION . " WHERE a.cycle_id = :cycle ORDER BY FIELD(a.state, 'Open', 'Done', 'Verified', 'Carried', 'Cancelled'), a.due_date, a.id", [':cycle' => $cycle]);
    }

    /** Actions somebody still has to work on or verify, in some programs. */
    public function unfinished(array $programs): array
    {
        if (!$programs) return [];
        return $this->rows(self::ACTION . " WHERE a.state IN ('Open', 'Done') AND a.program_specification_id IN (" . implode(',', array_map('intval', $programs)) . ')', []);
    }

    public function updates(int $action): array
    {
        return $this->rows('SELECT * FROM improvement_action_updates WHERE action_id = :id ORDER BY id DESC', [':id' => $action]);
    }

    public function carriedTo(int $action): ?array
    {
        return $this->rows('SELECT a.id, c.label FROM improvement_actions a JOIN criterion_cycles c ON c.id = a.cycle_id WHERE a.carried_from_id = :id', [':id' => $action])[0] ?? null;
    }

    /** @return list<string> results that already have an action, whatever its year */
    public function usedReferences(int $program): array
    {
        return array_column($this->rows("SELECT DISTINCT source_ref FROM improvement_actions WHERE program_specification_id = :program AND source_ref IS NOT NULL AND state <> 'Cancelled'", [':program' => $program]), 'source_ref');
    }

    public function kpiResults(int $program, string $year): array
    {
        return $this->rows('SELECT r.id, r.semester, r.target_value, r.actual_value, r.analysis, r.improvement_action, r.status, k.kpi_code, k.kpi_name, k.unit FROM kpi_results r JOIN kpis k ON k.id = r.kpi_id WHERE r.program_specification_id = :program AND r.academic_year = :year ORDER BY k.kpi_code, r.id', [':program' => $program, ':year' => $year]);
    }

    /** Course reports of the program's courses in one year. */
    public function courseReports(int $program, string $year): array
    {
        return $this->rows("SELECT x.id, x.course_code, x.course_title, x.semester, x.status, x.students_enrolled, x.students_passed, x.students_failed, x.course_improvement_actions FROM course_reports x
            WHERE x.academic_year = :year AND UPPER(REPLACE(x.course_code, ' ', '')) IN (SELECT UPPER(REPLACE(course_code, ' ', '')) FROM program_specification_courses WHERE program_specification_id = :program) ORDER BY x.course_code, x.semester, x.id", [':year' => $year, ':program' => $program]);
    }

    public function report(int $program, int $cycle, bool $lock = false): ?array
    {
        return $this->rows('SELECT * FROM annual_reports WHERE program_specification_id = :program AND cycle_id = :cycle' . ($lock ? ' FOR UPDATE' : ''), [':program' => $program, ':cycle' => $cycle])[0] ?? null;
    }

    /** Creates the report on first use and locks it. */
    public function lockReport(int $program, int $cycle): array
    {
        $this->run('INSERT INTO annual_reports (program_specification_id, cycle_id) VALUES (:program, :cycle) ON DUPLICATE KEY UPDATE id = id', [':program' => $program, ':cycle' => $cycle]);
        return $this->report($program, $cycle, true);
    }

    /** @return array<string,string> section => text */
    public function sections(int $report): array
    {
        return array_column($this->rows('SELECT section_key, body FROM annual_report_sections WHERE report_id = :id', [':id' => $report]), 'body', 'section_key');
    }

    public function saveSection(int $report, string $key, string $body): void
    {
        $this->run('INSERT INTO annual_report_sections (report_id, section_key, body) VALUES (:report, :section, :body) ON DUPLICATE KEY UPDATE body = VALUES(body)', [':report' => $report, ':section' => $key, ':body' => $body]);
    }

    public function evidenceFile(int $id): ?array
    {
        return $this->rows('SELECT file_name, file_path FROM evidence_files WHERE id = :id', [':id' => $id])[0] ?? null;
    }

    /** Table and column names come from the service, never from the request. */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $this->run('INSERT INTO ' . self::table($table) . ' (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $values);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(string $table, int $id, array $values): void
    {
        $set = implode(', ', array_map(static fn(string $column): string => "$column = :$column", array_keys($values)));
        $this->run('UPDATE ' . self::table($table) . " SET $set WHERE id = :row_id", $values + ['row_id' => $id]);
    }

    private static function table(string $name): string
    {
        return in_array($name, self::TABLES, true) ? $name : throw new \LogicException('Unknown table.');
    }

    private function rows(string $sql, array $values): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function run(string $sql, array $values): void
    {
        $this->pdo->prepare($sql)->execute($values);
    }
}
