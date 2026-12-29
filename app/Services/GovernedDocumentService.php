<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\GovernedDocument\DocumentWorkflow;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Security\RecordScope;
use RuntimeException;
use Throwable;

final class GovernedDocumentService
{
    private const MODULE = 'governed_documents';
    private const MAX_SECTIONS = 80;
    private const MAX_FILE_BYTES = 20 * 1024 * 1024;

    public function __construct(private readonly PDO $pdo, private readonly GovernedDocumentRepository $repo, private readonly string $role, private readonly int $userId, private readonly string $userName) {}

    /** Institution-wide documents are changed only by the quality administration. */
    public static function canChange(string $role, array $document): bool
    {
        return PermissionMatrix::allows($role, self::MODULE, 'update') && (RecordScope::isGlobal($role) || $document['program_specification_id'] !== null);
    }

    public function create(array $input, array $file): int
    {
        $this->require('create');
        [$document, $version, $sections] = $this->validated($input, null);
        $upload = $this->storeUpload($file);
        return $this->transaction(function () use ($document, $version, $sections, $upload): int {
            if ($document['doc_code'] === '') $document['doc_code'] = $this->repo->nextCode(DocumentWorkflow::CODE_PREFIXES[$document['doc_type']]);
            $id = $this->repo->insert('governed_documents', $document + ['created_by_user_id' => $this->userId]);
            $versionId = $this->repo->insert('governed_document_versions', $version + $upload + ['document_id' => $id, 'prepared_by_user_id' => $this->userId, 'prepared_by_name' => $this->userName]);
            $this->repo->replaceSections($versionId, $sections);
            $this->event($id, $versionId, '1.0', 'created');
            return $id;
        }, $upload);
    }

    public function updateDraft(int $id, array $input, array $file): void
    {
        $document = $this->changeable($id);
        [$fields, $version, $sections] = $this->validated($input, $document);
        $upload = $this->storeUpload($file);
        $oldFile = null;
        $this->transaction(function () use ($id, $input, $fields, $version, $sections, $upload, &$oldFile): void {
            $this->repo->lock($id);
            $draft = $this->openVersion($id);
            if ($draft === null || $draft['status'] !== 'Draft') throw new DocumentValidationException([['error_not_draft']]);
            if ((int)($input['content_revision'] ?? 0) !== (int)$draft['content_revision']) throw new DocumentValidationException([['error_changed_elsewhere']]);
            if ($upload || !empty($input['remove_file'])) {
                $oldFile = $draft['file_storage_key'];
                $upload = $upload ?: ['file_original_name' => null, 'file_storage_key' => null, 'file_sha256' => null, 'file_mime' => null, 'file_size' => null];
            }
            if ($fields['doc_code'] === '') unset($fields['doc_code']);
            $this->repo->update('governed_documents', $id, $fields);
            $this->repo->update('governed_document_versions', (int)$draft['id'], $version + $upload + ['content_revision' => (int)$draft['content_revision'] + 1]);
            $this->repo->replaceSections((int)$draft['id'], $sections);
            $this->event($id, (int)$draft['id'], self::label($draft), 'edited');
        }, $upload);
        if ($oldFile !== null) $this->removeFile($oldFile);
    }

    /** Starts an amendment from the published version. */
    public function startVersion(int $id, array $input): void
    {
        $this->changeable($id);
        $type = ($input['change_type'] ?? '') === 'Minor' ? 'Minor' : 'Major';
        $reason = trim((string)($input['change_reason'] ?? ''));
        if ($reason === '') throw new DocumentValidationException([['error_reason_required']]);
        $this->transaction(function () use ($id, $type, $reason): void {
            $this->repo->lock($id);
            $versions = $this->repo->versions($id);
            $published = array_values(array_filter($versions, static fn(array $v): bool => $v['status'] === 'Published'))[0] ?? null;
            if ($published === null || $this->openVersion($id) !== null) throw new DocumentValidationException([['error_open_version']]);
            [$major, $minor] = DocumentWorkflow::nextVersion((int)$versions[0]['version_major'], (int)$versions[0]['version_minor'], $type);
            $versionId = $this->repo->insert('governed_document_versions', ['document_id' => $id, 'version_major' => $major, 'version_minor' => $minor, 'title' => $published['title'], 'change_reason' => $reason, 'prepared_by_user_id' => $this->userId, 'prepared_by_name' => $this->userName]);
            $this->repo->replaceSections($versionId, $this->repo->sections((int)$published['id']));
            $this->event($id, $versionId, "$major.$minor", 'version_started', $reason);
        });
    }

