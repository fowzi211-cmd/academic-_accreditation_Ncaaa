<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\AnnualCycle\AnnualCycleRules;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Repositories\AnnualCycleRepository;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Support\UploadedDocument;
use RuntimeException;
use Throwable;

/** Improvement plan and annual report of an academic year. */
final class AnnualCycleService
{
    private readonly AnnualCycleRepository $repo;
    private readonly RequirementRepository $requirements;
    private ?array $programs = null;

    public function __construct(private readonly PDO $pdo, private readonly string $role, private readonly int $userId, private readonly string $userName)
    {
        $this->repo = new AnnualCycleRepository($pdo);
        $this->requirements = new RequirementRepository($pdo);
    }

    public function programs(): array
    {
        return $this->programs ??= $this->requirements->programs($this->role, $this->userId);
    }

    /** Results of the year that may need an action and have none yet. */
    public function suggestions(int $program, array $cycle): array
    {
        $used = array_flip($this->repo->usedReferences($program));
        $found = [];
        foreach ($this->repo->kpiResults($program, $cycle['label']) as $result) {
            if ($result['status'] === 'Draft' || $result['actual_value'] === null || (float)$result['actual_value'] >= (float)$result['target_value']) continue;
            $found['kpi:' . $result['id']] = ['source_type' => 'kpi', 'title' => $result['kpi_code'] . ' ' . $result['kpi_name'], 'text' => trim((string)$result['improvement_action']), 'reason' => trim((string)$result['analysis']), 'target' => $result['target_value'], 'actual' => $result['actual_value'], 'unit' => (string)$result['unit'], 'criterion' => '1-2-2'];
        }
        foreach ($this->repo->courseReports($program, $cycle['label']) as $report) {
            if ($report['status'] !== 'Approved' || trim((string)$report['course_improvement_actions']) === '') continue;
            $found['course:' . $report['id']] = ['source_type' => 'course_report', 'title' => $report['course_code'] . ' ' . $report['course_title'], 'text' => trim($report['course_improvement_actions']), 'reason' => '', 'target' => null, 'actual' => null, 'unit' => '', 'criterion' => '2-3-1'];
        }
        return array_diff_key($found, $used);
    }

    /** @return array<string,mixed> first values of the form for a suggested action */
    public function prefill(int $program, array $cycle, string $reference): array
    {
        $item = $this->suggestions($program, $cycle)[$reference] ?? null;
        if ($item === null) return [];
        $criteria = array_column($this->requirements->criteria(), 'id', 'substandard_code');
        return ['source_type' => $item['source_type'], 'source_ref' => $reference, 'title' => mb_substr($item['text'] !== '' ? strtok($item['text'], "\r\n") : $item['title'], 0, 200), 'reason' => trim($item['title'] . "\n" . $item['reason'] . ($item['text'] !== '' ? "\n" . $item['text'] : '')), 'target' => $item['target'] !== null ? $item['title'] . ': ' . $item['target'] . ' ' . $item['unit'] : '', 'substandard_id' => (string)($criteria[$item['criterion']] ?? '')];
    }

    public function create(int $program, array $cycle, array $input): int
    {
        $this->require($this->can('plan') && $this->inReach($program));
        $values = $this->read($input, $cycle);
        $reference = is_string($input['source_ref'] ?? null) ? $input['source_ref'] : '';
        // The result may come from the year shown or from the one before it, but it has to exist.
        $known = $this->suggestions($program, $cycle);
        $previous = AnnualCycleRules::previous($this->requirements->cycles($program), $cycle);
        if ($previous !== null) $known += $this->suggestions($program, $previous);
        $id = 0;
        $this->transaction(function () use ($program, $cycle, $values, $known, $reference, &$id): void {
            $id = $this->repo->insert('improvement_actions', $values + ['program_specification_id' => $program, 'cycle_id' => (int)$cycle['id'], 'source_ref' => isset($known[$reference]) ? $reference : null, 'created_by_user_id' => $this->userId, 'created_by_name' => $this->userName]);
            $this->log($id, 'created', 0);
        });
        $this->audit('action_created', $id, ['program' => $program]);
        return $id;
    }

