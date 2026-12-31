<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Repositories\ActivityRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Support\UploadedDocument;
use RuntimeException;
use Throwable;

/** Records daily activities and turns them into accreditation proof. */
final class ActivityService
{
    private readonly ActivityRepository $repo;
    private readonly RequirementRepository $requirements;
    private array $boards = [];
    private array $cycles = [];
    private ?array $programs = null;

    public function __construct(private readonly PDO $pdo, private readonly string $role, private readonly int $userId, private readonly string $userName)
    {
        $this->repo = new ActivityRepository($pdo);
        $this->requirements = new RequirementRepository($pdo);
    }

    /** What the entry form needs, or null when this person cannot record activities. */
    public function form(?int $program = null): ?array
    {
        if (!$this->can('create') || !$this->programs()) return null;
        $allowed = array_map('intval', array_column($this->programs(), 'id'));
        $program ??= $this->repo->lastProgram($this->userId);
        return ['programs' => $this->programs(), 'program' => in_array($program, $allowed, true) ? $program : $allowed[0], 'criteria' => $this->requirements->criteria(), 'last' => $this->repo->lastDate($this->userId)];
    }

    public function programs(): array
    {
        return $this->programs ??= $this->requirements->programs($this->role, $this->userId);
    }

    public function record(int $program, array $input, array $files): int
    {
        $this->require($this->can('create') && $this->inReach($program));
        $values = $this->read($input);
        $existing = $this->repo->justSaved($this->userId, $program, $values);
        if ($existing !== null) return $existing;
        $id = 0;
        $this->withFiles($files, 0, function (array $stored) use ($program, $values, &$id): void {
            $id = $this->repo->insert('activities', $values + ['program_specification_id' => $program, 'author_user_id' => $this->userId, 'author_name' => $this->userName]);
            $this->addFiles($id, $stored);
        });
        $this->audit('recorded', $id, ['program' => $program, 'files' => count($files)]);
        return $id;
    }

    /** Changes by the author. A returned activity goes back for a decision. */
    public function change(int $id, array $input, array $files): void
    {
        $values = $this->read($input);
        $this->withFiles($files, count($this->repo->files($id)), function (array $stored) use ($id, $values): void {
            $this->openForAuthor($id);
            $this->repo->update($id, $values + self::decision());
            $this->addFiles($id, $stored);
        });
        $this->audit('changed', $id);
    }

    public function removeFile(int $id, int $file): void
    {
        $removed = null;
        $this->transaction(function () use ($id, $file, &$removed): void {
            $this->openForAuthor($id);
            foreach ($this->repo->files($id) as $row) if ((int)$row['id'] === $file) $removed = $row;
            if ($removed === null) throw new RuntimeException('No such file.', 404);
            $this->repo->delete('activity_files', $file);
        });
        UploadedDocument::remove($removed['file_path']);
        $this->audit('file_removed', $id);
    }

    public function delete(int $id): void
    {
        $files = [];
        $this->transaction(function () use ($id, &$files): void {
            $this->openForAuthor($id);
            $files = $this->repo->files($id);
            $this->repo->delete('activities', $id);
        });
        foreach ($files as $file) UploadedDocument::remove($file['file_path']);
        $this->audit('deleted', $id);
    }

