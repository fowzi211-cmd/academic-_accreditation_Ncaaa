<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';
require_once dirname(__DIR__, 2) . '/storage.php';

use PDO;
use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Domain\DailyWork\DailyWork;
use QualitySystem\Repositories\ActivityRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\ActivityReport;
use QualitySystem\Services\ActivityService;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Support\Translator;
use RuntimeException;

final class ActivityController
{
    private const SHOWN = 200;

    private readonly ActivityRepository $repo;
    private readonly RequirementRepository $requirements;
    private readonly ActivityService $service;
    private readonly Translator $t;
    private readonly string $role;
    private readonly int $userId;

    public function __construct(PDO $pdo, private readonly string $root)
    {
        $this->role = (string)($_SESSION['role'] ?? '');
        $this->userId = (int)($_SESSION['user_id'] ?? 0);
        $this->t = Translator::fromRequest();
        $this->repo = new ActivityRepository($pdo);
        $this->requirements = new RequirementRepository($pdo);
        $this->service = new ActivityService($pdo, $this->role, $this->userId, (string)($_SESSION['full_name'] ?? ''));
    }

    public function dispatch(string $path, string $method): void
    {
        if (!$this->can('view')) $this->abort(403, 'error_forbidden');
        $post = $method === 'POST';
        try {
            if ($path === '/activities') { $post ? $this->record() : $this->index(); return; }
            if ($path === '/activities/export') $this->export();
            if (preg_match('#^/activities/([1-9]\d{0,9})/files/([1-9]\d{0,9})$#D', $path, $match)) $this->download((int)$match[1], (int)$match[2]);
            if (!preg_match('#^/activities/([1-9]\d{0,9})(?:/(edit|remove-file|delete|use|decide))?$#D', $path, $match)) $this->abort(404, 'error_activity_missing');
            $id = (int)$match[1];
            $activity = $this->activity($id);
            $action = $match[2] ?? '';
            if ($action === '') { $this->show($activity); return; }
            if ($action === 'edit' && !$post) { $this->edit($activity); return; }
            if (!$post) { header('Allow: POST'); $this->abort(405, 'error_forbidden'); }
            $text = static fn(string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
            try {
                match ($action) {
                    'edit' => $this->service->change($id, $_POST, ActivityRules::fileList($_FILES['files'] ?? null)),
                    'remove-file' => $this->service->removeFile($id, (int)$text('file_id')),
                    'delete' => $this->service->delete($id),
                    'use' => $this->service->useAsProof($activity, (int)$text('requirement_id')),
                    'decide' => $this->service->decide($activity, $text('decision'), $text('note')),
                };
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $action === 'edit' ? $this->edit($activity, $error->problems) : $this->show($this->activity($id), $error->problems);
                return;
            }
            $this->redirect($action === 'delete' ? '/activities?deleted=1' : "/activities/$id");
        } catch (RuntimeException $error) {
            $code = (int)$error->getCode();
            if ($error instanceof DocumentValidationException || !in_array($code, [403, 404, 422], true)) throw $error;
            $this->abort($code, match ($code) { 403 => 'error_forbidden', 404 => 'error_activity_missing', default => 'error_stale_action' });
        }
    }

    private function record(): void
    {
        $program = is_string($_POST['program'] ?? null) ? (int)$_POST['program'] : 0;
        try {
            $id = $this->service->record($program, $_POST, ActivityRules::fileList($_FILES['files'] ?? null));
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $this->index($error->problems);
            return;
        }
        $this->redirect((($_POST['from'] ?? '') === 'today' ? '/today' : '/activities') . '?saved=' . $id);
    }

    private function index(array $problems = []): void
    {
        $period = $this->period();
        $rows = $this->visible($period);
        $filters = $period['filters'];
        $shown = array_values(array_filter($rows, static fn(array $row): bool => $filters['state'] === '' || $row['state'] === $filters['state']));
        $saved = is_string($_GET['saved'] ?? null) ? $this->repo->find((int)$_GET['saved']) : null;
        $this->render('index', $period + [
            'rows' => $rows, 'total' => count($shown), 'shown' => array_slice($shown, 0, self::SHOWN), 'problems' => $problems, 'input' => $problems ? $_POST : [],
            'form' => $this->service->form($problems ? (int)($_POST['program'] ?? 0) : $period['program']), 'from' => ($_POST['from'] ?? '') === 'today' ? 'today' : '',
            'saved' => $saved !== null && $this->service->isAuthor($saved) ? $saved : null, 'canSeeAll' => $this->can('view_all'),
            'people' => $this->can('plan') ? $this->repo->people($period['program'], date('Y-m-d', strtotime('-30 days'))) : null,
        ]);
    }

    /** Program, academic year and filters from the address. The year defaults to the one in progress; "all" shows everything. */
    private function period(): array
    {
        $programs = $this->service->programs();
        $allowed = array_map('intval', array_column($programs, 'id'));
        if (!$allowed) $this->abort(404, 'error_no_program');
        $asked = is_string($_GET['program'] ?? null) ? (int)$_GET['program'] : null;
        if ($asked !== null && !in_array($asked, $allowed, true)) $this->abort(404, 'error_no_program');
        $saved = $_SESSION['requirements_program'] ?? null;
        $program = $asked ?? (in_array($saved, $allowed, true) ? $saved : $allowed[0]);
        $_SESSION['requirements_program'] = $program;
        $cycles = $this->requirements->cycles($program);
        $cycle = DailyWork::currentCycle($cycles, date('Y-m-d'));
        // An entry just made must not be hidden because it belongs to another year.
        if (($_GET['cycle'] ?? '') === 'all' || isset($_GET['saved'])) $cycle = null;
        foreach ($cycles as $item) if (is_string($_GET['cycle'] ?? null) && (int)$_GET['cycle'] === (int)$item['id']) $cycle = $item;
        $filters = [];
        foreach (['state', 'type', 'mine'] as $key) $filters[$key] = is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
        $filters['author'] = is_string($_GET['author'] ?? null) ? (string)((int)$_GET['author'] ?: '') : '';
        return ['programs' => $programs, 'program' => $program, 'cycles' => $cycles, 'cycle' => $cycle, 'filters' => $filters];
    }

    private function visible(array $period): array
    {
        $cycle = $period['cycle'];
        $only = $this->can('view_all') ? null : ['user' => $this->userId, 'criteria' => $this->service->ownCriteria($period['program'], $cycle)];
        $filters = $period['filters'];
        return $this->repo->all($period['program'], $cycle !== null ? [$cycle['starts_on'], $cycle['ends_on']] : null, $only, ['type' => $filters['type'], 'author' => $filters['mine'] === '1' ? $this->userId : (int)$filters['author']]);
    }

    private function export(): never
    {
        $period = $this->period();
        $program = array_values(array_filter($period['programs'], static fn(array $p): bool => (int)$p['id'] === $period['program']))[0];
        $rows = array_filter($this->visible($period), static fn(array $row): bool => $period['filters']['state'] === '' || $row['state'] === $period['filters']['state']);
        $bytes = (new ActivityReport($this->t))->build($program, $period['cycle'], array_reverse($rows), $this->requirements->institution());
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="activity-log-' . date('Y-m-d') . '.docx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    private function show(array $activity, array $problems = []): void
    {
        $handle = $this->service->mayHandle($activity);
        $this->render('view', [
            'activity' => $activity, 'files' => $this->repo->files((int)$activity['id']), 'uses' => $activity['state'] === 'used' ? $this->repo->uses((int)$activity['evidence_item_id']) : [],
            'isAuthor' => $this->service->isAuthor($activity) && $this->can('create'), 'canHandle' => $handle, 'choices' => $handle ? $this->service->choices($activity) : [], 'cycle' => $this->service->cycle($activity),
            'criteria' => array_column($this->requirements->criteria(), null, 'id'), 'problems' => $problems, 'input' => $problems ? $_POST : [],
        ]);
    }

    private function edit(array $activity, array $problems = []): void
    {
        if (!$this->can('create') || !$this->service->isAuthor($activity)) $this->abort(403, 'error_forbidden');
        if ($activity['state'] === 'used') $this->abort(422, 'error_activity_used');
        $this->render('edit', ['activity' => $activity, 'criteria' => $this->requirements->criteria(), 'problems' => $problems, 'input' => $problems ? $_POST : $activity]);
    }

    private function download(int $id, int $file): never
    {
        $this->activity($id);
        foreach ($this->repo->files($id) as $row) {
            if ((int)$row['id'] !== $file) continue;
            $path = storagePath($row['file_path']);
            if (!is_file($path)) break;
            header('Content-Type: ' . detectUploadedMime($path));
            header('Content-Length: ' . filesize($path));
            header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(safeDownloadName($row['file_name'])));
            header('Cache-Control: private, no-store, max-age=0');
            readfile($path);
            exit;
        }
        $this->abort(404, 'error_activity_file_missing');
    }

    private function activity(int $id): array
    {
        $activity = $this->repo->find($id);
        // The same answer for missing and hidden, so that addresses reveal nothing.
        if ($activity === null || !$this->service->maySee($activity)) $this->abort(404, 'error_activity_missing');
        return $activity;
    }

    private function can(string $permission): bool
    {
        return PermissionMatrix::allows($this->role, 'activities', $permission);
    }

    private function redirect(string $target): never
    {
        header('Location: ' . $target, true, 303);
        exit;
    }

    private function render(string $template, array $data): void
    {
        $data += ['tr' => $this->t, 'homePath' => '/activities'];
        extract($data, EXTR_SKIP);
        require $this->root . '/templates/activities/' . $template . '.php';
    }

    private function abort(int $status, string $message): never
    {
        http_response_code($status);
        $this->render('message', ['message' => $message]);
        exit;
    }
}
