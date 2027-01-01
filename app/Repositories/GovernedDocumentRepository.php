<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;
use QualitySystem\Domain\GovernedDocument\DocumentWorkflow;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Security\RecordScope;

final class GovernedDocumentRepository
{
    private const OPEN = "('Draft','In Review','Ready for Committee','Approved')";

    public function __construct(private readonly PDO $pdo) {}

    /** People without "drafts" permission see published documents only. */
    public static function seesDrafts(string $role): bool
    {
        return PermissionMatrix::allows($role, 'governed_documents', 'drafts');
    }

    private function scope(string $role, int $userId): string
    {
        $scope = RecordScope::isGlobal($role) ? '1=1'
            : "(d.program_specification_id IS NULL OR d.program_specification_id IN (SELECT program_specification_id FROM user_program_access WHERE user_id = $userId))";
        return self::seesDrafts($role) ? $scope : "$scope AND p.id IS NOT NULL AND d.status = 'Active'";
    }

    private const SELECT = 'SELECT d.*, p.id published_id, p.title published_title, p.version_major published_major, p.version_minor published_minor,
            p.effective_date, p.next_review_date, o.id open_id, o.title open_title, o.version_major open_major, o.version_minor open_minor, o.status open_status,
            ps.program_name, u.full_name owner_name
        FROM governed_documents d
        LEFT JOIN governed_document_versions p ON p.document_id = d.id AND p.status = \'Published\'
        LEFT JOIN governed_document_versions o ON o.document_id = d.id AND o.status IN ' . self::OPEN . '
        LEFT JOIN program_specifications ps ON ps.id = d.program_specification_id
        LEFT JOIN users u ON u.id = d.owner_user_id';