    public function transition(int $id, string $action, array $input): void
    {
        $permission = DocumentWorkflow::permission($action) ?? throw new RuntimeException('Invalid workflow action.', 422);
        $this->require($permission);
        $document = $permission === 'update' ? $this->changeable($id) : $this->visible($id);
        if ($document['status'] !== 'Active') throw new DocumentValidationException([['error_retired']]);
        $note = trim((string)($input['note'] ?? ''));
        $this->transaction(function () use ($id, $action, $input, $note, $document): void {
            $this->repo->lock($id);
            $version = $this->openVersion($id);
            $next = $version !== null ? DocumentWorkflow::next($action, $version['status']) : null;
            // The version shown on the page must still be the one being decided on.
            if ($next === null || (int)($input['version_id'] ?? 0) !== (int)$version['id'] || (int)($input['content_revision'] ?? 0) !== (int)$version['content_revision']) {
                throw new DocumentValidationException([['error_stale_action']]);
            }
            $values = match ($action) {
                'submit' => $this->submission($version),
                'endorse' => $this->endorsement($version),
                'return' => $note !== '' ? [] : throw new DocumentValidationException([['error_note_required']]),
                'approve' => $this->decision($version, 'Approved', $input, $note),
                'committee_return' => $note !== '' ? $this->decision($version, 'Returned', $input, $note) : throw new DocumentValidationException([['error_note_required']]),
                'publish' => $this->publication($version, $document, $input),
            };
            if ($action === 'publish') $this->repo->supersedePublished($id);
            $this->repo->update('governed_document_versions', (int)$version['id'], $values + ['status' => $next]);
            $this->event($id, (int)$version['id'], self::label($version), $action, $note !== '' ? $note : null);
        });
    }

    public function setRetired(int $id, bool $retired, string $note): void
    {
        $this->require('approve');
        $this->visible($id);
        if (trim($note) === '') throw new DocumentValidationException([['error_note_required']]);
        $this->transaction(function () use ($id, $retired, $note): void {
            $this->repo->lock($id);
            if ($retired && $this->openVersion($id) !== null) throw new DocumentValidationException([['error_open_version_retire']]);
            $this->repo->update('governed_documents', $id, ['status' => $retired ? 'Retired' : 'Active']);
            $this->event($id, null, null, $retired ? 'retired' : 'reactivated', trim($note));
        });
    }

    /** Only documents no committee has ever decided on may be deleted; the rest are retired. */
    public function delete(int $id): void
    {
        $this->require('delete');
        $this->visible($id);
        $files = [];
        $this->transaction(function () use ($id, &$files): void {
            $this->repo->lock($id);
            if ($this->repo->decisions($id)) throw new DocumentValidationException([['error_delete_decided']]);
            $files = array_filter(array_column($this->repo->versions($id), 'file_storage_key'));
            $this->repo->delete($id);
            AuditLogger::record($this->pdo, 'governed_document_deleted', 'allowed', 'Governed Documents', [], 'governed_document', $id);
        });
        foreach ($files as $key) $this->removeFile((string)$key);
    }

    public static function label(array $version): string
    {
        return $version['version_major'] . '.' . $version['version_minor'];
    }

    private function submission(array $version): array
    {
        $problems = [];
        $sections = $this->repo->sections((int)$version['id']);
        $empty = array_filter($sections, static fn(array $s): bool => trim((string)$s['body']) === '');
        if ($empty) $problems[] = ['error_empty_sections', ['sections' => implode('، ', array_column($empty, 'heading'))]];
        if (!$sections && !$version['file_storage_key']) $problems[] = ['error_no_content'];
        $first = (int)$version['version_major'] === 1 && (int)$version['version_minor'] === 0;
        if (!$first && trim((string)$version['change_summary']) === '') $problems[] = ['error_summary_required'];
        if ($problems) throw new DocumentValidationException($problems);
        return ['submitted_by_user_id' => $this->userId, 'reviewed_by_user_id' => null, 'reviewed_by_name' => null, 'reviewed_at' => null];
    }