    public function change(int $id, array $input): void
    {
        $this->require($this->can('plan'));
        $this->transaction(function () use ($id, $input): void {
            $action = $this->lock($id, ['Open']);
            $this->repo->update('improvement_actions', $id, $this->read($input, $action, $action));
            $this->log($id, 'changed', (int)$action['percent']);
        });
        $this->audit('action_changed', $id);
    }

    /** Follow-up by the person responsible. Finishing needs a description of the result and at least one file. */
    public function progress(array $action, array $input, array $file, bool $finish): void
    {
        $this->require($this->mayWork($action));
        $id = (int)$action['id'];
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $note = $text('note');
        $percent = $finish ? 100 : (ctype_digit($text('percent')) ? (int)$text('percent') : -1);
        $problems = [];
        if ($note === '' || mb_strlen($note) > 2000) $problems[] = [$finish ? 'error_action_result' : 'error_action_note'];
        if ($percent < 0 || $percent > 100) $problems[] = ['error_action_percent'];
        if ($problems) throw new DocumentValidationException($problems);
        try {
            $stored = UploadedDocument::store($file, 'improvements', RequirementService::FILE_TYPES);
        } catch (RuntimeException) {
            throw new DocumentValidationException([['error_evidence_file']]);
        }
        try {
            $this->transaction(function () use ($id, $note, $percent, $stored, $finish): void {
                $this->lock($id, ['Open']);
                if ($finish && $stored === null && array_filter(array_column($this->repo->updates($id), 'file_path')) === []) throw new DocumentValidationException([['error_action_proof']]);
                $this->repo->update('improvement_actions', $id, ['percent' => $percent] + ($finish ? ['state' => 'Done'] : []));
                $this->log($id, $finish ? 'done' : 'progress', $percent, $note, $stored);
            });
        } catch (Throwable $error) {
            if ($stored !== null) UploadedDocument::remove($stored['key']);
            throw $error;
        }
        $this->audit($finish ? 'action_done' : 'action_progress', $id);
    }

    /** Somebody other than the person who did the work confirms its effect, or sends it back. */
    public function verify(array $action, bool $accepted, string $note): void
    {
        $this->require($this->can('verify'));
        $id = (int)$action['id'];
        $note = mb_substr(trim($note), 0, 2000);
        if ($note === '') throw new DocumentValidationException([[$accepted ? 'error_action_effect' : 'error_note_required']]);
        $this->transaction(function () use ($id, $accepted, $note): void {
            $now = $this->lock($id, ['Done']);
            if (!$this->mayVerify($now)) throw new DocumentValidationException([['error_own_action']]);
            $this->repo->update('improvement_actions', $id, ['state' => $accepted ? 'Verified' : 'Open']);
            $this->log($id, $accepted ? 'verified' : 'returned', 100, $note);
        });
        $this->audit($accepted ? 'action_verified' : 'action_returned', $id);
    }

    public function cancel(array $action, string $note): void
    {
        $this->require($this->can('plan'));
        $id = (int)$action['id'];
        $note = mb_substr(trim($note), 0, 2000);
        if ($note === '') throw new DocumentValidationException([['error_note_required']]);
        $this->transaction(function () use ($id, $note): void {
            $now = $this->lock($id, ['Open', 'Done']);
            $this->repo->update('improvement_actions', $id, ['state' => 'Cancelled']);
            $this->log($id, 'cancelled', (int)$now['percent'], $note);
        });
        $this->audit('action_cancelled', $id);
    }

