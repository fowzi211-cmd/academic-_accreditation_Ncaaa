<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';
require_once dirname(__DIR__, 2) . '/storage.php';

use PDO;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Repositories\ActivityRepository;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\RequirementGapReport;
use QualitySystem\Services\RequirementService;
use QualitySystem\Support\Translator;
use RuntimeException;

final class RequirementController
{
    private readonly RequirementRepository $repo;
    private readonly RequirementService $service;
    private readonly Translator $t;
    private readonly string $role;
    private readonly int $userId;
    private array $programs = [];
    private int $program = 0;
    private array $cycles = [];
    private ?array $cycle = null;

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
        $this->role = (string)($_SESSION['role'] ?? '');
        $this->userId = (int)($_SESSION['user_id'] ?? 0);
        $this->t = Translator::fromRequest();
        $this->repo = new RequirementRepository($pdo);
        $this->service = new RequirementService($pdo, $this->repo, $this->role, $this->userId, (string)($_SESSION['full_name'] ?? ''));
    }

    public function dispatch(string $path, string $method): void
    {
        if (!$this->can('view')) $this->abort(403, 'error_forbidden');
        $this->choosePeriod();
        $post = $method === 'POST';
        try {
            if ($path === '/requirements') { $this->index(); return; }
            if ($path === '/requirements/export') $this->export();
            if ($path === '/requirements/setup') { $this->setup(); return; }
            if (preg_match('#^/requirements/setup/(cycle|responsibilities|suggestions)$#D', $path, $match)) { $this->saveSetup($match[1], $post); return; }
            if ($path === '/requirements/new') { $this->definition(null, $post); return; }
            if (!preg_match('#^/requirements/([1-9]\d{0,9})(?:/(definition|file|link|unlink|review|settings))?$#D', $path, $match)) $this->abort(404, 'error_requirement_missing');
            $id = (int)$match[1];
            $action = $match[2] ?? '';
            if ($action === 'definition') { $this->definition($id, $post); return; }
            if ($action === '') { $this->show($id); return; }
            $this->mustPost($post);
            $row = $this->row($id);
            $text = static fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
            try {
                match ($action) {
                    'file' => $this->service->addFile($row, $this->program, $this->cycle, $text('title'), $_FILES['evidence_file'] ?? []),
                    'link' => $this->service->addLink($row, $this->program, $this->cycle, $text('target')),
                    'unlink' => $this->service->removeLink($row, $this->program, $this->cycle, (int)$text('link_id')),
                    'review' => $this->service->review($row, $this->program, $this->cycle, $text('decision'), $text('note')),
                    'settings' => $this->service->settings($row, $this->program, $this->cycle, $_POST),
                };
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $this->show($id, $error->problems);
                return;
            }
            $this->redirect("/requirements/$id" . $this->query());
        } catch (RuntimeException $error) {
            $code = (int)$error->getCode();
            if ($error instanceof DocumentValidationException || !in_array($code, [403, 404, 422], true)) throw $error;
            $this->abort($code, match ($code) { 403 => 'error_forbidden', 404 => 'error_requirement_missing', default => 'error_stale_action' });
        }
    }

    /** Program and cycle come from the address or form, then from the session, then default to the newest. */
    private function choosePeriod(): void
    {
        $this->programs = $this->repo->programs($this->role, $this->userId);
        $allowed = array_map('intval', array_column($this->programs, 'id'));
        $asked = $_POST['program'] ?? $_GET['program'] ?? null;
        if ($asked !== null && !in_array((int)$asked, $allowed, true)) $this->abort(404, 'error_no_program');
        $this->program = (int)($asked ?? $_SESSION['requirements_program'] ?? 0);
        if (!in_array($this->program, $allowed, true)) $this->program = $allowed[0] ?? 0;
        if ($this->program === 0) $this->abort(404, 'error_no_program');
        $_SESSION['requirements_program'] = $this->program;
        $this->cycles = $this->repo->cycles($this->program);
        $this->cycle = $this->cycles[0] ?? null;
        $askedCycle = $_POST['cycle'] ?? $_GET['cycle'] ?? null;
        foreach ($this->cycles as $cycle) if (is_string($askedCycle) && (int)$askedCycle === (int)$cycle['id']) $this->cycle = $cycle;
    }

    private function board(): array
    {
        $rows = $this->repo->board($this->program, $this->cycle);
        return $this->can('view_all') ? $rows : array_values(array_filter($rows, fn(array $row): bool => $row['owner_id'] === $this->userId));
    }

    private function index(): void
    {
        $filters = [];
        foreach (['state', 'standard', 'mine'] as $key) $filters[$key] = is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
        $rows = $this->board();
        $shown = array_filter($rows, fn(array $row): bool => match ($filters['state']) {
                '' => true, 'late' => $row['late'], 'unassigned' => $row['owner_name'] === null && $row['state'] !== 'not_applicable',
                'gaps' => !in_array($row['state'], RequirementRules::CLOSED, true), default => $row['state'] === $filters['state'],
            } && ($filters['standard'] === '' || $filters['standard'] === (string)$row['standard_id']) && ($filters['mine'] !== '1' || $row['owner_id'] === $this->userId));
        $this->render('index', ['rows' => $rows, 'shown' => $shown, 'filters' => $filters]);
    }

    private function row(int $id): array
    {
        $row = $this->repo->board($this->program, $this->cycle, $id)[0] ?? null;
        if ($row === null || (!$this->can('view_all') && $row['owner_id'] !== $this->userId)) $this->abort(404, 'error_requirement_missing');
        return $row;
    }

    private function show(int $id, array $problems = []): void
    {
        $row = $this->row($id);
        $contribute = RequirementService::mayContribute($this->role, $this->userId, $row);
        $files = [];
        foreach ($row['links'] as $link) if ($link['evidence_item_id'] !== null) $files[(int)$link['id']] = $this->repo->files((int)$link['evidence_item_id']);
        $period = $row['frequency'] === 'annual' && $this->cycle !== null ? [$this->cycle['starts_on'], $this->cycle['ends_on']] : null;
        $activities = $contribute ? array_filter((new ActivityRepository($this->pdo))->all($this->program, $period, null, ['criterion' => (int)$row['substandard_id']]), static fn(array $a): bool => $a['state'] === 'new') : [];
        $documents = $contribute && $row['kind'] === 'doc' ? array_filter((new GovernedDocumentRepository($this->pdo))->all($this->role, $this->userId), fn(array $d): bool => $d['status'] === 'Active' && ($d['program_specification_id'] === null || (int)$d['program_specification_id'] === $this->program)) : [];
        $this->render('view', ['row' => $row, 'files' => $files, 'activities' => $activities, 'problems' => $problems, 'canContribute' => $contribute, 'documents' => $documents, 'evidence' => $contribute ? $this->repo->evidenceChoices() : [],
            'users' => $this->can('plan') ? $this->repo->users() : [], 'canReview' => $this->can('review'), 'ownEvidence' => RequirementService::isOwnProof($this->userId, $row), 'input' => $problems ? $_POST : []]);
    }

    private function setup(array $problems = [], ?string $notice = null): void
    {
        if (!$this->can('plan')) $this->abort(403, 'error_forbidden');
        $this->render('setup', ['problems' => $problems, 'notice' => $notice, 'users' => $this->repo->users(), 'responsible' => $this->repo->responsibilities($this->program), 'suggestions' => count($this->repo->missingSuggestions()), 'input' => $problems ? $_POST : [], 'loaded' => count($this->repo->board($this->program, $this->cycle))]);
    }

    private function saveSetup(string $part, bool $post): void
    {
        $this->mustPost($post);
        try {
            match ($part) {
                'cycle' => $this->service->saveCycle($this->program, $_POST),
                'responsibilities' => $this->service->saveResponsibilities($this->program, $_POST),
                'suggestions' => $this->service->loadSuggestions(),
            };
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $this->setup($error->problems);
            return;
        }
        $this->redirect('/requirements/setup?program=' . $this->program . '&saved=' . $part);
    }

    private function definition(?int $id, bool $post): void
    {
        if (!$this->can('catalogue')) $this->abort(403, 'error_forbidden');
        $existing = $id !== null ? ($this->repo->find($id) ?? $this->abort(404, 'error_requirement_missing')) : null;
        $problems = [];
        if ($post) {
            try {
                $saved = $this->service->saveDefinition($existing, $_POST);
                $this->redirect("/requirements/$saved" . $this->query());
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $this->render('definition', ['existing' => $existing, 'values' => array_merge($existing ?? ['kind' => 'file', 'frequency' => 'annual', 'due_phase' => 'end', 'is_active' => 1], $post ? $_POST : []), 'criteria' => $this->repo->criteria(), 'problems' => $problems]);
    }

    private function export(): never
    {
        $program = array_values(array_filter($this->programs, fn(array $p): bool => (int)$p['id'] === $this->program))[0];
        $bytes = (new RequirementGapReport($this->t))->build($program, $this->cycle, $this->board(), $this->repo->institution());
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="accreditation-gaps-' . date('Y-m-d') . '.docx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    private function query(): string
    {
        return '?' . http_build_query(['program' => $this->program] + ($this->cycle !== null ? ['cycle' => $this->cycle['id']] : []));
    }

    private function can(string $permission): bool
    {
        return PermissionMatrix::allows($this->role, 'requirements', $permission);
    }

    private function mustPost(bool $post): void
    {
        if ($post) return;
        header('Allow: POST');
        $this->abort(405, 'error_forbidden');
    }

    private function redirect(string $target): never
    {
        header('Location: ' . $target, true, 303);
        exit;
    }

    private function render(string $template, array $data): void
    {
        $data += ['tr' => $this->t, 'homePath' => '/requirements', 'programs' => $this->programs, 'program' => $this->program, 'cycles' => $this->cycles, 'cycle' => $this->cycle, 'query' => $this->query(), 'canPlan' => $this->can('plan'), 'canCatalogue' => $this->can('catalogue')];
        extract($data, EXTR_SKIP);
        require $this->root . '/templates/requirements/' . $template . '.php';
    }

    private function abort(int $status, string $message): never
    {
        http_response_code($status);
        $this->render('message', ['message' => $message]);
        exit;
    }
}