    private function endorsement(array $version): array
    {
        if (in_array($this->userId, [(int)$version['submitted_by_user_id'], (int)$version['prepared_by_user_id']], true)) throw new DocumentValidationException([['error_own_review']]);
        return ['reviewed_by_user_id' => $this->userId, 'reviewed_by_name' => $this->userName, 'reviewed_at' => date('Y-m-d H:i:s')];
    }

    private function decision(array $version, string $decision, array $input, string $note): array
    {
        $meeting = $this->repo->meetings((int)($input['meeting_id'] ?? 0))[0] ?? null;
        $reference = trim((string)($input['decision_reference'] ?? ''));
        $problems = [];
        if ($meeting === null) $problems[] = ['error_meeting_required'];
        elseif (!$meeting['quorum_met']) $problems[] = ['error_quorum', ['present' => $meeting['present_count'], 'required' => $meeting['required_count']]];
        if ($reference === '' || mb_strlen($reference) > 100) $problems[] = ['error_reference_required'];
        if ($problems) throw new DocumentValidationException($problems);
        $this->repo->insert('governed_document_decisions', [
            'version_id' => (int)$version['id'], 'meeting_id' => (int)$meeting['id'], 'committee_name' => $meeting['committee_name'], 'meeting_title' => $meeting['meeting_title'],
            'meeting_date' => $meeting['meeting_date'], 'present_count' => (int)$meeting['present_count'], 'required_count' => $meeting['required_count'], 'decision' => $decision,
            'decision_reference' => $reference, 'notes' => $note !== '' ? $note : null, 'recorded_by_user_id' => $this->userId, 'recorded_by_name' => $this->userName,
        ]);
        return $decision === 'Approved' ? ['content_sha256' => DocumentWorkflow::contentHash($version['title'], $this->repo->sections((int)$version['id']), $version['file_sha256'])] : [];
    }

    private function publication(array $version, array $document, array $input): array
    {
        $date = (string)($input['effective_date'] ?? '');
        if (!self::isDate($date)) throw new DocumentValidationException([['error_effective_date']]);
        // Publishing replaces the current version at once, so it waits for the effective date.
        if ($date > date('Y-m-d')) throw new DocumentValidationException([['error_effective_future']]);
        $approval = array_values(array_filter($this->repo->decisions((int)$document['id']), static fn(array $d): bool => (int)$d['version_id'] === (int)$version['id'] && $d['decision'] === 'Approved'))[0] ?? null;
        if ($approval === null || $date < $approval['meeting_date']) throw new DocumentValidationException([['error_effective_before_meeting']]);
        return ['effective_date' => $date, 'next_review_date' => DocumentWorkflow::reviewDate($date, (int)$document['review_cycle_months']), 'published_at' => date('Y-m-d H:i:s')];
    }

    /** @return array{0:array,1:array,2:list<array>} document fields, version fields, sections */
    private function validated(array $input, ?array $existing): array
    {
        $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $problems = [];
        $type = $existing['doc_type'] ?? $text('doc_type');
        if (!in_array($type, DocumentWorkflow::TYPES, true)) $problems[] = ['error_type'];
        $title = $text('title');
        if ($title === '' || mb_strlen($title) > 255) $problems[] = ['error_title'];
        $code = $text('doc_code');
        if ($code !== '' && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}._\/-]{0,39}$/u', $code)) $problems[] = ['error_code'];
        elseif ($code !== '' && $this->repo->codeTaken($code, isset($existing['id']) ? (int)$existing['id'] : null)) $problems[] = ['error_code_taken'];
        $program = $text('program_specification_id') !== '' ? (int)$text('program_specification_id') : null;
        $programs = array_map('intval', array_column($this->repo->programs($this->role, $this->userId), 'id'));
        if ($program === null ? !RecordScope::isGlobal($this->role) : !in_array($program, $programs, true)) $problems[] = ['error_program'];
        $owner = $text('owner_user_id') !== '' ? (int)$text('owner_user_id') : null;
        if ($owner === null || !in_array($owner, array_map('intval', array_column($this->repo->owners(), 'id')), true)) $problems[] = ['error_owner'];
        $cycle = (int)$text('review_cycle_months');
        if ($cycle < 1 || $cycle > 120) $problems[] = ['error_cycle'];