    public function all(string $role, int $userId, array $filters = []): array
    {
        $where = [$this->scope($role, $userId)];
        $values = [];
        if (in_array($filters['type'] ?? '', DocumentWorkflow::TYPES, true)) {
            $where[] = 'd.doc_type = :type';
            $values[':type'] = $filters['type'];
        }
        $drafts = self::seesDrafts($role);
        $where[] = match ($filters['state'] ?? '') {
            'published' => "p.id IS NOT NULL AND d.status = 'Active'",
            'open' => $drafts ? 'o.id IS NOT NULL' : '1=0',
            'overdue' => "p.next_review_date < CURDATE() AND d.status = 'Active'",
            'due' => "p.next_review_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY) AND d.status = 'Active'",
            'retired' => "d.status = 'Retired'",
            default => '1=1',
        };
        $search = trim((string)($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where[] = '(d.doc_code LIKE :q1 OR p.title LIKE :q2' . ($drafts ? ' OR o.title LIKE :q3' : '') . ')';
            $values[':q1'] = $values[':q2'] = $like;
            if ($drafts) $values[':q3'] = $like;
        }
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY d.status, d.doc_type, d.doc_code');
        $statement->execute($values);
        return array_map(fn(array $row): array => self::withoutDraft($row, $role), $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private static function withoutDraft(array $row, string $role): array
    {
        return self::seesDrafts($role) ? $row : array_merge($row, ['open_id' => null, 'open_title' => null, 'open_major' => null, 'open_minor' => null, 'open_status' => null]);
    }

    public function find(int $id, string $role, int $userId): ?array
    {
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE d.id = :id AND ' . $this->scope($role, $userId));
        $statement->execute([':id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row ? self::withoutDraft($row, $role) : null;
    }

    /** Serialises changes to one document. Call inside a transaction. */
    public function lock(int $id): void
    {
        $this->pdo->prepare('SELECT id FROM governed_documents WHERE id = :id FOR UPDATE')->execute([':id' => $id]);
    }

    public function versions(int $documentId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM governed_document_versions WHERE document_id = :id ORDER BY version_major DESC, version_minor DESC');
        $statement->execute([':id' => $documentId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function version(int $documentId, int $versionId): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM governed_document_versions WHERE id = :id AND document_id = :document');
        $statement->execute([':id' => $versionId, ':document' => $documentId]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function sections(int $versionId): array
    {
        $statement = $this->pdo->prepare('SELECT heading, body, guidance FROM governed_document_sections WHERE version_id = :id ORDER BY sort_order');
        $statement->execute([':id' => $versionId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** All committee decisions of a document, newest first. */
    public function decisions(int $documentId): array
    {
        $statement = $this->pdo->prepare('SELECT x.*, v.version_major, v.version_minor FROM governed_document_decisions x
            JOIN governed_document_versions v ON v.id = x.version_id WHERE v.document_id = :id ORDER BY x.id DESC');
        $statement->execute([':id' => $documentId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function events(int $documentId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM governed_document_events WHERE document_id = :id ORDER BY id DESC');
        $statement->execute([':id' => $documentId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Documents decided in one meeting, for the meeting page. */
    public function decidedInMeeting(int $meetingId, string $role, int $userId): array
    {
        $statement = $this->pdo->prepare('SELECT x.decision, x.decision_reference, v.id version_id, v.title, v.version_major, v.version_minor, d.id document_id, d.doc_code
            FROM governed_document_decisions x JOIN governed_document_versions v ON v.id = x.version_id JOIN governed_documents d ON d.id = v.document_id
            LEFT JOIN governed_document_versions p ON p.document_id = d.id AND p.status = \'Published\'
            WHERE x.meeting_id = :meeting AND ' . $this->scope($role, $userId) . ' ORDER BY x.id');
        $statement->execute([':meeting' => $meetingId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Meetings already held, with attendance against the committee's quorum. */
    public function meetings(?int $meetingId = null): array
    {
        $statement = $this->pdo->prepare("SELECT m.id, m.meeting_title, m.meeting_date, m.required_quorum_count, c.committee_name, c.quorum_percent,
                (SELECT COUNT(*) FROM committee_members x WHERE x.committee_id = c.id AND x.status = 'Active') member_count,
                (SELECT COUNT(*) FROM committee_meeting_attendance a WHERE a.meeting_id = m.id) listed_count,
                (SELECT COUNT(*) FROM committee_meeting_attendance a WHERE a.meeting_id = m.id AND a.attendance_status IN ('Present', 'Online')) present_count
            FROM committee_meetings m JOIN committees c ON c.id = m.committee_id
            WHERE m.meeting_date <= CURDATE() AND COALESCE(m.status, '') <> 'Cancelled'" . ($meetingId !== null ? ' AND m.id = :id' : '') . '
            ORDER BY m.meeting_date DESC, m.id DESC LIMIT 300');
        $statement->execute($meetingId !== null ? [':id' => $meetingId] : []);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['required_count'] = $row['required_quorum_count'] !== null ? (int)$row['required_quorum_count']
                : DocumentWorkflow::requiredAttendance(max((int)$row['member_count'], (int)$row['listed_count']), (int)$row['quorum_percent']);
            $row['quorum_met'] = (int)$row['present_count'] >= $row['required_count'];
        }
        return $rows;
    }

    public function programs(string $role, int $userId): array
    {
        $where = RecordScope::isGlobal($role) ? '1=1' : "id IN (SELECT program_specification_id FROM user_program_access WHERE user_id = $userId)";
        return $this->pdo->query("SELECT id, program_name, program_code FROM program_specifications WHERE $where ORDER BY program_name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function owners(): array
    {
        return $this->pdo->query("SELECT id, full_name FROM users WHERE status = 'Active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function codeTaken(string $code, ?int $exceptId): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM governed_documents WHERE doc_code = :code AND id <> :id');
        $statement->execute([':code' => $code, ':id' => $exceptId ?? 0]);
        return (int)$statement->fetchColumn() > 0;
    }

    public function nextCode(string $prefix): string
    {
        $statement = $this->pdo->prepare('SELECT doc_code FROM governed_documents WHERE doc_code LIKE :prefix');
        $statement->execute([':prefix' => $prefix . '-%']);
        $highest = 0;
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $code) {
            if (preg_match('/^' . $prefix . '-(\d{1,6})$/', (string)$code, $match)) $highest = max($highest, (int)$match[1]);
        }
        return sprintf('%s-%03d', $prefix, $highest + 1);
    }

    /** Column names come from the service, never from the request. */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $this->pdo->prepare("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($values);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(string $table, int $id, array $values): void
    {
        $set = implode(', ', array_map(static fn(string $column): string => "$column = :$column", array_keys($values)));
        $this->pdo->prepare("UPDATE $table SET $set WHERE id = :row_id")->execute($values + ['row_id' => $id]);
    }

    public function replaceSections(int $versionId, array $sections): void
    {
        $this->pdo->prepare('DELETE FROM governed_document_sections WHERE version_id = :id')->execute([':id' => $versionId]);
        foreach (array_values($sections) as $index => $section) {
            $this->insert('governed_document_sections', ['version_id' => $versionId, 'sort_order' => $index + 1, 'heading' => $section['heading'], 'body' => $section['body'], 'guidance' => $section['guidance']]);
        }
    }

    public function supersedePublished(int $documentId): void
    {
        $this->pdo->prepare("UPDATE governed_document_versions SET status = 'Superseded' WHERE document_id = :id AND status = 'Published'")->execute([':id' => $documentId]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM governed_documents WHERE id = :id')->execute([':id' => $id]);
    }

    public function institution(): array
    {
        return $this->pdo->query('SELECT institution_name, college_name, department_name FROM system_settings ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    }
}
