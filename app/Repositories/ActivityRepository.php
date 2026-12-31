<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;

final class ActivityRepository
{
    private const USED = 'EXISTS(SELECT 1 FROM criterion_requirement_links k WHERE k.evidence_item_id = a.evidence_item_id)';
    private const SELECT = 'SELECT a.*, b.substandard_code, (SELECT COUNT(*) FROM activity_files f WHERE f.activity_id = a.id) file_count, '
        . 'CASE WHEN ' . self::USED . " THEN 'used' WHEN a.decision = 'Returned' THEN 'returned' WHEN a.decision = 'Noted' THEN 'noted' ELSE 'new' END state "
        . 'FROM activities a LEFT JOIN substandards b ON b.id = a.substandard_id';

    public function __construct(private readonly PDO $pdo) {}

    public function find(int $id): ?array
    {
        return $this->rows(self::SELECT . ' WHERE a.id = :id', [':id' => $id])[0] ?? null;
    }

    /** Locks the activity until the end of the transaction, then reads it fresh. */
    public function lock(int $id): ?array
    {
        $this->rows('SELECT id FROM activities WHERE id = :id FOR UPDATE', [':id' => $id]);
        return $this->find($id);
    }

    /**
     * @param array{0:string,1:string}|null $dates first and last day
     * @param array{user:int, criteria:list<int>}|null $only limits to own activities and those of some criteria
     */
    public function all(int $program, ?array $dates, ?array $only, array $filters = []): array
    {
        $where = ['a.program_specification_id = :program'];
        $values = [':program' => $program];
        if ($dates !== null) { $where[] = 'a.activity_date BETWEEN :first AND :last'; $values += [':first' => $dates[0], ':last' => $dates[1]]; }
        if ($only !== null) { $where[] = '(a.author_user_id = :only' . ($only['criteria'] ? ' OR a.substandard_id IN (' . implode(',', array_map('intval', $only['criteria'])) . ')' : '') . ')'; $values[':only'] = $only['user']; }
        if (!empty($filters['author'])) { $where[] = 'a.author_user_id = :author'; $values[':author'] = $filters['author']; }
        if (!empty($filters['type'])) { $where[] = 'a.type_key = :type'; $values[':type'] = $filters['type']; }
        if (!empty($filters['criterion'])) { $where[] = 'a.substandard_id = :criterion'; $values[':criterion'] = $filters['criterion']; }
        return $this->rows(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.activity_date DESC, a.id DESC', $values);
    }

    /** Activities nobody has decided on, in some programs. */
    public function undecided(array $programs): array
    {
        if (!$programs) return [];
        return $this->rows(self::SELECT . ' WHERE a.decision IS NULL AND a.program_specification_id IN (' . implode(',', array_map('intval', $programs)) . ') AND NOT ' . self::USED, []);
    }

    public function returnedTo(int $user): array
    {
        return $this->rows(self::SELECT . " WHERE a.author_user_id = :user AND a.decision = 'Returned'", [':user' => $user]);
    }

    public function files(int $activity): array
    {
        return $this->rows('SELECT * FROM activity_files WHERE activity_id = :id ORDER BY id', [':id' => $activity]);
    }

    /** Requirements the activity proves. */
    public function uses(int $evidence): array
    {
        return $this->rows('SELECT q.id, q.title_ar, q.title_en, r.period, r.program_specification_id, b.substandard_code FROM criterion_requirement_links k JOIN criterion_requirement_records r ON r.id = k.record_id JOIN criterion_requirements q ON q.id = r.requirement_id JOIN substandards b ON b.id = q.substandard_id WHERE k.evidence_item_id = :id ORDER BY k.id', [':id' => $evidence]);
    }

    /** The same entry sent twice in a short time, for example by pressing the button again on a slow phone. */
    public function justSaved(int $user, int $program, array $values): ?int
    {
        $id = $this->rows('SELECT id FROM activities WHERE author_user_id = :user AND program_specification_id = :program AND title = :title AND type_key = :type AND activity_date = :day AND created_at > NOW() - INTERVAL 2 MINUTE ORDER BY id DESC LIMIT 1', [':user' => $user, ':program' => $program, ':title' => $values['title'], ':type' => $values['type_key'], ':day' => $values['activity_date']])[0]['id'] ?? null;
        return $id !== null ? (int)$id : null;
    }

    public function lastDate(int $user): ?string
    {
        return $this->rows('SELECT MAX(activity_date) last FROM activities WHERE author_user_id = :user', [':user' => $user])[0]['last'];
    }

    public function lastProgram(int $user): ?int
    {
        $id = $this->rows('SELECT program_specification_id id FROM activities WHERE author_user_id = :user ORDER BY id DESC LIMIT 1', [':user' => $user])[0]['id'] ?? null;
        return $id !== null ? (int)$id : null;
    }

    /** Entries per person since a day. Teaching staff of the program appear even with none. */
    public function people(int $program, string $since): array
    {
        return $this->rows("SELECT u.id, u.full_name, COUNT(IF(a.activity_date >= :since, 1, NULL)) recent, MAX(a.activity_date) last_date
            FROM users u LEFT JOIN activities a ON a.author_user_id = u.id AND a.program_specification_id = :program1
            WHERE u.status = 'Active' AND (a.id IS NOT NULL OR (u.role IN ('Faculty', 'Program Leader') AND u.id IN (SELECT user_id FROM user_program_access WHERE program_specification_id = :program2)))
            GROUP BY u.id, u.full_name ORDER BY recent, last_date, u.full_name", [':since' => $since, ':program1' => $program, ':program2' => $program]);
    }

    /** Table and column names come from the service, never from the request. */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $this->run("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $values);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id, array $values): void
    {
        $set = implode(', ', array_map(static fn(string $column): string => "$column = :$column", array_keys($values)));
        $this->run("UPDATE activities SET $set WHERE id = :row_id", $values + ['row_id' => $id]);
    }

    public function delete(string $table, int $id): void
    {
        $this->run('DELETE FROM ' . ($table === 'activity_files' ? 'activity_files' : 'activities') . ' WHERE id = :id', [':id' => $id]);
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
