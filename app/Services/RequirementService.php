<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\GovernedDocument\DocumentWorkflow;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Support\UploadedDocument;
use RuntimeException;
use Throwable;

final class RequirementService
{
    public const FILE_TYPES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png'];

    public function __construct(private readonly PDO $pdo, private readonly RequirementRepository $repo, private readonly string $role, private readonly int $userId, private readonly string $userName) {}

    public static function mayContribute(string $role, int $userId, array $row): bool
    {
        return PermissionMatrix::allows($role, 'requirements', 'plan') || $row['owner_id'] === $userId;
    }

    /** Whoever linked the proof, or did the activity behind it, does not review it. */
    public static function isOwnProof(int $userId, array $row): bool
    {
        foreach ($row['links'] as $link) if ($userId === (int)$link['added_by_user_id'] || $userId === (int)$link['activity_author_id']) return true;
        return false;
    }

    /** Links evidence made elsewhere in the platform. The callback runs inside the transaction and returns the evidence. */
    public function linkMade(array $row, int $program, ?array $cycle, callable $evidence, string $event = 'activity_linked'): void
    {
        $this->requireContribution($row);
        $this->change($row, $program, $cycle, $event, function (int $record) use ($evidence): void {
            $id = $evidence();
            if ($this->repo->linkExists($record, 'evidence_item_id', $id)) throw new DocumentValidationException([['error_already_linked']]);
            $this->link($record, 'evidence_item_id', $id);
        });
    }

    /** Saves a file in the evidence repository and links it. */
    public function addFile(array $row, int $program, ?array $cycle, string $title, array $file): void
    {
        $this->requireContribution($row);
        $title = trim($title) !== '' ? trim($title) : ($row['title_ar'] ?: $row['title_en']);
        if (mb_strlen($title) > 255) throw new DocumentValidationException([['error_title']]);
        try {
            $stored = UploadedDocument::store($file, 'uploads', self::FILE_TYPES);
        } catch (RuntimeException) {
            throw new DocumentValidationException([['error_evidence_file']]);
        }
        if ($stored === null) throw new DocumentValidationException([['error_file_required']]);
        try {
            $this->change($row, $program, $cycle, 'file_added', function (int $record) use ($row, $cycle, $title, $stored): void {
                $evidence = $this->repo->insert('evidence_items', ['substandard_id' => (int)$row['substandard_id'], 'title' => $title, 'standard_name' => $row['standard_code'], 'substandard_code' => $row['substandard_code'], 'evidence_type' => 'Document', 'responsible_person' => mb_substr((string)$row['owner_name'], 0, 150), 'status' => 'Uploaded', 'academic_year' => $row['frequency'] === 'annual' ? ($cycle['label'] ?? '') : '']);
                $this->repo->insert('evidence_files', ['evidence_id' => $evidence, 'file_name' => $stored['name'], 'file_path' => $stored['key']]);
                $this->link($record, 'evidence_item_id', $evidence);
            });
        } catch (Throwable $error) {
            UploadedDocument::remove($stored['key']);
            throw $error;
        }
    }

    /** Links something already in the platform: "evidence:12" or "document:4". */
    public function addLink(array $row, int $program, ?array $cycle, string $target): void
    {
        $this->requireContribution($row);
        if (!preg_match('/^(evidence|document):([1-9]\d{0,9})$/D', $target, $match)) throw new DocumentValidationException([['error_link_required']]);
        $id = (int)$match[2];
        if ($match[1] === 'document') {
            $column = 'governed_document_id';
            $document = (new GovernedDocumentRepository($this->pdo))->find($id, $this->role, $this->userId);
            $found = $document !== null && ($document['program_specification_id'] === null || (int)$document['program_specification_id'] === $program);
        } else {
            $column = 'evidence_item_id';
            $found = $this->repo->evidence($id) !== null;
        }
        if (!$found) throw new DocumentValidationException([['error_link_required']]);
        $this->change($row, $program, $cycle, 'linked', function (int $record) use ($column, $id): void {
            if ($this->repo->linkExists($record, $column, $id)) throw new DocumentValidationException([['error_already_linked']]);
            $this->link($record, $column, $id);
        });
    }

