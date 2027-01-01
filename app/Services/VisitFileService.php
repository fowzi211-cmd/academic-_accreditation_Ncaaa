<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use InvalidArgumentException;
use PDO;
use QualitySystem\Domain\VisitFile\VisitFileRules;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Repositories\VisitFileRepository;
use QualitySystem\Support\Translator;

/** Collects the checked proof of every criterion for one program and year. */
final class VisitFileService
{
    private readonly RequirementRepository $requirements;
    private readonly VisitFileRepository $repo;
    private readonly GovernedDocumentRepository $documents;
    /** @var array<string,string> stored file => place in the visit file, so a file used twice is included once */
    private array $places = [];
    /** @var array<string,int> */
    private array $numbers = [];

    public function __construct(PDO $pdo, private readonly Translator $t, private readonly string $role, private readonly int $userId)
    {
        $this->requirements = new RequirementRepository($pdo);
        $this->repo = new VisitFileRepository($pdo);
        $this->documents = new GovernedDocumentRepository($pdo);
    }

    /**
     * Requirements with their proof. Each proof has title, link, problem (null when included), and for included
     * proof: entry (its place in the file), size, and path or build (how to get its content).
     */
    public function collect(int $program, array $cycle): array
    {
        $this->places = $this->numbers = [];
        $rows = $this->requirements->board($program, $cycle);
        $evidence = [];
        foreach ($rows as $row) foreach ($row['links'] as $link) if ($link['evidence_item_id'] !== null) $evidence[] = (int)$link['evidence_item_id'];
        $files = $this->repo->evidenceFiles($evidence);
        foreach ($rows as &$row) {
            $row['proof'] = [];
            if ($row['state'] === 'not_applicable') continue;
            foreach ($row['links'] as $link) {
                $row['proof'] = array_merge($row['proof'], $link['evidence_item_id'] !== null
                    ? $this->evidence($row, $link, $files[(int)$link['evidence_item_id']] ?? [])
                    : $this->document($row, $link));
            }
            if ($row['kind'] === 'check') $row['proof'] = array_merge($row['proof'], $this->records($row, $program));
        }
        return $rows;
    }

    /** @return list<array> proof that goes in, each stored file once */
    public static function included(array $rows): array
    {
        $entries = [];
        foreach ($rows as $row) foreach ($row['proof'] as $proof) if ($proof['problem'] === null) $entries[$proof['entry']] ??= $proof;
        return array_values($entries);
    }

    public function selfStudy(array $cycle): array
    {
        return $this->repo->selfStudy($cycle['label']);
    }

    private function evidence(array $row, array $link, array $files): array
    {
        $problem = VisitFileRules::fileProblem($row['review_status'], count($files));
        if ($files === []) return [['title' => (string)$link['evidence_title'], 'link' => null, 'problem' => $problem]];
        return array_map(fn(array $file): array => $this->stored($row, $file['file_name'], (string)$file['file_path'], '/download_file.php?id=' . (int)$file['id'], $problem), $files);
    }

    private function document(array $row, array $link): array
    {
        $id = (int)$link['governed_document_id'];
        $document = $this->documents->find($id, $this->role, $this->userId);
        $base = ['title' => $link['doc_code'] . ' ' . $link['doc_title'], 'link' => $document !== null ? '/documents/' . $id : null];
        $problem = VisitFileRules::documentProblem($link['published_id'] !== null, $link['doc_status'] === 'Active', $link['next_review_date'], date('Y-m-d'));
        $version = $document !== null && $problem === null ? $this->documents->version($id, (int)$link['published_id']) : null;
        if ($version === null) return [$base + ['problem' => $problem ?? 'unpublished']];
        // The Word copy carries the text and the committee decision that approved it.
        $name = VisitFileRules::safeName($link['doc_code'] . ' ' . $version['title'] . '.docx');
        $proof = [$base + ['problem' => null, 'entry' => $this->place($row, "document:$id", $name), 'size' => 0,
            'build' => fn(): string => (new GovernedDocumentWordExport($this->t))->build($document, $version, $this->documents->sections((int)$version['id']), $this->documents->decisions($id), $this->documents->versions($id), $this->documents->institution())]];
        if ($version['file_storage_key']) $proof[] = $this->stored($row, (string)$version['file_original_name'], $version['file_storage_key'], $base['link'], null, $version['file_sha256']);
        return $proof;
    }

    /** Approved originals behind the checks the platform runs on its own records. */
    private function records(array $row, int $program): array
    {
        if ($row['kind_detail'] === 'course_specs') {
            return array_map(fn(array $file): array => $this->stored($row, $file['course_code'] . ' ' . $file['course_title'] . '.' . pathinfo((string)$file['file_name'], PATHINFO_EXTENSION), (string)$file['file_path'], '/download_file.php?type=course_specification&id=' . (int)$file['id'], null), $this->repo->courseSpecificationFiles($program));
        }
        if ($row['kind_detail'] === 'program_manual' && $row['state'] === 'complete' && ($manual = $this->repo->approvedManual($program)) !== null) {
            return [$this->stored($row, (string)$manual['source_original_name'], $manual['source_storage_key'], '/program-manuals/' . (int)$manual['id'], null, $manual['source_sha256'])];
        }
        return [];
    }

    private function stored(array $row, string $name, string $key, ?string $link, ?string $problem, ?string $hash = null): array
    {
        $proof = ['title' => $name, 'link' => $link, 'problem' => $problem];
        if ($problem !== null) return $proof;
        try {
            $path = storagePath($key);
        } catch (InvalidArgumentException) {
            $path = '';
        }
        // A missing or altered file must be found before the visit and not during it.
        if ($key === '' || !is_file($path) || ($hash !== null && $hash !== '' && !hash_equals(strtolower($hash), (string)hash_file('sha256', $path)))) return ['problem' => 'lost'] + $proof;
        return $proof + ['entry' => $this->place($row, $path, VisitFileRules::safeName($name)), 'size' => (int)filesize($path), 'path' => $path];
    }

    private function place(array $row, string $source, string $name): string
    {
        if (isset($this->places[$source])) return $this->places[$source];
        $folder = VisitFileRules::safeName($row['standard_code']) . '/' . VisitFileRules::safeName($row['substandard_code']);
        $number = $this->numbers[$folder] = ($this->numbers[$folder] ?? 0) + 1;
        return $this->places[$source] = $folder . '/' . sprintf('%02d', $number) . ' - ' . $name;
    }
}
