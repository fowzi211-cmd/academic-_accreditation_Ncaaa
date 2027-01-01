<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use PDOException;
use QualitySystem\Domain\Portal\PortalRules;
use QualitySystem\Security\AuditLogger;
use RuntimeException;

final class PortalService
{
    public function __construct(private readonly PDO $pdo, private readonly string $role = '') {}

    /** What a visitor without an account may see. */
    public function listed(): array
    {
        return $this->pdo->query('SELECT name_ar, name_en, address FROM portal_universities WHERE is_listed = 1 ORDER BY name_ar, id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function all(): array
    {
        $this->requireAdmin();
        return $this->pdo->query('SELECT * FROM portal_universities ORDER BY name_ar, id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save(?int $id, array $input): void
    {
        $this->requireAdmin();
        [$values, $problems] = PortalRules::read($input);
        if ($problems) throw new DocumentValidationException($problems);
        if ($id !== null) $this->requireEntry($id);
        try {
            $this->pdo->prepare($id === null
                ? 'INSERT INTO portal_universities (name_ar, name_en, address, is_listed) VALUES (:name_ar, :name_en, :address, :is_listed)'
                : 'UPDATE portal_universities SET name_ar = :name_ar, name_en = :name_en, address = :address, is_listed = :is_listed WHERE id = :id')->execute($values + ($id === null ? [] : ['id' => $id]));
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? 0) === 1062) throw new DocumentValidationException([['error_portal_taken']]);
            throw $error;
        }
        AuditLogger::record($this->pdo, 'portal_university_saved', 'allowed', 'Portal', [], 'portal_university', $id ?? (int)$this->pdo->lastInsertId());
    }

    public function delete(int $id): void
    {
        $this->requireAdmin();
        $this->requireEntry($id);
        $this->pdo->prepare('DELETE FROM portal_universities WHERE id = ?')->execute([$id]);
        AuditLogger::record($this->pdo, 'portal_university_deleted', 'allowed', 'Portal', [], 'portal_university', $id);
    }

    private function requireEntry(int $id): void
    {
        $found = $this->pdo->prepare('SELECT 1 FROM portal_universities WHERE id = ?');
        $found->execute([$id]);
        if ($found->fetchColumn() === false) throw new RuntimeException('Not found.', 404);
    }

    private function requireAdmin(): void
    {
        if ($this->role !== 'Admin') throw new RuntimeException('Forbidden', 403);
    }
}
