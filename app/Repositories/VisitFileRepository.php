<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;

final class VisitFileRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @param list<int> $evidence @return array<int,list<array>> files of each evidence item */
    public function evidenceFiles(array $evidence): array
    {
        if ($evidence === []) return [];
        $files = [];
        foreach ($this->pdo->query('SELECT id, evidence_id, file_name, file_path FROM evidence_files WHERE evidence_id IN (' . implode(',', array_map('intval', $evidence)) . ') ORDER BY evidence_id, id')->fetchAll(PDO::FETCH_ASSOC) as $file) $files[(int)$file['evidence_id']][] = $file;
        return $files;
    }

    /** The newest stored file of every approved course specification of the program. */
    public function courseSpecificationFiles(int $program): array
    {
        return $this->rows("SELECT f.id, f.original_filename file_name, f.file_path, c.course_code, c.course_title FROM course_specifications c
            JOIN course_specification_files f ON f.id = (SELECT MAX(x.id) FROM course_specification_files x WHERE x.course_specification_id = c.id)
            WHERE c.program_specification_id = :program AND (c.approval_status = 'Approved' OR c.status = 'Approved') ORDER BY c.course_code, c.id", [':program' => $program]);
    }

    public function approvedManual(int $program): ?array
    {
        return $this->rows("SELECT id, title, source_original_name, source_storage_key, source_sha256 FROM program_manuals WHERE program_specification_id = :program AND status = 'Approved' AND source_storage_key IS NOT NULL ORDER BY id DESC LIMIT 1", [':program' => $program])[0] ?? null;
    }

    /** Self-study sections of one year, by standard. They are written once for the year, not per program. */
    public function selfStudy(string $year): array
    {
        return $this->rows('SELECT r.*, s.standard_code, s.standard_title FROM ssr_sections r JOIN standards s ON s.id = r.standard_id WHERE r.academic_year = :year ORDER BY s.standard_code, r.id', [':year' => $year]);
    }

    private function rows(string $sql, array $values): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
