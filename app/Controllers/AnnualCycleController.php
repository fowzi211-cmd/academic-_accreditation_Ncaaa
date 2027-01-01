<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';
require_once dirname(__DIR__, 2) . '/storage.php';

use PDO;
use QualitySystem\Domain\AnnualCycle\AnnualCycleRules;
use QualitySystem\Domain\DailyWork\DailyWork;
use QualitySystem\Repositories\AnnualCycleRepository;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Services\AnnualCycleReport;
use QualitySystem\Services\AnnualCycleService;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Support\Translator;
use RuntimeException;

final class AnnualCycleController
{
    private const HOME = '/annual-cycle';

    private readonly AnnualCycleRepository $repo;
    private readonly RequirementRepository $requirements;
    private readonly AnnualCycleService $service;
    private readonly AnnualCycleReport $report;
    private readonly Translator $t;
    private array $programs = [];
    private int $program = 0;
    private array $cycles = [];
    private ?array $cycle = null;

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
        $this->t = Translator::fromRequest();
        $this->repo = new AnnualCycleRepository($pdo);
        $this->requirements = new RequirementRepository($pdo);
        $this->service = new AnnualCycleService($pdo, (string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['full_name'] ?? ''));
        $this->report = new AnnualCycleReport($pdo, $this->t);
    }

    public function dispatch(string $path, string $method): void
    {
        if (!$this->service->can('view')) $this->abort(403, 'error_forbidden');
        $post = $method === 'POST';
        try {
            if (preg_match('#^/annual-cycle/actions/([1-9]\d{0,9})(?:/(edit|progress|finish|verify|return|cancel|files)(?:/([1-9]\d{0,9}))?)?$#D', $path, $match)) {
                $this->action((int)$match[1], $match[2] ?? '', (int)($match[3] ?? 0), $post);
                return;
            }
            $this->selectPeriod($post ? $_POST : $_GET);
            if ($path === self::HOME) { $this->index(); return; }
            if ($this->cycle === null) $this->abort(422, 'error_no_cycle');
            match ($path) {
                self::HOME . '/plan/export' => $this->sendWord('improvement-plan', $this->planWord()),
                self::HOME . '/plan/proof' => $this->attempt($post, fn() => $this->service->savePlan($this->program, $this->cycle, $this->planWord()), 'saved=plan'),
                self::HOME . '/carry' => $this->attempt($post, fn() => $this->service->carry($this->program, $this->cycle), 'saved=carried'),
                self::HOME . '/actions/new' => $this->create($post),
                self::HOME . '/report' => $post ? $this->saveReport(fn() => $this->service->saveReport($this->program, $this->cycle, $_POST)) : $this->showReport(),
                self::HOME . '/report/approve' => $this->mustPost($post) ?? $this->saveReport(fn() => $this->service->approveReport($this->program, $this->cycle, $_POST, fn(array $report): string => $this->reportWord($report))),
                self::HOME . '/report/reopen' => $this->mustPost($post) ?? $this->saveReport(fn() => $this->service->reopenReport($this->program, $this->cycle)),
                self::HOME . '/report/export' => $this->exportReport(),
                default => $this->abort(404, 'error_action_missing'),
            };
        } catch (RuntimeException $error) {
            $code = (int)$error->getCode();
            if ($error instanceof DocumentValidationException || !in_array($code, [403, 404], true)) throw $error;
            $this->abort($code, $code === 403 ? 'error_forbidden' : 'error_action_missing');
        }
    }

    private function index(array $problems = []): void
    {
        $data = ['steps' => [], 'actions' => [], 'suggestions' => [], 'carry' => 0, 'previous' => null, 'report' => null, 'canSavePlan' => false, 'unassigned' => 0, 'problems' => $problems];
        if ($this->cycle !== null) {
            $board = $this->requirements->board($this->program, $this->cycle);
            $actions = $this->repo->actions((int)$this->cycle['id']);
            $plan = $this->service->can('plan');
            $data['steps'] = AnnualCycleRules::steps($board);
            $data['unassigned'] = count(array_filter($board, static fn(array $row): bool => $row['owner_name'] === null && $row['state'] !== 'not_applicable'));
            $data['actions'] = array_values(array_filter($actions, fn(array $action): bool => $this->service->maySee($action)));
            $data['report'] = $this->repo->report($this->program, (int)$this->cycle['id']);
            $data['previous'] = $previous = AnnualCycleRules::previous($this->cycles, $this->cycle);
            if ($plan) {
                $data['canSavePlan'] = $actions !== [] && $this->service->planNeedsProof($this->program, $this->cycle);
                $data['suggestions'] = $this->suggestions();
                $data['carry'] = $previous !== null ? count(array_keys(array_column($this->repo->actions((int)$previous['id']), 'state'), 'Open', true)) : 0;
            }
        }
        $this->render('index', $data);
    }

    private function create(bool $post): void
    {
        if (!$this->service->can('plan')) $this->abort(403, 'error_forbidden');
        $problems = [];
        if ($post) {
            try {
                $this->redirect(self::HOME . '/actions/' . $this->service->create($this->program, $this->cycle, $_POST));
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $input = $_POST;
        if (!$post && is_string($_GET['from'] ?? null)) foreach (array_filter([$this->cycle, AnnualCycleRules::previous($this->cycles, $this->cycle)]) as $year) $input = $input ?: $this->service->prefill($this->program, $year, $_GET['from']);
        $this->form(null, $input + ['due_date' => $this->cycle['ends_on']], $problems);
    }

    private function form(?array $action, array $input, array $problems): void
    {
        $this->render('form', ['action' => $action, 'input' => $input, 'problems' => $problems, 'owners' => $this->service->owners($this->program), 'criteria' => $this->requirements->criteria()]);
    }

    private function action(int $id, string $step, int $file, bool $post): void
    {
        $action = $this->find($id);
        // The page belongs to the program and year of the action, whatever was chosen before.
        $this->selectPeriod(['program' => (string)$action['program_specification_id'], 'cycle' => (string)$action['cycle_id']]);
        if ($step === 'files') $this->download($id, $file);
        if ($file !== 0) $this->abort(404, 'error_action_missing');
        if ($step === '') { $this->showAction($action); return; }
        if ($step === 'edit' && !$post) {
            if (!$this->service->can('plan')) $this->abort(403, 'error_forbidden');
            if ($action['state'] !== 'Open') $this->abort(422, 'error_action_state');
            $this->form($action, $action, []);
            return;
        }
        $this->mustPost($post);
        $note = is_string($_POST['note'] ?? null) ? $_POST['note'] : '';
        $upload = is_array($_FILES['file'] ?? null) && !is_array($_FILES['file']['name'] ?? null) ? $_FILES['file'] : [];
        try {
            match ($step) {
                'edit' => $this->service->change($id, $_POST),
                'progress', 'finish' => $this->service->progress($action, $_POST, $upload, $step === 'finish'),
                'verify', 'return' => $this->service->verify($action, $step === 'verify', $note),
                'cancel' => $this->service->cancel($action, $note),
            };
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $step === 'edit' ? $this->form($action, $_POST, $error->problems) : $this->showAction($this->find($id), $error->problems, $step);
            return;
        }
        $this->redirect(self::HOME . "/actions/$id");
    }

    private function showAction(array $action, array $problems = [], string $failed = ''): void
    {
        $id = (int)$action['id'];
        $this->render('action', ['action' => $action, 'updates' => $this->repo->updates($id), 'next' => $this->repo->carriedTo($id), 'canWork' => $this->service->mayWork($action), 'canVerify' => $this->service->mayVerify($action), 'mayVerifyRole' => $this->service->can('verify'), 'problems' => $problems, 'failed' => $failed, 'input' => $problems ? $_POST : []]);
    }

    private function showReport(array $problems = []): void
    {
        [$report, $bodies] = $this->reportFor();
        $write = $this->service->can('plan') && ($report['status'] ?? 'Draft') === 'Draft';
        $this->render('report', [
            'report' => $report, 'bodies' => $problems && is_array($_POST['sections'] ?? null) ? array_filter($_POST['sections'], 'is_string') + $bodies : $bodies, 'tables' => $this->report->tables($this->program, $this->cycle), 'write' => $write,
            'unwritten' => AnnualCycleRules::unwritten($bodies), 'canApprove' => $this->service->can('approve'), 'problems' => $problems, 'input' => $problems ? $_POST : [],
            'meetings' => $write && $this->service->can('approve') ? array_values(array_filter((new GovernedDocumentRepository($this->pdo))->meetings(), fn(array $m): bool => $m['meeting_date'] >= $this->cycle['starts_on'])) : [],
        ]);
    }

    /** The report and its text. A draft is only for those who follow the whole program. */
    private function reportFor(): array
    {
        $report = $this->repo->report($this->program, (int)$this->cycle['id']);
        if (($report['status'] ?? 'Draft') === 'Draft' && !$this->service->can('view_all')) $this->abort(404, 'error_report_missing');
        return [$report, $report !== null ? $this->repo->sections((int)$report['id']) : []];
    }

    private function saveReport(callable $work): void
    {
        try {
            $work();
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $this->showReport($error->problems);
            return;
        }
        $this->redirect(self::HOME . '/report' . $this->query() . '&saved=1');
    }

    private function exportReport(): never
    {
        [$report] = $this->reportFor();
        // What the committee approved is the kept file, not figures that changed afterwards.
        if (($report['status'] ?? '') === 'Approved' && $report['evidence_item_id'] !== null) {
            $files = $this->requirements->files((int)$report['evidence_item_id']);
            $first = $files ? $this->repo->evidenceFile((int)end($files)['id']) : null;
            if ($first !== null && is_file(storagePath($first['file_path']))) $this->sendWord('annual-report', (string)file_get_contents(storagePath($first['file_path'])));
        }
        $this->sendWord('annual-report', $this->reportWord($report));
    }

    private function reportWord(?array $report): string
    {
        return $this->report->report($this->programRow(), $this->cycle, $report, $report !== null ? $this->repo->sections((int)$report['id']) : [], $this->requirements->institution());
    }

    private function planWord(): string
    {
        if (!$this->service->can('view_all')) $this->abort(403, 'error_forbidden');
        return $this->report->improvementPlan($this->programRow(), $this->cycle, $this->repo->actions((int)$this->cycle['id']), $this->requirements->institution());
    }

    private function suggestions(): array
    {
        $previous = AnnualCycleRules::previous($this->cycles, $this->cycle);
        return $this->service->suggestions($this->program, $this->cycle) + ($previous !== null ? $this->service->suggestions($this->program, $previous) : []);
    }

    private function attempt(bool $post, callable $work, string $done): void
    {
        $this->mustPost($post);
        try {
            $work();
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $this->index($error->problems);
            return;
        }
        $this->redirect(self::HOME . $this->query() . '&' . $done);
    }

    private function selectPeriod(array $asked): void
    {
        $this->programs = $this->service->programs();
        $allowed = array_map('intval', array_column($this->programs, 'id'));
        if (!$allowed) $this->abort(404, 'error_no_program');
        $program = is_string($asked['program'] ?? null) ? (int)$asked['program'] : null;
        if ($program !== null && !in_array($program, $allowed, true)) $this->abort(404, 'error_no_program');
        $saved = $_SESSION['requirements_program'] ?? null;
        $this->program = $program ?? (in_array($saved, $allowed, true) ? $saved : $allowed[0]);
        $_SESSION['requirements_program'] = $this->program;
        $this->cycles = $this->requirements->cycles($this->program);
        $this->cycle = DailyWork::currentCycle($this->cycles, date('Y-m-d'));
        foreach ($this->cycles as $item) if (is_string($asked['cycle'] ?? null) && (int)$asked['cycle'] === (int)$item['id']) $this->cycle = $item;
    }

    private function find(int $id): array
    {
        $action = $this->repo->action($id);
        // The same answer for missing and hidden, so that addresses reveal nothing.
        if ($action === null || !$this->service->maySee($action)) $this->abort(404, 'error_action_missing');
        return $action;
    }

    private function download(int $id, int $update): never
    {
        foreach ($this->repo->updates($id) as $row) {
            if ((int)$row['id'] !== $update || $row['file_path'] === null) continue;
            $path = storagePath($row['file_path']);
            if (!is_file($path)) break;
            header('Content-Type: ' . detectUploadedMime($path));
            header('Content-Length: ' . filesize($path));
            header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(safeDownloadName($row['file_name'])));
            header('Cache-Control: private, no-store, max-age=0');
            readfile($path);
            exit;
        }
        $this->abort(404, 'error_action_missing');
    }

    private function sendWord(string $name, string $bytes): never
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $name . '-' . date('Y-m-d') . '.docx"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    private function programRow(): array
    {
        return array_values(array_filter($this->programs, fn(array $p): bool => (int)$p['id'] === $this->program))[0];
    }

    private function query(): string
    {
        return '?' . http_build_query(['program' => $this->program] + ($this->cycle !== null ? ['cycle' => $this->cycle['id']] : []));
    }

    private function mustPost(bool $post): null
    {
        if ($post) return null;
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
        $data += ['tr' => $this->t, 'homePath' => self::HOME, 'programs' => $this->programs, 'program' => $this->program, 'cycles' => $this->cycles, 'cycle' => $this->cycle, 'query' => $this->query(), 'canPlan' => $this->service->can('plan'), 'canSeeAll' => $this->service->can('view_all')];
        extract($data, EXTR_SKIP);
        require $this->root . '/templates/annual_cycle/' . $template . '.php';
    }

    private function abort(int $status, string $message): never
    {
        http_response_code($status);
        $this->render('message', ['message' => $message]);
        exit;
    }
}
