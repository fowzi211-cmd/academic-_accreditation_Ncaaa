<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use QualitySystem\Repositories\ProgramManualRepository;
use QualitySystem\Services\ProgramManualAutomationService;

final class ProgramManualAutomationTest extends TestCase
{
    private PDO $pdo;
    private int $user;
    private int $program;
    private int $manual;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::connect();
        $suffix = bin2hex(random_bytes(5));
        $this->user = $this->insert("INSERT INTO users(full_name,email,password_hash,role,status) VALUES('Automation test',?,'x','Admin','Active')", ["automation-$suffix@invalid.test"]);
        $this->program = $this->insert('INSERT INTO program_specifications(specification_title,program_name) VALUES(?,?)', ["Spec $suffix", "Program $suffix"]);
        $this->manual = $this->insert("INSERT INTO program_manuals(program_specification_id,title,version_label,status,reconciliation_status) VALUES(?,?,'1','Approved','Pending Approval')", [$this->program, "Manual $suffix"]);
        $this->addCourse('Unmatched one');
        $this->addCourse('Unmatched two');
    }

    protected function tearDown(): void
    {
        if (!isset($this->manual)) {
            return;
        }
        $this->pdo->prepare("DELETE FROM tasks WHERE related_module='Program Manuals' AND related_record_id=?")->execute([$this->manual]);
        $this->pdo->prepare('DELETE FROM program_manuals WHERE id=?')->execute([$this->manual]);
        $this->pdo->prepare('DELETE FROM program_specifications WHERE id=?')->execute([$this->program]);
        $this->pdo->prepare('DELETE FROM users WHERE id=?')->execute([$this->user]);
    }

    public function testRepeatedRunsKeepOneTaskAndOneNotification(): void
    {
        $this->runAutomation();
        $first = $this->tasks();
        $this->assertCount(1, $first);
        $this->assertStringStartsWith('Review 2 unmatched', $first[0]['task_description']);

        $this->pdo->prepare("UPDATE tasks SET due_date='2030-01-15',status='In Progress' WHERE id=?")->execute([$first[0]['id']]);
        $this->addCourse('Unmatched three');
        $this->runAutomation();
        $this->runAutomation();

        $tasks = $this->tasks();
        $this->assertCount(1, $tasks);
        $this->assertSame($first[0]['id'], $tasks[0]['id']);
        $this->assertStringStartsWith('Review 3 unmatched', $tasks[0]['task_description']);
        $this->assertSame('2030-01-15', $tasks[0]['due_date']);
        $this->assertSame('In Progress', $tasks[0]['status']);
        $this->assertSame(['3 manual records require matching'], $this->messages('unmatched'));
    }

    public function testDescriptionWrittenByAPersonIsKept(): void
    {
        $this->runAutomation();
        $this->pdo->prepare("UPDATE tasks SET task_description='Ask the department for the list' WHERE id=?")->execute([$this->tasks()[0]['id']]);
        $this->runAutomation();
        $this->assertSame('Ask the department for the list', $this->tasks()[0]['task_description']);
    }

    public function testClosedTaskStaysClosedAndANewOneOpens(): void
    {
        $this->runAutomation();
        $this->pdo->prepare("UPDATE tasks SET status='Completed' WHERE id=?")->execute([$this->tasks()[0]['id']]);
        $this->runAutomation();
        $this->assertSame(['Completed', 'Pending'], array_column($this->tasks(), 'status'));
    }

    public function testNotificationsThatNoLongerApplyAreRemoved(): void
    {
        $this->runAutomation();
        $this->assertCount(1, $this->messages('approval'));
        $this->pdo->prepare("UPDATE program_manuals SET reconciliation_status='Approved' WHERE id=?")->execute([$this->manual]);
        $this->pdo->prepare('DELETE FROM program_manual_courses WHERE program_manual_id=?')->execute([$this->manual]);
        $this->pdo->prepare('DELETE FROM program_manual_mappings WHERE program_manual_id=?')->execute([$this->manual]);
        $this->runAutomation();
        $this->assertSame([], $this->messages('approval'));
        $this->assertSame([], $this->messages('unmatched'));
    }

    private function runAutomation(): void
    {
        (new ProgramManualAutomationService($this->pdo, new ProgramManualRepository($this->pdo)))->run($this->manual, 'Admin', $this->user);
    }

    private function addCourse(string $name): void
    {
        $this->insert('INSERT INTO program_manual_courses(program_manual_id,semester_no,course_code,course_name,credit_hours,sort_order) VALUES(?,1,NULL,?,3,1)', [$this->manual, $name]);
    }

    /** @return list<array<string, mixed>> */
    private function tasks(): array
    {
        $s = $this->pdo->prepare("SELECT id,task_description,due_date,status FROM tasks WHERE related_module='Program Manuals' AND related_record_id=? ORDER BY id");
        $s->execute([$this->manual]);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<string> */
    private function messages(string $type): array
    {
        $s = $this->pdo->prepare("SELECT message FROM program_manual_notifications WHERE program_manual_id=? AND notification_type=? AND status='Open'");
        $s->execute([$this->manual, $type]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @param list<mixed> $values */
    private function insert(string $sql, array $values): int
    {
        $this->pdo->prepare($sql)->execute($values);
        return (int)$this->pdo->lastInsertId();
    }
}