        $sections = [];
        $headings = is_array($input['section_heading'] ?? null) ? array_values($input['section_heading']) : [];
        $bodies = is_array($input['section_body'] ?? null) ? array_values($input['section_body']) : [];
        $guides = is_array($input['section_guidance'] ?? null) ? array_values($input['section_guidance']) : [];
        foreach ($headings as $index => $heading) {
            $heading = is_string($heading) ? trim($heading) : '';
            $body = is_string($bodies[$index] ?? null) ? trim($bodies[$index]) : '';
            if ($heading === '' && $body === '') continue;
            if ($heading === '' || mb_strlen($heading) > 255) $problems[] = ['error_heading', ['number' => $index + 1]];
            $sections[] = ['heading' => $heading, 'body' => $body, 'guidance' => is_string($guides[$index] ?? null) ? mb_substr($guides[$index], 0, 1000) : null];
        }
        if (count($sections) > self::MAX_SECTIONS) $problems[] = ['error_too_many_sections', ['max' => self::MAX_SECTIONS]];
        if ($problems) throw new DocumentValidationException($problems);

        $language = $existing['language'] ?? ($text('language') === 'en' ? 'en' : 'ar');
        return [
            ['doc_code' => $code, 'doc_type' => $type, 'language' => $language, 'program_specification_id' => $program, 'owner_user_id' => $owner, 'review_cycle_months' => $cycle],
            ['title' => $title, 'change_summary' => $text('change_summary') ?: null] + ($existing !== null && $text('change_reason') !== '' ? ['change_reason' => $text('change_reason')] : []),
            $sections,
        ];
    }

    private function storeUpload(array $file): array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) return [];
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name']) || (int)$file['size'] > self::MAX_FILE_BYTES) throw new DocumentValidationException([['error_file']]);
        $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        try {
            $mime = validateUploadedDocument((string)$file['tmp_name'], $extension, ['pdf', 'docx']);
        } catch (RuntimeException) {
            throw new DocumentValidationException([['error_file']]);
        }
        $directory = ensureStorageDirectory('uploads/governed_documents');
        $name = bin2hex(random_bytes(24)) . '.' . $extension;
        $target = $directory . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file((string)$file['tmp_name'], $target)) throw new DocumentValidationException([['error_file']]);
        return ['file_original_name' => safeDownloadName((string)$file['name']), 'file_storage_key' => 'uploads/governed_documents/' . $name, 'file_sha256' => hash_file('sha256', $target), 'file_mime' => $mime, 'file_size' => filesize($target)];
    }

    private function removeFile(string $key): void
    {
        $path = storagePath($key);
        if (is_file($path)) unlink($path);
    }

    private function openVersion(int $id): ?array
    {
        foreach ($this->repo->versions($id) as $version) if (in_array($version['status'], DocumentWorkflow::OPEN, true)) return $version;
        return null;
    }

    private function visible(int $id): array
    {
        return $this->repo->find($id, $this->role, $this->userId) ?? throw new RuntimeException('Document not found.', 404);
    }

    private function changeable(int $id): array
    {
        $this->require('update');
        $document = $this->visible($id);
        if (!self::canChange($this->role, $document)) throw new RuntimeException('Forbidden', 403);
        if ($document['status'] !== 'Active') throw new DocumentValidationException([['error_retired']]);
        return $document;
    }

    private function require(string $permission): void
    {
        if (!PermissionMatrix::allows($this->role, self::MODULE, $permission)) throw new RuntimeException('Forbidden', 403);
    }

    private function event(int $documentId, ?int $versionId, ?string $label, string $action, ?string $note = null): void
    {
        $this->repo->insert('governed_document_events', ['document_id' => $documentId, 'version_id' => $versionId, 'version_label' => $label, 'action' => $action, 'note' => $note, 'user_id' => $this->userId, 'user_name' => $this->userName]);
        AuditLogger::record($this->pdo, 'governed_document_' . $action, 'allowed', 'Governed Documents', ['version' => $label], 'governed_document', $documentId);
    }

    private function transaction(callable $work, array $upload = []): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if (isset($upload['file_storage_key'])) $this->removeFile($upload['file_storage_key']);
            throw $error;
        }
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
