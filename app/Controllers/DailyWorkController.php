<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';

use PDO;
use QualitySystem\Repositories\ActivityRepository;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\AcademicYearService;
use QualitySystem\Services\ActivityService;
use QualitySystem\Services\DailyWorkService;
use QualitySystem\Support\Translator;

final class DailyWorkController
{
    public function __construct(private readonly PDO $pdo, private readonly string $root) {}

    public function dispatch(string $path, string $method): void
    {
        $role = (string)($_SESSION['role'] ?? '');
        if (!PermissionMatrix::allows($role, 'daily_work', 'view')) {
            http_response_code(403);
            exit('Forbidden');
        }
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            http_response_code(405);
            header('Allow: GET');
            exit;
        }
        $tr = Translator::fromRequest();
        $service = new DailyWorkService($this->pdo, $role, (int)($_SESSION['user_id'] ?? 0), $tr->language);
        if ($path === '/today/count') {
            header('Content-Type: application/json');
            header('Cache-Control: no-store');
            echo json_encode(['urgent' => $service->urgentCount()]);
            return;
        }
        if ($path !== '/today') {
            http_response_code(404);
            exit('Not found');
        }
        $work = $service->mine();
        $team = PermissionMatrix::allows($role, 'daily_work', 'team') ? $service->team() : null;
        $yearGap = AcademicYearService::mayManage($role) ? $service->yearGap() : null;
        $activities = new ActivityService($this->pdo, $role, (int)($_SESSION['user_id'] ?? 0), '');
        $form = $activities->form();
        $saved = is_string($_GET['saved'] ?? null) ? (new ActivityRepository($this->pdo))->find((int)$_GET['saved']) : null;
        if ($saved !== null && !$activities->isAuthor($saved)) $saved = null;
        $homePath = '/today';
        require $this->root . '/templates/daily_work/index.php';
    }
}
