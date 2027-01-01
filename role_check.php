<?php
require_once __DIR__ . '/security.php';

// ===============================
// Require one or more allowed roles
// ===============================
function requireRole($allowedRoles) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION["user_id"])) {
        header("Location: login.php");
        exit;
    }

    if (!isset($_SESSION["role"])) {
        die("Access denied. No role assigned.");
    }

    if (!is_array($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }

    if (!\QualitySystem\Security\RolePolicy::allows((string)$_SESSION["role"], $allowedRoles)) {
        http_response_code(403);
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof PDO) {
            \QualitySystem\Security\AuditLogger::record($GLOBALS['conn'], 'authorization_denied', 'denied', basename($_SERVER['SCRIPT_NAME'] ?? 'unknown'), ['required_roles' => $allowedRoles]);
        }
        exit("Access denied. You do not have permission to access this page.");
    }
}

// ===============================
// Check exact role
// ===============================
function isRole($role) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    return isset($_SESSION["role"]) && $_SESSION["role"] === $role;
}

// ===============================
// Check whether current user has one of the allowed roles
// ===============================
function hasRole($allowedRoles) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION["role"])) {
        return false;
    }

    if (!is_array($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }

    return \QualitySystem\Security\RolePolicy::allows((string)$_SESSION["role"], $allowedRoles);
}

function requireProgramSpecificationAccess(PDO $conn, int $programSpecificationId): void {
    $role = (string)($_SESSION['role'] ?? '');
    $exists = $conn->prepare('SELECT 1 FROM program_specifications WHERE id = :program LIMIT 1');
    $exists->execute([':program' => $programSpecificationId]);
    if (!$exists->fetchColumn()) {
        header('Location: /program-specifications', true, 302);
        exit;
    }
    if (in_array($role, ['Admin', 'Quality Coordinator'], true)) return;
    $statement = $conn->prepare('SELECT 1 FROM user_program_access WHERE user_id = :user AND program_specification_id = :program LIMIT 1');
    $statement->execute([':user' => (int)($_SESSION['user_id'] ?? 0), ':program' => $programSpecificationId]);
    if (!$statement->fetchColumn()) {
        http_response_code(404);
        exit('Program specification not found.');
    }
}

function requireCourseReportAccess(PDO $conn, int $courseReportId): void {
    $role = (string)($_SESSION['role'] ?? '');
    if (in_array($role, ['Admin', 'Quality Coordinator'], true)) return;
    $statement = $conn->prepare('SELECT 1 FROM course_reports cr LEFT JOIN course_specifications cs ON cs.id=cr.course_specification_id WHERE cr.id=:report AND (cr.created_by_user_id=:creator OR cs.program_specification_id IN (SELECT program_specification_id FROM user_program_access WHERE user_id=:program_user)) LIMIT 1');
    $statement->execute([':report'=>$courseReportId,':creator'=>(int)($_SESSION['user_id']??0),':program_user'=>(int)($_SESSION['user_id']??0)]);
    if (!$statement->fetchColumn()) { http_response_code(404); exit('Course report not found.'); }
}

// ===============================
// Record-level scope for the signed-in user
// ===============================
function courseReportScopeSql(string $alias): string {
    return \QualitySystem\Security\RecordScope::courseReports((string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), $alias);
}

function courseSpecificationScopeSql(string $alias): string {
    return \QualitySystem\Security\RecordScope::courseSpecifications((string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), $alias);
}

function taskScopeSql(string $alias): string {
    return \QualitySystem\Security\RecordScope::tasks((string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), $alias);
}

function kpiResultScopeSql(string $alias): string {
    return \QualitySystem\Security\RecordScope::kpiResults((string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), $alias);
}

function requireKpiResultAccess(PDO $conn, int $kpiResultId): void {
    if (hasGlobalRecordAccess()) return;
    $statement = $conn->prepare('SELECT 1 FROM kpi_results kr WHERE kr.id = :result AND ' . kpiResultScopeSql('kr') . ' LIMIT 1');
    $statement->execute([':result' => $kpiResultId]);
    if (!$statement->fetchColumn()) { http_response_code(404); exit('KPI result not found.'); }
}

/** Programs the signed-in user may work on, newest first, as id => name. */
function accessiblePrograms(PDO $conn): array {
    $programs = [];
    foreach ((new \QualitySystem\Repositories\RequirementRepository($conn))->programs((string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0)) as $program) {
        $programs[(int)$program['id']] = trim($program['program_name'] . ' ' . $program['program_code']);
    }
    return $programs;
}

/** Names of the academic years set for these programs, so that other records use the same name. */
function academicYearNames(PDO $conn, array $programIds): array {
    if ($programIds === []) return [];
    return $conn->query('SELECT DISTINCT label FROM criterion_cycles WHERE program_specification_id IN (' . implode(',', array_map('intval', $programIds)) . ') ORDER BY label DESC')->fetchAll(PDO::FETCH_COLUMN);
}

function hasGlobalRecordAccess(): bool {
    return \QualitySystem\Security\RecordScope::isGlobal((string)($_SESSION['role'] ?? ''));
}

function requireCourseSpecificationAccess(PDO $conn, int $courseSpecificationId): void {
    if (hasGlobalRecordAccess()) return;
    $statement = $conn->prepare('SELECT 1 FROM course_specifications cs WHERE cs.id = :specification AND ' . courseSpecificationScopeSql('cs') . ' LIMIT 1');
    $statement->execute([':specification' => $courseSpecificationId]);
    if (!$statement->fetchColumn()) { http_response_code(404); exit('Course specification not found.'); }
}

function requireTaskAccess(PDO $conn, int $taskId): void {
    if (hasGlobalRecordAccess()) return;
    $statement = $conn->prepare('SELECT 1 FROM tasks t WHERE t.id = :task AND ' . taskScopeSql('t') . ' LIMIT 1');
    $statement->execute([':task' => $taskId]);
    if (!$statement->fetchColumn()) { http_response_code(404); exit('Task not found.'); }
}

/**
 * Program used when a page is opened without an explicit program: the historical default for
 * roles with global access, otherwise the first program granted to the user (0 when none).
 */
function defaultProgramSpecificationId(PDO $conn): int {
    if (hasGlobalRecordAccess()) return 3;
    $statement = $conn->prepare('SELECT MIN(program_specification_id) FROM user_program_access WHERE user_id = :user');
    $statement->execute([':user' => (int)($_SESSION['user_id'] ?? 0)]);
    return (int)$statement->fetchColumn();
}

/** Reads the program id from the query string and stops the request unless the user may access it. */
function requireRequestedProgramSpecificationId(PDO $conn, string $parameter): int {
    $requested = $_GET[$parameter] ?? null;
    $programSpecificationId = is_numeric($requested) ? (int)$requested : defaultProgramSpecificationId($conn);
    if (!is_numeric($requested) && $programSpecificationId === 0) {
        http_response_code(403);
        exit('No program is assigned to your account. Please contact the quality coordinator.');
    }
    requireProgramSpecificationAccess($conn, $programSpecificationId);
    return $programSpecificationId;
}