    /** Copies the files into the evidence repository and links them to a requirement, where they are reviewed as usual. */
    public function useAsProof(array $activity, int $requirement): void
    {
        $row = $this->choices($activity)[$requirement] ?? throw new DocumentValidationException([['error_choose_requirement']]);
        $cycle = $this->cycle($activity);
        if ($row['frequency'] === 'annual' && $cycle === null) throw new DocumentValidationException([['error_activity_year']]);
        $id = (int)$activity['id'];
        $copies = [];
        try {
            (new RequirementService($this->pdo, $this->requirements, $this->role, $this->userId, $this->userName))->linkActivity($row, (int)$activity['program_specification_id'], $cycle, function () use ($id, $row, $cycle, &$copies): int {
                $now = $this->repo->lock($id) ?? throw new RuntimeException('Activity is gone.', 404);
                // Already proof elsewhere: the same evidence serves the second requirement.
                if ($now['state'] === 'used') return (int)$now['evidence_item_id'];
                $files = $this->repo->files($id);
                if (!$files) throw new DocumentValidationException([['error_activity_file']]);
                $evidence = $this->requirements->insert('evidence_items', ['substandard_id' => (int)$row['substandard_id'], 'title' => $now['title'] . ' (' . $now['activity_date'] . ')', 'standard_name' => $row['standard_code'], 'substandard_code' => $row['substandard_code'], 'evidence_type' => 'Document', 'responsible_person' => mb_substr((string)$now['author_name'], 0, 150), 'status' => 'Uploaded', 'academic_year' => $cycle['label'] ?? '']);
                // Copies, so that deleting either record never breaks the other.
                foreach ($files as $file) {
                    $copies[] = $copy = UploadedDocument::copy($file['file_path'], 'uploads');
                    $this->requirements->insert('evidence_files', ['evidence_id' => $evidence, 'file_name' => $file['file_name'], 'file_path' => $copy]);
                }
                $this->repo->update($id, ['evidence_item_id' => $evidence, 'substandard_id' => (int)$row['substandard_id']] + self::decision());
                return $evidence;
            });
        } catch (Throwable $error) {
            foreach ($copies as $copy) UploadedDocument::remove($copy);
            throw $error;
        }
        $this->audit('used', $id, ['requirement' => $requirement]);
    }

    /** Keeps the activity in the log without using it as proof, or sends it back to its author. */
    public function decide(array $activity, string $decision, string $note): void
    {
        $this->require($this->mayHandle($activity));
        if (!in_array($decision, ['Noted', 'Returned'], true)) throw new RuntimeException('Invalid decision.', 422);
        $note = mb_substr(trim($note), 0, 1000);
        if ($decision === 'Returned' && $note === '') throw new DocumentValidationException([['error_note_required']]);
        if ($decision === 'Returned' && (int)$activity['author_user_id'] === 0) throw new DocumentValidationException([['error_no_author']]);
        $id = (int)$activity['id'];
        $this->transaction(function () use ($id, $decision, $note): void {
            if (($this->repo->lock($id)['state'] ?? null) !== 'new') throw new DocumentValidationException([['error_stale_action']]);
            $this->repo->update($id, self::decision($decision, $note !== '' ? $note : null, $this->userId, $this->userName, $this->requirements->now()));
        });
        $this->audit(strtolower($decision), $id);
    }

    public function maySee(array $activity): bool
    {
        if ($this->isAuthor($activity)) return true;
        return $this->inReach((int)$activity['program_specification_id']) && ($this->can('view_all') || $this->mayHandle($activity));
    }

    /** Planners, and whoever is responsible for a requirement of the activity's criterion. */
    public function mayHandle(array $activity): bool
    {
        if (!$this->inReach((int)$activity['program_specification_id'])) return false;
        return $this->can('plan') || in_array($this->userId, $this->owners($activity), true);
    }

    public function isAuthor(array $activity): bool
    {
        return $activity['author_user_id'] !== null && (int)$activity['author_user_id'] === $this->userId;
    }

    /** Requirements this person may prove with the activity, those of its criterion first. @return array<int,array> */
    public function choices(array $activity): array
    {
        if (!$this->mayHandle($activity)) return [];
        $used = $activity['state'] === 'used' ? array_map('intval', array_column($this->repo->uses((int)$activity['evidence_item_id']), 'id')) : [];
        $rows = array_filter($this->board($activity), fn(array $row): bool => $row['state'] !== 'not_applicable' && !in_array((int)$row['id'], $used, true) && RequirementService::mayContribute($this->role, $this->userId, $row));
        usort($rows, static fn(array $a, array $b): int => ((int)$b['substandard_id'] === (int)$activity['substandard_id']) <=> ((int)$a['substandard_id'] === (int)$activity['substandard_id']));
        return array_column($rows, null, 'id');
    }

    /** @return array{decide:list<array>, returned:list<array>} activities that wait for this person */
    public function waiting(): array
    {
        $decide = [];
        foreach ($this->repo->undecided(array_map('intval', array_column($this->programs(), 'id'))) as $activity) {
            $owners = $this->owners($activity);
            // Planners step in only where nobody is responsible, so that the same work is not shown to everyone.
            if ($owners ? in_array($this->userId, $owners, true) : $this->can('plan')) $decide[] = $activity;
        }
        return ['decide' => $decide, 'returned' => $this->repo->returnedTo($this->userId)];
    }

