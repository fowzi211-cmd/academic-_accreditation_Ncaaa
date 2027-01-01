<?php
declare(strict_types=1);
namespace QualitySystem\Http;
final class CompatibilityRouter
{
    private const ASSET_TYPES = ['css' => 'text/css; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2'];
    /** Addresses of the earlier committee pages, kept so that saved links still open. */
    private const MOVED = '#^/(?:committees|committee_(?:profile|meeting_profile|recommendation_followup_task|recommendations_dashboard|tasks_dashboard)|consultancy_(?:committee|attendance|attendance_approval)|(?:create|edit|delete)_committee(?:_meeting|_recommendation)?|manage_committee_(?:members|meeting_attendance)|export_committee_(?:recommendations|tasks)_csv)\.php$#D';
    public function __construct(private readonly string $projectRoot) {}
    public function dispatch(string $requestUri): void
    {
        // Until an older page is chosen below, no page file is running: the server may name index.php here.
        $_SERVER['SCRIPT_FILENAME'] = $this->projectRoot . DIRECTORY_SEPARATOR . 'router.php';
        $path = rawurldecode((string)parse_url($requestUri, PHP_URL_PATH));
        if ($path === '/') $path = '/login.php';
        if ($path === '/router.php') { http_response_code(404); exit('Not found.'); }
        if ($path === '/setup') {
            require_once $this->projectRoot . '/security.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\SetupController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/portal' || str_starts_with($path, '/portal/')) {
            require_once $this->projectRoot . '/security.php';
            // Only the list itself is open to visitors without an account.
            if ($path !== '/portal') {
                require_once $this->projectRoot . '/auth_check.php';
                require_once $this->projectRoot . '/role_check.php';
            }
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\PortalController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        // Moyasar calls this address itself, so it must come before the check of form tokens.
        if (preg_match(\QualitySystem\Controllers\PaymentNoticeController::ADDRESS, $path)) {
            require_once $this->projectRoot . '/vendor/autoload.php';
            \QualitySystem\Support\AppLogger::install();
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\PaymentNoticeController($conn))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if (str_starts_with($path, '/pay/')) {
            require_once $this->projectRoot . '/security.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\PaymentRequestController($conn, $this->projectRoot))->visitor($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/payments' || str_starts_with($path, '/payments/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\PaymentRequestController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/payment-settings' || str_starts_with($path, '/payment-settings/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\PaymentSettingsController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/email-alerts' || $path === '/email-settings' || str_starts_with($path, '/email-settings/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\MailController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/tasks' || str_starts_with($path, '/tasks/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            if (!preg_match('#/(?:download|source|pdf|export)#', $path)) \QualitySystem\Support\PageTranslation::start();
            (new \QualitySystem\Controllers\TaskController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/program-specifications' || str_starts_with($path, '/program-specifications/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            if (!preg_match('#/(?:download|source|pdf|export)#', $path)) \QualitySystem\Support\PageTranslation::start();
            (new \QualitySystem\Controllers\ProgramSpecificationController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
            return;
        }
        if ($path === '/program-manuals' || str_starts_with($path, '/program-manuals/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            if (!preg_match('#/(?:download|source|pdf|export)#', $path)) \QualitySystem\Support\PageTranslation::start();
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
        if (preg_match(self::MOVED, $path)) {
            $id = is_string($_GET['id'] ?? null) && ctype_digit($_GET['id']) ? '/' . (int)$_GET['id'] : '';
            header('Location: ' . match ($path) {
                '/committee_profile.php' => '/committees' . $id,
                '/committee_meeting_profile.php' => $id !== '' ? '/committees/meetings' . $id : '/committees',
                '/committee_recommendations_dashboard.php', '/committee_tasks_dashboard.php' => '/committees/items',
                default => '/committees',
            }, true, 302);
            return;
        }
        if ($path === '/committees' || str_starts_with($path, '/committees/')) {
            require_once $this->projectRoot . '/auth_check.php';
            require_once $this->projectRoot . '/role_check.php';
            require_once $this->projectRoot . '/db.php';
            (new \QualitySystem\Controllers\CommitteeController($conn, $this->projectRoot))->dispatch($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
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
            if (!preg_match('#/(?:download|source|pdf|export)#', $path)) \QualitySystem\Support\PageTranslation::start();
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