    public function removeLink(array $row, int $program, ?array $cycle, int $link): void
    {
        $this->requireContribution($row);
        $this->change($row, $program, $cycle, 'unlinked', function (int $record) use ($link): void {
            if (!$this->repo->unlink($record, $link)) throw new DocumentValidationException([['error_link_required']]);
            $this->clearReview($record);
        });
    }

    public function review(array $row, int $program, ?array $cycle, string $decision, string $note): void
    {
        $this->require('review');
        $accepted = $decision === 'Accepted';
        if (!$accepted && $decision !== 'Returned') throw new RuntimeException('Invalid decision.', 422);
        $files = array_sum(array_column($row['links'], 'file_count'));
        $note = mb_substr(trim($note), 0, 1000);
        $problems = [];
        if ($row['kind'] !== 'check' && $files < 1) $problems[] = ['error_nothing_to_review'];
        if (self::isOwnProof($this->userId, $row)) $problems[] = ['error_own_evidence'];
        // Accepting an incomplete automatic check is an exception and needs its reason on record.
        if ($note === '' && (!$accepted || $row['kind'] === 'check')) $problems[] = ['error_note_required'];
        if ($problems) throw new DocumentValidationException($problems);
        $seen = array_column($row['links'], 'id');
        $this->change($row, $program, $cycle, $accepted ? 'accepted' : 'returned', function (int $record) use ($decision, $note, $row, $program, $cycle, $seen): void {
            $now = $this->repo->board($program, $cycle, (int)$row['id'])[0];
            if (array_column($now['links'], 'id') !== $seen) throw new DocumentValidationException([['error_stale_action']]);
            $this->repo->updateRecord($record, ['review_status' => $decision, 'review_note' => $note !== '' ? $note : null, 'reviewed_by_user_id' => $this->userId, 'reviewed_by_name' => $this->userName, 'reviewed_at' => $this->repo->now()]);
        });
    }

    public function settings(array $row, int $program, ?array $cycle, array $input): void
    {
        $this->require('plan');
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $owner = $text('owner_user_id') !== '' ? (int)$text('owner_user_id') : null;
        $due = $text('due_date') !== '' ? $text('due_date') : null;
        $reason = $text('not_applicable_reason');
        $problems = [];
        if ($owner !== null && !$this->isUser($owner)) $problems[] = ['error_owner'];
        if ($due !== null && !self::isDate($due)) $problems[] = ['error_date'];
        if (!empty($input['not_applicable']) && $reason === '') $problems[] = ['error_reason_na'];
        if (mb_strlen($reason) > 500) $problems[] = ['error_reason_na'];
        if ($problems) throw new DocumentValidationException($problems);
        $this->change($row, $program, $cycle, 'planned', fn(int $record) => $this->repo->updateRecord($record, ['owner_user_id' => $owner, 'due_date' => $due, 'not_applicable_reason' => !empty($input['not_applicable']) ? $reason : null]));
    }

