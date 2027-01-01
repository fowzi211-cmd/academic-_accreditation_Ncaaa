<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';
require_once dirname(__DIR__, 2) . '/storage.php';
require_once dirname(__DIR__, 2) . '/log_activity.php';

use PDO;
use QualitySystem\Domain\DailyWork\DailyWork;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\AnnualCycleReport;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\VisitFilePackage;
use QualitySystem\Services\VisitFileService;
use QualitySystem\Support\Translator;

/** The file handed to an accreditation visit: checked proof of every criterion. It only reads. */
final class VisitFileController
{
    private const HOME = '/visit-file';

    private readonly RequirementRepository $requirements;
    private readonly VisitFileService $service;
    private readonly VisitFilePackage $package;
    private readonly Translator $t;
    private readonly string $role;
    private array $programs = [];
    private int $program = 0;
    private array $cycles = [];
    private ?array $cycle = null;

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
        $this->t = Translator::fromRequest();
        $this->role = (string)($_SESSION['role'] ?? '');
        $this->requirements = new RequirementRepository($pdo);
        $this->service = new VisitFileService($pdo, $this->t, $this->role, (int)($_SESSION['user_id'] ?? 0));
        $this->package = new VisitFilePackage($this->t);
    }

    public function dispatch(string $path, string $method): void
    {
        if (!PermissionMatrix::allows($this->role, 'requirements', 'view_all')) $this->abort(403, 'error_forbidden');
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            $this->abort(405, 'error_forbidden');
        }
        $this->selectPeriod($_GET);
        if ($path === self::HOME) { $this->index(); return; }
        if (!in_array($path, [self::HOME . '/index', self::HOME . '/download'], true)) $this->abort(404, 'error_visit_missing');
        if ($this->cycle === null) $this->abort(422, 'error_no_cycle');
        $rows = $this->service->collect($this->program, $this->cycle);
        if (!$rows) $this->abort(422, 'visit_empty');
        if ($path === self::HOME . '/index') $this->sendWord($this->indexWord($rows));
        $this->download($rows);
    }

    private function index(array $problems = []): void
    {
        $rows = $this->cycle !== null ? $this->service->collect($this->program, $this->cycle) : [];
        $sections = $this->cycle !== null ? $this->service->selfStudy($this->cycle) : [];
        $this->render('index', ['rows' => $rows, 'included' => VisitFileService::included($rows), 'sections' => $sections, 'problems' => $problems]);
    }

    private function indexWord(array $rows): string
    {
        $tables = [];
        $figures = (new AnnualCycleReport($this->pdo, $this->t))->tables($this->program, $this->cycle);
        foreach (['kpis', 'courses'] as $key) if (isset($figures[$key])) $tables[$this->t->get('report_' . $key)] = $figures[$key];
        return $this->package->index($this->programRow(), $this->cycle, $rows, $this->requirements->institution(), $tables);
    }

    private function download(array $rows): void
    {
        set_time_limit(0);
        // A cancelled download must still reach the removal of the temporary file.
        ignore_user_abort(true);
        $institution = $this->requirements->institution();
        $extra = ['visit-index.docx' => $this->indexWord($rows)];
        $approved = array_values(array_filter($this->service->selfStudy($this->cycle), static fn(array $section): bool => $section['status'] === 'Approved'));
        if ($approved) $extra['self-study.docx'] = $this->package->selfStudy($this->programRow(), $this->cycle, $approved, $institution);
        // Other pages of the same user stay usable while a large file is prepared and sent.
        session_write_close();
        try {
            $file = $this->package->zip($this->programRow(), $this->cycle, $rows, $institution, $extra);
        } catch (DocumentValidationException $error) {
            http_response_code(507);
            $this->index($error->problems);
            return;
        }
        register_shutdown_function(static function () use ($file): void { if (is_file($file)) unlink($file); });
        logActivity($this->pdo, 'Export', 'Visit File', $this->program, 'Downloaded the visit file ' . $this->cycle['label']);
        while (ob_get_level() > 0) ob_end_clean();
        $this->headers('application/zip', 'zip', (int)filesize($file));
        $stream = fopen($file, 'rb');
        while ($stream !== false && !feof($stream) && !connection_aborted()) {
            echo fread($stream, 1024 * 1024);
            flush();
        }
        if ($stream !== false) fclose($stream);
        exit;
    }

    private function sendWord(string $bytes): never
    {
        $this->headers('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx', strlen($bytes));
        echo $bytes;
        exit;
    }

    private function headers(string $mime, string $extension, int $length): void
    {
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="visit-file-' . date('Y-m-d') . '.' . $extension . '"');
        header('Content-Length: ' . $length);
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
    }

    private function selectPeriod(array $asked): void
    {
        $this->programs = $this->requirements->programs($this->role, (int)($_SESSION['user_id'] ?? 0));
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

    private function programRow(): array
    {
        return array_values(array_filter($this->programs, fn(array $p): bool => (int)$p['id'] === $this->program))[0];
    }

    private function render(string $template, array $data): void
    {
        $query = '?' . http_build_query(['program' => $this->program] + ($this->cycle !== null ? ['cycle' => $this->cycle['id']] : []));
        $data += ['tr' => $this->t, 'homePath' => self::HOME, 'programs' => $this->programs, 'program' => $this->program, 'cycles' => $this->cycles, 'cycle' => $this->cycle, 'query' => $query, 'canPlan' => PermissionMatrix::allows($this->role, 'requirements', 'plan')];
        extract($data, EXTR_SKIP);
        require $this->root . '/templates/visit_file/' . $template . '.php';
    }

    private function abort(int $status, string $message): never
    {
        http_response_code($status);
        $this->render('message', ['message' => $message]);
        exit;
    }
}
