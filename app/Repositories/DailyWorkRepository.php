<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;
use QualitySystem\Security\RecordScope;

/** Reads the open work of one person, and open tasks a planner follows up. */
final class DailyWorkRepository
{
    private const OPEN_TASK = "t.status NOT IN ('Completed', 'Cancelled')";

    public function __construct(private readonly PDO $pdo) {}

    public function myTasks(int $userId): array
    {
        return $this->rows('SELECT t.id, t.task_title, t.due_date FROM tasks t WHERE t.assigned_user_id = :user AND ' . self::OPEN_TASK, [':user' => $userId]);
    }

    /** Open tasks within a planner's programs, with the assignee when there is one. */
    public function teamTasks(string $role, int $userId): array
    {
        return $this->rows('SELECT t.id, t.assigned_user_id, u.full_name, t.due_date FROM tasks t LEFT JOIN users u ON u.id = t.assigned_user_id WHERE ' . self::OPEN_TASK . ' AND ' . RecordScope::tasks($role, $userId, 't'), []);
    }

    /** Committee work belongs to a staff record; it reaches the account with the same email. */
    public function committeeWork(int $userId): array
    {
        return $this->rows("SELECT 'recommendation' kind, r.recommendation_text title, r.target_date due, c.committee_name
                FROM committee_recommendations r JOIN program_staff s ON s.id = r.responsible_staff_id JOIN users u ON u.email = s.email LEFT JOIN committees c ON c.id = r.committee_id
                WHERE u.id = :user1 AND r.linked_task_id IS NULL AND r.status NOT IN ('Completed', 'Closed', 'Cancelled')
            UNION ALL SELECT 'committee_task', t.task_title, t.due_date, c.committee_name
                FROM committee_tasks t JOIN program_staff s ON s.id = t.assigned_to_staff_id JOIN users u ON u.email = s.email LEFT JOIN committees c ON c.id = t.committee_id
                WHERE u.id = :user2 AND t.linked_task_id IS NULL AND t.status NOT IN ('Completed', 'Closed', 'Cancelled')", [':user1' => $userId, ':user2' => $userId]);
    }

    /** Who prepared or submitted each version still in progress: they may not review it. */
    public function versionAuthors(): array
    {
        $authors = [];
        foreach ($this->rows("SELECT id, prepared_by_user_id, submitted_by_user_id FROM governed_document_versions WHERE status = 'In Review'", []) as $row) $authors[(int)$row['id']] = [(int)$row['prepared_by_user_id'], (int)$row['submitted_by_user_id']];
        return $authors;
    }

    public function manuals(string $role, int $userId): array
    {
        $scope = RecordScope::isGlobal($role) ? '1=1' : "program_specification_id IN (SELECT program_specification_id FROM user_program_access WHERE user_id = $userId)";
        return $this->rows("SELECT id, title, status, reconciliation_status, reconciliation_submitted_by, next_review_date FROM program_manuals WHERE status <> 'Archived' AND $scope", []);
    }

    private function rows(string $sql, array $values): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
