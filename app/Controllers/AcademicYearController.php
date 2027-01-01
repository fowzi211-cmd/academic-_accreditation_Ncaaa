<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';

use PDO;
use QualitySystem\Domain\AcademicYear\AcademicYearRules;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Services\AcademicYearService;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Support\Translator;
use RuntimeException;

final class AcademicYearController
{
    private const HOME = '/academic-years';

    private readonly RequirementRepository $repo;
    private readonly AcademicYearService $service;
    private readonly Translator $t;
    private readonly string $role;
    private array $programs = [];
    private int $program = 0;

    public function __construct(PDO $pdo, private readonly string $root)
    {
        $this->role = (string)($_SESSION['role'] ?? '');
        $this->t = Translator::fromRequest();
        $this->repo = new RequirementRepository($pdo);
        $this->service = new AcademicYearService($pdo, $this->repo, $this->role);
    }

    public function dispatch(string $path, string $method): void
    {
        if (!AcademicYearService::mayManage($this->role)) $this->abort(403, 'error_forbidden');
        if (!preg_match('#^/academic-years(?:/([1-9]\d{0,9})/(edit|delete))?$#D', $path, $match)) $this->abort(404, 'error_year_missing');
        $this->chooseProgram();
        $id = (int)($match[1] ?? 0);
        $action = $match[2] ?? '';
        try {
            if ($method !== 'POST') {
                if ($action === 'delete') { header('Allow: POST'); $this->abort(405, 'error_forbidden'); }
                $this->page($id);
                return;
            }
            try {
                $done = match ($action) {
                    'edit' => $this->service->change($this->program, $id, $_POST) ?? 'changed',
                    'delete' => $this->service->delete($this->program, $id) ?? 'deleted',
                    default => 'added&count=' . $this->service->add($this->program, $_POST, !empty($_POST['all_programs']) ? $this->programIds() : []),
                };
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $this->page($action === 'edit' ? $id : 0, $error->problems, $action !== 'delete');
                return;
            }
            header('Location: ' . self::HOME . '?program=' . $this->program . '&saved=' . $done, true, 303);
            exit;
        } catch (RuntimeException $error) {
            $code = (int)$error->getCode();
            if ($error instanceof DocumentValidationException || !in_array($code, [403, 404], true)) throw $error;
            $this->abort($code, $code === 403 ? 'error_forbidden' : 'error_year_missing');
        }
    }

    private function page(int $editing, array $problems = [], bool $keepInput = false): void
    {
        $today = date('Y-m-d');
        $years = array_map(fn(array $year): array => $year + ['state' => AcademicYearRules::state($year, $today), 'used' => $this->service->inUse($this->program, $year)], $this->repo->cycles($this->program));
        $edited = null;
        foreach ($years as $year) if ((int)$year['id'] === $editing) $edited = $year;
        if ($editing !== 0 && $edited === null) $this->abort(404, 'error_year_missing');
        $this->render('index', ['years' => $years, 'edited' => $edited, 'problems' => $problems, 'input' => $keepInput ? $_POST : ($edited ?? AcademicYearRules::next($years))]);
    }

    private function chooseProgram(): void
    {
        $this->programs = $this->repo->programs($this->role, (int)($_SESSION['user_id'] ?? 0));
        $asked = $_POST['program'] ?? $_GET['program'] ?? null;
        if ($asked !== null && !in_array((int)$asked, $this->programIds(), true)) $this->abort(404, 'error_no_program');
        $this->program = (int)($asked ?? $_SESSION['requirements_program'] ?? 0);
        if (!in_array($this->program, $this->programIds(), true)) $this->program = $this->programIds()[0] ?? 0;
        if ($this->program === 0) $this->abort(404, 'error_no_program');
        $_SESSION['requirements_program'] = $this->program;
    }

    /** @return list<int> */
    private function programIds(): array
    {
        return array_map('intval', array_column($this->programs, 'id'));
    }

    private function render(string $template, array $data): void
    {
        $data += ['tr' => $this->t, 'homePath' => self::HOME, 'programs' => $this->programs, 'program' => $this->program];
        extract($data, EXTR_SKIP);
        require $this->root . '/templates/academic_years/' . $template . '.php';
    }

    private function abort(int $status, string $message): never
    {
        http_response_code($status);
        $this->render('message', ['message' => $message]);
        exit;
    }
}