    /** Moves what is still open in the previous year into this one, keeping the link between the two. */
    public function carry(int $program, array $cycle): int
    {
        $this->require($this->can('plan') && $this->inReach($program));
        $previous = AnnualCycleRules::previous($this->requirements->cycles($program), $cycle) ?? throw new DocumentValidationException([['error_nothing_to_carry']]);
        $moved = 0;
        $this->transaction(function () use ($cycle, $previous, &$moved): void {
            foreach ($this->repo->actions((int)$previous['id']) as $old) {
                if ($old['state'] !== 'Open') continue;
                $id = (int)$old['id'];
                if (($this->repo->lockAction($id)['state'] ?? null) !== 'Open') continue;
                $new = array_intersect_key($old, array_flip(['program_specification_id', 'source_type', 'source_ref', 'substandard_id', 'title', 'reason', 'target', 'owner_user_id', 'percent']));
                $copy = $this->repo->insert('improvement_actions', $new + ['cycle_id' => (int)$cycle['id'], 'due_date' => $cycle['ends_on'], 'carried_from_id' => $id, 'created_by_user_id' => $this->userId, 'created_by_name' => $this->userName]);
                $this->log($copy, 'created', (int)$old['percent']);
                $this->repo->update('improvement_actions', $id, ['state' => 'Carried']);
                $this->log($id, 'carried', (int)$old['percent']);
                $moved++;
            }
            if ($moved === 0) throw new DocumentValidationException([['error_nothing_to_carry']]);
        });
        $this->audit('actions_carried', null, ['program' => $program, 'count' => $moved]);
        return $moved;
    }

    public function saveReport(int $program, array $cycle, array $input): void
    {
        $this->require($this->can('plan') && $this->inReach($program));
        $bodies = [];
        foreach (array_keys(AnnualCycleRules::SECTIONS) as $key) {
            $body = is_array($input['sections'] ?? null) && is_string($input['sections'][$key] ?? null) ? trim(str_replace("\r\n", "\n", $input['sections'][$key])) : '';
            if (mb_strlen($body) > 20000) throw new DocumentValidationException([['error_section_length']]);
            $bodies[$key] = $body;
        }
        $this->transaction(function () use ($program, $cycle, $input, $bodies): void {
            $report = $this->repo->lockReport($program, (int)$cycle['id']);
            if ($report['status'] !== 'Draft') throw new DocumentValidationException([['error_report_approved']]);
            // Another person saved while this page was open; saving now would erase their text.
            if ((string)$report['revision'] !== ($input['revision'] ?? '')) throw new DocumentValidationException([['error_report_changed']]);
            foreach ($bodies as $key => $body) $this->repo->saveSection((int)$report['id'], $key, $body);
            $this->repo->update('annual_reports', (int)$report['id'], ['revision' => (int)$report['revision'] + 1, 'updated_by_name' => $this->userName, 'updated_at' => $this->requirements->now()]);
        });
        $this->audit('report_saved', null, ['program' => $program, 'cycle' => $cycle['label']]);
    }

