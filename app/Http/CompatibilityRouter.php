<?php
declare(strict_types=1);
namespace QualitySystem\Http;
final class CompatibilityRouter
{
    private const ASSET_TYPES = ['css' => 'text/css; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2'];
    public function __construct(private readonly string $projectRoot) {}
    public function dispatch(string $requestUri): void
    {
        $path = rawurldecode((string)parse_url($requestUri, PHP_URL_PATH));
        if ($path === '/') $path = '/login.php';
        if ($path === '/router.php') { http_response_code(404); exit('Not found.'); }
        if ($path === '/tasks' || str_starts_with($path, '/tasks/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\TaskController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/program-specifications' || str_starts_with($path, '/program-specifications/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\ProgramSpecificationController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/program-manuals' || str_starts_with($path, '/program-manuals/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\ProgramManualController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/today' || str_starts_with($path, '/today/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\DailyWorkController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/activities' || str_starts_with($path, '/activities/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\ActivityController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/academic-years' || str_starts_with($path, '/academic-years/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\AcademicYearController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/annual-cycle' || str_starts_with($path, '/annual-cycle/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\AnnualCycleController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/visit-file' || str_starts_with($path, '/visit-file/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\VisitFileController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/requirements' || str_starts_with($path, '/requirements/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\RequirementController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/documents' || str_starts_with($path, '/documents/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\GovernedDocumentController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/course-reports' || str_starts_with($path, '/course-reports/')) {
            require_once $this->projectRoot . '/auth_check.php';require_once $this->projectRoot . '/role_check.php';require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\CourseReportController($conn,$this->projectRoot))->dispatch($path,$_SERVER['REQUEST_METHOD']??'GET');return;
        }
        if (str_contains($path, "\0") || str_contains($path, '..') || preg_match('#^/(?:database|tests|scripts|app|vendor)(?:/|$)#i', $path)) { http_response_code(404); exit('Not found.'); }
        $target = realpath($this->projectRoot . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR));
        $root = realpath($this->projectRoot);
        if ($target === false || $root === false || !str_starts_with(strtolower($target), strtolower($root . DIRECTORY_SEPARATOR))) { http_response_code(404); exit('Not found.'); }
        $assetType = self::ASSET_TYPES[strtolower(pathinfo($target, PATHINFO_EXTENSION))] ?? null;
        if ($assetType !== null && is_file($target) && str_starts_with(strtolower($target), strtolower($root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR))) {
            header('Content-Type: ' . $assetType);
            header('Content-Length: ' . filesize($target));
            header('X-Content-Type-Options: nosniff');
            readfile($target);
            return;
        }
        if (!is_file($target) || strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== 'php') { http_response_code(404); exit('Not found.'); }
        $_SERVER['SCRIPT_FILENAME'] = $target;
        $_SERVER['SCRIPT_NAME'] = $path;
        require $target;
    }
}
