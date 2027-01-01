<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use QualitySystem\Security\RecordScope;

final class RecordScopeTest extends TestCase
{
    private const LEADER = 3;
    private const FACULTY = 6;

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TEMP TABLE user_program_access (user_id INT, program_specification_id INT);
            CREATE TEMP TABLE course_specifications (id INT, program_specification_id INT);
            CREATE TEMP TABLE course_reports (id INT, course_specification_id INT, created_by_user_id INT);
            CREATE TEMP TABLE tasks (id INT, assigned_user_id INT, created_by_user_id INT, program_specification_id INT);
            CREATE TEMP TABLE kpi_results (id INT, program_specification_id INT);
            INSERT INTO kpi_results VALUES (1, 1), (2, 2), (3, NULL);
            INSERT INTO user_program_access VALUES (3, 1);
            INSERT INTO course_specifications VALUES (10, 1), (20, 2), (30, NULL);
            INSERT INTO course_reports VALUES (100, 10, 1), (200, 20, 1), (300, NULL, 6), (400, NULL, NULL);
            INSERT INTO tasks VALUES (1, NULL, NULL, 1), (2, NULL, NULL, 2), (3, 6, NULL, 2), (4, NULL, 6, NULL), (5, NULL, NULL, NULL)');
    }

    /** @return list<int> */
    private function ids(string $table, string $condition): array
    {
        return array_map('intval', $this->pdo->query("SELECT r.id FROM $table r WHERE $condition ORDER BY r.id")->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testUsersOnlySeeRecordsOfGrantedProgramsOrTheirOwn(): void
    {
        self::assertSame([10], $this->ids('course_specifications', RecordScope::courseSpecifications('Program Leader', self::LEADER, 'r')));
        self::assertSame([100], $this->ids('course_reports', RecordScope::courseReports('Program Leader', self::LEADER, 'r')));
        self::assertSame([1], $this->ids('tasks', RecordScope::tasks('Program Leader', self::LEADER, 'r')));

        self::assertSame([], $this->ids('course_specifications', RecordScope::courseSpecifications('Faculty', self::FACULTY, 'r')));
        self::assertSame([300], $this->ids('course_reports', RecordScope::courseReports('Faculty', self::FACULTY, 'r')));
        self::assertSame([3, 4], $this->ids('tasks', RecordScope::tasks('Faculty', self::FACULTY, 'r')));
    }

    public function testKpiResultsBelongToTheirProgram(): void
    {
        self::assertSame([1], $this->ids('kpi_results', RecordScope::kpiResults('Program Leader', self::LEADER, 'r')));
        self::assertSame([], $this->ids('kpi_results', RecordScope::kpiResults('Reviewer', self::FACULTY, 'r')));
        self::assertSame([1, 2, 3], $this->ids('kpi_results', RecordScope::kpiResults('Quality Coordinator', 9, 'r')));
    }

    public function testGlobalRolesSeeEverythingAndUnknownRolesDoNot(): void
    {
        foreach (['Admin', 'Quality Coordinator'] as $role) {
            self::assertCount(4, $this->ids('course_reports', RecordScope::courseReports($role, 99, 'r')));
        }
        self::assertSame([], $this->ids('course_reports', RecordScope::courseReports('', 0, 'r')));
    }

    public function testAliasIsValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RecordScope::tasks('Faculty', 1, 't) OR (1=1');
    }

    /** @return iterable<string, array{string}> */
    public static function recordPages(): iterable
    {
        foreach (glob(dirname(__DIR__) . '/*.php') ?: [] as $file) {
            $source = (string)file_get_contents($file);
            $name = basename($file);
            $isRecordPage = preg_match('/^(manage|import|export|link|upload|bulk|view|edit)?_?.*(program_specification|course_specification|course_report)/', $name) === 1;
            $readsId = preg_match('/\$_GET\[["\'](id|report_id|program_specification_id)["\']\]/', $source) === 1
                || str_contains($source, 'requireRequestedProgramSpecificationId(');
            if ($isRecordPage && $readsId) yield $name => [$file];
        }
    }

    #[DataProvider('recordPages')]
    public function testPagesOpeningARecordByIdCheckAccessToIt(string $file): void
    {
        $source = (string)file_get_contents($file);
        // Restricted to roles with global access, or a compatibility redirect into a scoped route.
        if (preg_match('/requireRole\(\["Admin", "Quality Coordinator"\]\)/', $source) === 1 || !str_contains($source, '$conn')) {
            $this->expectNotToPerformAssertions();
            return;
        }
        // Removes a link inside an institution-wide semester report.
        if (basename($file) === 'unlink_report_course_report.php') {
            $this->expectNotToPerformAssertions();
            return;
        }
        self::assertMatchesRegularExpression(
            '/require(Requested)?(ProgramSpecification|CourseSpecification|CourseReport)(Id|Access)\(\$conn|->dispatch\(/',
            $source,
            basename($file) . ' opens a record by id without checking access to it.'
        );
    }
}