    /** Criteria of a program whose requirements this person owns in one year. @return list<int> */
    public function ownCriteria(int $program, ?array $cycle): array
    {
        $rows = array_filter($this->boardFor($program, $cycle), fn(array $row): bool => $row['owner_id'] === $this->userId);
        return array_values(array_unique(array_map('intval', array_column($rows, 'substandard_id'))));
    }

    public function cycle(array $activity): ?array
    {
        $program = (int)$activity['program_specification_id'];
        return ActivityRules::cycleOf($this->cycles[$program] ??= $this->requirements->cycles($program), $activity['activity_date']);
    }

    /** @return list<int> */
    private function owners(array $activity): array
    {
        if ($activity['substandard_id'] === null) return [];
        $owners = [];
        foreach ($this->board($activity) as $row) if ((int)$row['substandard_id'] === (int)$activity['substandard_id'] && $row['owner_name'] !== null) $owners[] = $row['owner_id'];
        return array_values(array_unique($owners));
    }

    private function board(array $activity): array
    {
        return $this->boardFor((int)$activity['program_specification_id'], $this->cycle($activity));
    }

    private function boardFor(int $program, ?array $cycle): array
    {
        return $this->boards[$program . ':' . ($cycle['id'] ?? '')] ??= $this->requirements->board($program, $cycle);
    }

    private function inReach(int $program): bool
    {
        return in_array($program, array_map('intval', array_column($this->programs(), 'id')), true);
    }

    private function read(array $input): array
    {
        $criteria = [];
        foreach ($this->requirements->criteria() as $criterion) $criteria[$criterion['substandard_code']] ??= (int)$criterion['id'];
        [$values, $problems] = ActivityRules::read($input, $criteria, date('Y-m-d'));
        if ($problems) throw new DocumentValidationException($problems);
        return $values;
    }

    /** Only the author changes an activity, and only while it is not proof of anything. */
    private function openForAuthor(int $id): void
    {
        $activity = $this->repo->lock($id) ?? throw new RuntimeException('Activity is gone.', 404);
        $this->require($this->can('create') && $this->isAuthor($activity));
        if ($activity['state'] === 'used') throw new DocumentValidationException([['error_activity_used']]);
    }

    /** Stores the uploads, runs the work in a transaction, and removes the uploads again if it fails. */
    private function withFiles(array $files, int $already, callable $work): void
    {
        if ($already + count($files) > ActivityRules::MAX_FILES) throw new DocumentValidationException([['error_too_many_files', ['max' => ActivityRules::MAX_FILES]]]);
        $stored = [];
        try {
            foreach ($files as $file) {
                try {
                    $stored[] = UploadedDocument::store($file, 'activities', RequirementService::FILE_TYPES);
                } catch (RuntimeException) {
                    throw new DocumentValidationException([['error_evidence_file']]);
                }
            }
            $this->transaction(static fn() => $work($stored));
        } catch (Throwable $error) {
            foreach ($stored as $file) UploadedDocument::remove($file['key']);
            throw $error;
        }
    }

    private function addFiles(int $id, array $stored): void
    {
        foreach ($stored as $file) $this->repo->insert('activity_files', ['activity_id' => $id, 'file_name' => $file['name'], 'file_path' => $file['key']]);
    }

    private static function decision(?string $decision = null, ?string $note = null, ?int $user = null, ?string $name = null, ?string $at = null): array
    {
        return ['decision' => $decision, 'decision_note' => $note, 'decided_by_user_id' => $user, 'decided_by_name' => $name, 'decided_at' => $at];
    }

    private function can(string $permission): bool
    {
        return PermissionMatrix::allows($this->role, 'activities', $permission);
    }

    private function require(bool $allowed): void
    {
        if (!$allowed) throw new RuntimeException('Forbidden', 403);
    }

    private function audit(string $event, int $id, array $metadata = []): void
    {
        AuditLogger::record($this->pdo, 'activity_' . $event, 'allowed', 'Activities', $metadata, 'activity', $id);
    }

    private function transaction(callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