    /**
     * Records the committee decision, keeps the approved text as a Word file and links it to its requirement.
     * @param callable(array):string $word builds the document from the approved report
     */
    public function approveReport(int $program, array $cycle, array $input, callable $word): void
    {
        $this->require($this->can('approve') && $this->inReach($program));
        $meeting = (new GovernedDocumentRepository($this->pdo))->meetings(is_string($input['meeting_id'] ?? null) ? (int)$input['meeting_id'] : 0)[0] ?? null;
        $reference = is_string($input['decision_reference'] ?? null) ? trim($input['decision_reference']) : '';
        $problems = [];
        if ($meeting === null) $problems[] = ['error_meeting_required'];
        elseif (!$meeting['quorum_met']) $problems[] = ['error_quorum', ['present' => $meeting['present_count'], 'required' => $meeting['required_count']]];
        elseif ($meeting['meeting_date'] < $cycle['starts_on']) $problems[] = ['error_meeting_year'];
        if ($reference === '' || mb_strlen($reference) > 100) $problems[] = ['error_reference_required'];
        if ($problems) throw new DocumentValidationException($problems);
        $this->keepAsProof($program, $cycle, AnnualCycleRules::REPORT_REQUIREMENT, 'annual-report', function () use ($program, $cycle, $input, $meeting, $reference, $word): string {
            $report = $this->repo->lockReport($program, (int)$cycle['id']);
            if ($report['status'] !== 'Draft' || (string)$report['revision'] !== ($input['revision'] ?? '')) throw new DocumentValidationException([['error_report_changed']]);
            if (AnnualCycleRules::unwritten($this->repo->sections((int)$report['id']))) throw new DocumentValidationException([['error_report_unwritten']]);
            $this->repo->update('annual_reports', (int)$report['id'], ['status' => 'Approved', 'revision' => (int)$report['revision'] + 1, 'meeting_id' => (int)$meeting['id'], 'meeting_label' => mb_substr($meeting['committee_name'] . ' · ' . $meeting['meeting_title'], 0, 500), 'meeting_date' => $meeting['meeting_date'], 'decision_reference' => $reference, 'approved_by_name' => $this->userName, 'approved_at' => $this->requirements->now()]);
            return $word($this->repo->report($program, (int)$cycle['id']));
        }, fn(int $evidence) => $this->repo->update('annual_reports', (int)$this->repo->report($program, (int)$cycle['id'])['id'], ['evidence_item_id' => $evidence]));
        $this->audit('report_approved', null, ['program' => $program, 'cycle' => $cycle['label']]);
    }

    /** Opens an approved report for changes. The file approved earlier stays in the evidence repository. */
    public function reopenReport(int $program, array $cycle): void
    {
        $this->require($this->can('approve') && $this->inReach($program));
        $this->transaction(function () use ($program, $cycle): void {
            $report = $this->repo->report($program, (int)$cycle['id'], true);
            if (($report['status'] ?? null) !== 'Approved') throw new DocumentValidationException([['error_report_changed']]);
            $this->repo->update('annual_reports', (int)$report['id'], ['status' => 'Draft', 'revision' => (int)$report['revision'] + 1, 'meeting_id' => null, 'meeting_label' => null, 'meeting_date' => null, 'decision_reference' => null, 'approved_by_name' => null, 'approved_at' => null, 'evidence_item_id' => null]);
        });
        $this->audit('report_reopened', null, ['program' => $program, 'cycle' => $cycle['label']]);
    }

    /** Keeps the improvement plan as it is now as proof for its requirement. */
    public function savePlan(int $program, array $cycle, string $word): void
    {
        $this->require($this->can('plan') && $this->inReach($program));
        if (!$this->planNeedsProof($program, $cycle)) throw new DocumentValidationException([['error_plan_saved']]);
        $this->keepAsProof($program, $cycle, AnnualCycleRules::PLAN_REQUIREMENT, 'improvement-plan', static fn(): string => $word);
        $this->audit('plan_saved', null, ['program' => $program, 'cycle' => $cycle['label']]);
    }

    /** False when the plan is already waiting for review or accepted, or the program does not ask for it. */
    public function planNeedsProof(int $program, array $cycle): bool
    {
        $row = $this->requirement($program, $cycle, AnnualCycleRules::PLAN_REQUIREMENT);
        return $row !== null && !in_array($row['state'], ['awaiting', ...RequirementRules::CLOSED], true);
    }

    public function maySee(array $action): bool
    {
        return $this->inReach((int)$action['program_specification_id']) && ($this->can('view_all') || $this->isOwner($action));
    }

    public function mayWork(array $action): bool
    {
        return $this->inReach((int)$action['program_specification_id']) && ($this->isOwner($action) || $this->can('plan'));
    }

    public function mayVerify(array $action): bool
    {
        return $this->can('verify') && $this->inReach((int)$action['program_specification_id']) && !$this->isOwner($action) && (int)$action['finished_by'] !== $this->userId;
    }

    public function isOwner(array $action): bool
    {
        return $action['owner_user_id'] !== null && (int)$action['owner_user_id'] === $this->userId;
    }

