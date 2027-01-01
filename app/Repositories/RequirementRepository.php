<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Security\RecordScope;

final class RequirementRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function programs(string $role, int $userId): array
    {
        $where = RecordScope::isGlobal($role) ? '1=1' : "id IN (SELECT program_specification_id FROM user_program_access WHERE user_id = $userId)";
        return $this->pdo->query("SELECT id, program_name, program_code, specification_version FROM program_specifications WHERE $where ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cycles(int $program): array
    {
        return $this->rows('SELECT * FROM criterion_cycles WHERE program_specification_id = :program ORDER BY starts_on DESC, id DESC', [':program' => $program]);
    }

    /** @return array<string,int> function => user */
    public function responsibilities(int $program): array
    {
        return array_map('intval', array_column($this->rows('SELECT function_key, user_id FROM criterion_responsibilities WHERE program_specification_id = :program', [':program' => $program]), 'user_id', 'function_key'));
    }

    public function users(): array
    {
        return $this->pdo->query("SELECT id, full_name, role FROM users WHERE status = 'Active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function criteria(): array
    {
        return $this->pdo->query('SELECT b.id, b.substandard_code, b.substandard_text, s.id standard_id, s.standard_code, s.standard_title FROM substandards b JOIN standards s ON s.id = b.standard_id ORDER BY s.standard_code, b.substandard_code')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $id): ?array
    {
        return $this->rows('SELECT * FROM criterion_requirements WHERE id = :id', [':id' => $id])[0] ?? null;
    }

    /** Every active requirement of a program with its owner, due date, proof and state. */
    public function board(int $program, ?array $cycle, ?int $onlyId = null): array
    {
        $label = $cycle['label'] ?? '';
        $values = [':program' => $program, ':label' => $label];
        if ($onlyId !== null) $values[':id'] = $onlyId;
        $rows = $this->rows("SELECT q.*, b.substandard_code, b.substandard_text, s.id standard_id, s.standard_code, s.standard_title,
                r.id record_id, r.owner_user_id, r.due_date, r.not_applicable_reason, r.review_status, r.review_note, r.reviewed_by_name, r.reviewed_at
            FROM criterion_requirements q JOIN substandards b ON b.id = q.substandard_id JOIN standards s ON s.id = b.standard_id
            LEFT JOIN criterion_requirement_records r ON r.requirement_id = q.id AND r.program_specification_id = :program AND r.period = IF(q.frequency = 'standing', '', :label)
            WHERE " . ($onlyId !== null ? 'q.id = :id' : 'q.is_active = 1') . ' ORDER BY s.standard_code, b.substandard_code, q.id', $values);

        $links = [];
        $records = array_values(array_filter(array_map('intval', array_column($rows, 'record_id'))));
        if ($records) {
            foreach ($this->pdo->query('SELECT l.*, a.id activity_id, a.author_user_id activity_author_id, e.title evidence_title, (SELECT COUNT(*) FROM evidence_files f WHERE f.evidence_id = e.id) file_count, (SELECT MAX(f.uploaded_at) FROM evidence_files f WHERE f.evidence_id = e.id) last_upload, d.doc_code, d.status doc_status,
                    COALESCE(p.title, o.title) doc_title, p.id published_id, p.next_review_date, o.id open_id
                FROM criterion_requirement_links l LEFT JOIN evidence_items e ON e.id = l.evidence_item_id LEFT JOIN activities a ON a.evidence_item_id = e.id
                LEFT JOIN governed_documents d ON d.id = l.governed_document_id
                LEFT JOIN governed_document_versions p ON p.document_id = d.id AND p.status = \'Published\'
                LEFT JOIN governed_document_versions o ON o.document_id = d.id AND o.status NOT IN (\'Published\', \'Superseded\')
                WHERE l.record_id IN (' . implode(',', $records) . ') ORDER BY l.id')->fetchAll(PDO::FETCH_ASSOC) as $link) $links[(int)$link['record_id']][] = $link;
        }

        $names = array_column($this->pdo->query('SELECT id, full_name FROM users')->fetchAll(PDO::FETCH_ASSOC), 'full_name', 'id');
        $responsible = $this->responsibilities($program);
        $checks = new RequirementChecks($this->pdo, $program, $cycle);
        $today = date('Y-m-d');
        foreach ($rows as &$row) {
            $row['links'] = $links[(int)$row['record_id']] ?? [];
            $documents = array_values(array_filter($row['links'], static fn(array $l): bool => $l['governed_document_id'] !== null));
            $evidence = array_filter($row['links'], static fn(array $l): bool => $l['evidence_item_id'] !== null);
            // A file added from the evidence page after the review has not been seen by the reviewer.
            foreach ($evidence as $item) if ($row['reviewed_at'] !== null && $item['last_upload'] > $row['reviewed_at']) $row = array_merge($row, ['review_status' => null, 'review_note' => null, 'reviewed_by_name' => null, 'reviewed_at' => null]);
            $row['check'] = $row['kind'] === 'check' ? $checks->run($row['kind_detail']) : null;
            $row['state'] = RequirementRules::state($row, $row, array_map(static fn(array $d): array => ['published' => $d['published_id'] !== null && $d['doc_status'] === 'Active', 'review_due' => $d['next_review_date'], 'open' => $d['open_id'] !== null], $documents), count($evidence), (int)array_sum(array_column($evidence, 'file_count')), $row['check'], $today);
            // Without a named owner the person holding the function is responsible.
            $row['owner_id'] = $row['owner_user_id'] !== null ? (int)$row['owner_user_id'] : ($responsible[$row['function_key']] ?? null);
            $row['owner_name'] = $row['owner_id'] !== null ? ($names[$row['owner_id']] ?? null) : null;
            $row['due'] = RequirementRules::dueDate($row['due_date'], $cycle, $row['due_phase']);
            $row['late'] = RequirementRules::isLate($row['state'], $row['due'], $today);
            $row['essential'] = str_ends_with(rtrim((string)$row['substandard_text']), '*');
        }
        return $rows;
    }

    /** Database time, so it compares with the upload times kept there. */
    public function now(): string
    {
        return (string)$this->pdo->query('SELECT NOW()')->fetchColumn();
    }

    public function files(int $evidenceId): array
    {
        return $this->rows('SELECT id, file_name, uploaded_at FROM evidence_files WHERE evidence_id = :id ORDER BY id DESC', [':id' => $evidenceId]);
    }

    public function evidenceChoices(): array
    {
        return $this->pdo->query('SELECT id, title, substandard_code, academic_year FROM evidence_items ORDER BY id DESC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function evidence(int $id): ?array
    {
        return $this->rows('SELECT * FROM evidence_items WHERE id = :id', [':id' => $id])[0] ?? null;
    }

    /** Finds or creates the row that holds owner, date and review for one period, and locks it. */
    public function lockRecord(int $requirement, int $program, string $period): int
    {
        $key = [':requirement' => $requirement, ':program' => $program, ':period' => $period];
        $this->run('INSERT INTO criterion_requirement_records (requirement_id, program_specification_id, period) VALUES (:requirement, :program, :period) ON DUPLICATE KEY UPDATE id = id', $key);
        return (int)$this->rows('SELECT id FROM criterion_requirement_records WHERE requirement_id = :requirement AND program_specification_id = :program AND period = :period FOR UPDATE', $key)[0]['id'];
    }

    public function updateRecord(int $id, array $values): void
    {
        $set = implode(', ', array_map(static fn(string $column): string => "$column = :$column", array_keys($values)));
        $this->run("UPDATE criterion_requirement_records SET $set WHERE id = :row_id", $values + ['row_id' => $id]);
    }

    /** Column names come from the service, never from the request. */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $this->run("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $values);
        return (int)$this->pdo->lastInsertId();
    }

    public function saveDefinition(int $id, array $values): void
    {
        $set = implode(', ', array_map(static fn(string $column): string => "$column = :$column", array_keys($values)));
        $this->run("UPDATE criterion_requirements SET $set WHERE id = :row_id", $values + ['row_id' => $id]);
    }

    public function linkExists(int $record, string $column, int $target): bool
    {
        $column = $column === 'evidence_item_id' ? 'evidence_item_id' : 'governed_document_id';
        return $this->rows("SELECT id FROM criterion_requirement_links WHERE record_id = :record AND $column = :target", [':record' => $record, ':target' => $target]) !== [];
    }

    public function unlink(int $record, int $link): bool
    {
        return $this->run('DELETE FROM criterion_requirement_links WHERE id = :id AND record_id = :record', [':id' => $link, ':record' => $record]) > 0;
    }

    public function saveCycle(int $program, string $label, string $start, string $end): void
    {
        $this->run('INSERT INTO criterion_cycles (program_specification_id, label, starts_on, ends_on) VALUES (:program, :label, :starts, :ends) ON DUPLICATE KEY UPDATE starts_on = VALUES(starts_on), ends_on = VALUES(ends_on)', [':program' => $program, ':label' => $label, ':starts' => $start, ':ends' => $end]);
    }

    public function changeCycle(int $id, string $label, string $start, string $end): void
    {
        $this->run('UPDATE criterion_cycles SET label = :label, starts_on = :starts, ends_on = :ends WHERE id = :id', [':label' => $label, ':starts' => $start, ':ends' => $end, ':id' => $id]);
    }

    public function deleteCycle(int $id): void
    {
        $this->run('DELETE FROM criterion_cycles WHERE id = :id', [':id' => $id]);
    }

    /** True when requirements, improvement actions or the annual report were recorded in the year. */
    public function cycleInUse(int $program, int $id, string $label): bool
    {
        return $this->rows('SELECT 1 FROM criterion_requirement_records WHERE program_specification_id = :program AND period = :label
            UNION ALL SELECT 1 FROM improvement_actions WHERE cycle_id = :cycle
            UNION ALL SELECT 1 FROM annual_reports WHERE cycle_id = :year LIMIT 1', [':program' => $program, ':label' => $label, ':cycle' => $id, ':year' => $id]) !== [];
    }

    public function saveResponsibility(int $program, string $function, ?int $user): void
    {
        $this->run('DELETE FROM criterion_responsibilities WHERE program_specification_id = :program AND function_key = :function', [':program' => $program, ':function' => $function]);
        if ($user !== null) $this->insert('criterion_responsibilities', ['program_specification_id' => $program, 'function_key' => $function, 'user_id' => $user]);
    }

    /** Suggested requirements that are not loaded yet and whose criterion exists here. */
    public function missingSuggestions(): array
    {
        $loaded = array_flip($this->pdo->query('SELECT catalogue_key FROM criterion_requirements WHERE catalogue_key IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));
        $criteria = [];
        foreach ($this->criteria() as $criterion) $criteria[$criterion['substandard_code']] ??= (int)$criterion['id'];
        $missing = [];
        foreach (RequirementCatalogue::requirements() as $item) {
            if (isset($loaded[$item['catalogue_key']]) || !isset($criteria[$item['criterion']])) continue;
            $missing[] = ['substandard_id' => $criteria[$item['criterion']]] + array_diff_key($item, ['criterion' => 1]);
        }
        return $missing;
    }

    public function institution(): array
    {
        return $this->pdo->query('SELECT institution_name, college_name, department_name FROM system_settings ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function rows(string $sql, array $values): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function run(string $sql, array $values): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->rowCount();
    }
}