    public function saveCycle(int $program, array $input): void
    {
        $this->require('plan');
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $problems = [];
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} \/-]{0,19}$/u', $text('label'))) $problems[] = ['error_cycle_label'];
        if (!self::isDate($text('starts_on')) || !self::isDate($text('ends_on')) || $text('starts_on') >= $text('ends_on')) $problems[] = ['error_cycle_dates'];
        if ($problems) throw new DocumentValidationException($problems);
        $this->repo->saveCycle($program, $text('label'), $text('starts_on'), $text('ends_on'));
        $this->audit('cycle_saved', null, ['program' => $program, 'cycle' => $text('label')]);
    }

    public function saveResponsibilities(int $program, array $input): void
    {
        $this->require('plan');
        $chosen = is_array($input['responsible'] ?? null) ? $input['responsible'] : [];
        $users = [];
        foreach (RequirementRules::FUNCTIONS as $function) {
            $user = is_string($chosen[$function] ?? null) && $chosen[$function] !== '' ? (int)$chosen[$function] : null;
            if ($user !== null && !$this->isUser($user)) throw new DocumentValidationException([['error_owner']]);
            $users[$function] = $user;
        }
        $this->transaction(function () use ($program, $users): void {
            foreach ($users as $function => $user) $this->repo->saveResponsibility($program, $function, $user);
        });
        $this->audit('responsibilities_saved', null, ['program' => $program]);
    }

    public function loadSuggestions(): int
    {
        $this->require('catalogue');
        $items = $this->repo->missingSuggestions();
        $this->transaction(function () use ($items): void {
            foreach ($items as $item) $this->repo->insert('criterion_requirements', $item);
        });
        $this->audit('suggestions_loaded', null, ['count' => count($items)]);
        return count($items);
    }

    public function saveDefinition(?array $existing, array $input): int
    {
        $this->require('catalogue');
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        // An automatic check is tied to platform records, so its kind stays as it is.
        $kind = $existing !== null && $existing['kind'] === 'check' ? 'check' : $text('kind');
        $detail = $kind === 'check' ? $existing['kind_detail'] : ($kind === 'doc' && in_array($text('kind_detail'), DocumentWorkflow::TYPES, true) ? $text('kind_detail') : '');
        $problems = [];
        if (!in_array((int)$text('substandard_id'), array_map('intval', array_column($this->repo->criteria(), 'id')), true)) $problems[] = ['error_criterion'];
        if ($text('title_ar') === '' && $text('title_en') === '' || mb_strlen($text('title_ar')) > 255 || mb_strlen($text('title_en')) > 255) $problems[] = ['error_title'];
        if (!in_array($text('function_key'), RequirementRules::FUNCTIONS, true) || !in_array($kind, ['doc', 'file', 'check'], true) || !in_array($text('frequency'), ['standing', 'annual'], true) || !in_array($text('due_phase'), ['start', 'mid', 'end'], true)) $problems[] = ['error_choices'];
        if ($problems) throw new DocumentValidationException($problems);
        $values = ['substandard_id' => (int)$text('substandard_id'), 'function_key' => $text('function_key'), 'kind' => $kind, 'kind_detail' => $detail, 'frequency' => $text('frequency'), 'due_phase' => $text('due_phase'), 'title_ar' => $text('title_ar'), 'title_en' => $text('title_en'), 'is_active' => $existing === null || !empty($input['is_active']) ? 1 : 0];
        // Changing the frequency would detach the proof already recorded under the old period.
        if ($existing !== null && $existing['frequency'] !== $values['frequency']) throw new DocumentValidationException([['error_frequency_fixed']]);
        if ($existing === null) $id = $this->repo->insert('criterion_requirements', $values);
        else $this->repo->saveDefinition($id = (int)$existing['id'], $values);
        $this->audit('definition_saved', $id);
        return $id;
    }

    private function link(int $record, string $column, int $target): void
    {
        $this->repo->insert('criterion_requirement_links', ['record_id' => $record, $column => $target, 'added_by_user_id' => $this->userId, 'added_by_name' => $this->userName]);
        $this->clearReview($record);
    }

    /** New or removed proof has to be reviewed again. */
    private function clearReview(int $record): void
    {
        $this->repo->updateRecord($record, ['review_status' => null, 'review_note' => null, 'reviewed_by_user_id' => null, 'reviewed_by_name' => null, 'reviewed_at' => null]);
    }

    private function change(array $row, int $program, ?array $cycle, string $event, callable $work): void
    {
        if ($row['frequency'] === 'annual' && $cycle === null) throw new DocumentValidationException([['error_no_cycle']]);
        $period = $row['frequency'] === 'annual' ? $cycle['label'] : '';
        $this->transaction(function () use ($row, $program, $period, $work): void {
            $work($this->repo->lockRecord((int)$row['id'], $program, $period));
        });
        $this->audit($event, (int)$row['id'], ['program' => $program, 'period' => $period]);
    }

    private function requireContribution(array $row): void
    {
        if (!self::mayContribute($this->role, $this->userId, $row)) throw new RuntimeException('Forbidden', 403);
    }

    private function require(string $permission): void
    {
        if (!PermissionMatrix::allows($this->role, 'requirements', $permission)) throw new RuntimeException('Forbidden', 403);
    }

    private function isUser(int $id): bool
    {
        return in_array($id, array_map('intval', array_column($this->repo->users(), 'id')), true);
    }

    private function audit(string $event, ?int $id, array $metadata = []): void
    {
        AuditLogger::record($this->pdo, 'requirement_' . $event, 'allowed', 'Accreditation Requirements', $metadata, 'criterion_requirement', $id);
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

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