    /** Active people who can open the program. @return list<array> */
    public function owners(int $program): array
    {
        return array_values(array_filter($this->requirements->users(), fn(array $user): bool => in_array($program, array_map('intval', array_column($this->requirements->programs($user['role'], (int)$user['id']), 'id')), true)));
    }

    public function can(string $permission): bool
    {
        return PermissionMatrix::allows($this->role, 'annual_cycle', $permission);
    }

    /** Stores a document made here as evidence and links it to the requirement, if the program has one. */
    private function keepAsProof(int $program, array $cycle, string $catalogueKey, string $name, callable $build, ?callable $after = null): void
    {
        $row = $this->requirement($program, $cycle, $catalogueKey);
        $key = null;
        $make = function () use ($row, $cycle, $name, $build, $after, &$key): int {
            $key = UploadedDocument::keep($build(), 'docx', 'uploads');
            $evidence = $this->requirements->insert('evidence_items', ['substandard_id' => (int)$row['substandard_id'], 'title' => mb_substr(($row['title_ar'] ?: $row['title_en']) . ' ' . $cycle['label'], 0, 255), 'standard_name' => $row['standard_code'], 'substandard_code' => $row['substandard_code'], 'evidence_type' => 'Document', 'responsible_person' => mb_substr($this->userName, 0, 150), 'status' => 'Uploaded', 'academic_year' => $cycle['label']]);
            $this->requirements->insert('evidence_files', ['evidence_id' => $evidence, 'file_name' => $name . '-' . date('Y-m-d') . '.docx', 'file_path' => $key]);
            if ($after !== null) $after($evidence);
            return $evidence;
        };
        try {
            if ($row !== null && $row['state'] !== 'not_applicable') (new RequirementService($this->pdo, $this->requirements, $this->role, $this->userId, $this->userName))->linkMade($row, $program, $cycle, $make, 'cycle_document_linked');
            else $this->transaction(static fn() => $build());
        } catch (Throwable $error) {
            if ($key !== null) UploadedDocument::remove($key);
            throw $error;
        }
    }

    private function requirement(int $program, array $cycle, string $catalogueKey): ?array
    {
        foreach ($this->requirements->board($program, $cycle) as $row) if ($row['catalogue_key'] === $catalogueKey) return $row;
        return null;
    }

    private function read(array $input, array $cycle, ?array $existing = null): array
    {
        $owners = $this->owners($existing !== null ? (int)$existing['program_specification_id'] : (int)$cycle['program_specification_id']);
        [$values, $problems] = AnnualCycleRules::read($input, array_map('intval', array_column($owners, 'id')), array_map('intval', array_column($this->requirements->criteria(), 'id')), $cycle);
        if ($problems) throw new DocumentValidationException($problems);
        return $values;
    }

    private function lock(int $id, array $states): array
    {
        $action = $this->repo->lockAction($id) ?? throw new RuntimeException('Action is gone.', 404);
        $this->require($this->maySee($action));
        if (!in_array($action['state'], $states, true)) throw new DocumentValidationException([['error_action_state']]);
        return $action;
    }

    private function log(int $id, string $kind, int $percent, ?string $note = null, ?array $file = null): void
    {
        $this->repo->insert('improvement_action_updates', ['action_id' => $id, 'kind' => $kind, 'percent' => $percent, 'note' => $note, 'file_name' => $file['name'] ?? null, 'file_path' => $file['key'] ?? null, 'user_id' => $this->userId, 'user_name' => $this->userName]);
    }

    private function inReach(int $program): bool
    {
        return in_array($program, array_map('intval', array_column($this->programs(), 'id')), true);
    }

    private function require(bool $allowed): void
    {
        if (!$allowed) throw new RuntimeException('Forbidden', 403);
    }

    private function audit(string $event, ?int $id, array $metadata = []): void
    {
        AuditLogger::record($this->pdo, 'annual_' . $event, 'allowed', 'Annual Cycle', $metadata, 'improvement_action', $id);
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
