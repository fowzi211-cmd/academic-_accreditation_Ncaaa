<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Domain\AnnualCycle\AnnualCycleRules;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Repositories\ActivityRepository;
use QualitySystem\Repositories\AnnualCycleRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Support\Translator;
use QualitySystem\Support\WordDocument;

/** Annual report and improvement plan. Figures come from platform records; people add the reading of them. */
final class AnnualCycleReport
{
    public function __construct(private readonly PDO $pdo, private readonly Translator $t) {}

    /** Tables filled from the year's records. @return array<string,list<list<string>>> section => rows, header first */
    public function tables(int $program, array $cycle): array
    {
        $repo = new AnnualCycleRepository($this->pdo);
        $t = fn(string $key, array $values = []): string => $this->t->get($key, $values);
        $tables = [];

        $courses = $repo->courseReports($program, $cycle['label']);
        if ($courses) {
            $rows = [[$t('course'), $t('semester'), $t('students'), $t('passed'), $t('pass_rate'), $t('state')]];
            foreach ($courses as $course) $rows[] = [$course['course_code'] . ' ' . $course['course_title'], (string)$course['semester'], (string)(int)$course['students_enrolled'], (string)(int)$course['students_passed'], (int)$course['students_enrolled'] > 0 ? round(100 * (int)$course['students_passed'] / (int)$course['students_enrolled']) . '%' : '—', $t($course['status'] === 'Approved' ? 'status_Approved' : 'course_not_approved')];
            $tables['courses'] = $rows;
        }

        $results = array_filter($repo->kpiResults($program, $cycle['label']), static fn(array $row): bool => $row['status'] !== 'Draft');
        if ($results) {
            $rows = [[$t('kpi'), $t('semester'), $t('kpi_target'), $t('kpi_actual'), $t('kpi_analysis')]];
            foreach ($results as $result) $rows[] = [$result['kpi_code'] . ' ' . $result['kpi_name'], (string)$result['semester'], $result['target_value'] . ' ' . $result['unit'], $result['actual_value'] . ' ' . $result['unit'], (string)$result['analysis'] ?: '—'];
            $tables['kpis'] = $rows;
        }

        $kinds = [];
        foreach ((new ActivityRepository($this->pdo))->all($program, [$cycle['starts_on'], $cycle['ends_on']], null) as $activity) $kinds[$activity['type_key']][] = $activity;
        if ($kinds) {
            $rows = [[$t('activity_type'), $t('activities_count'), $t('participants')]];
            foreach (array_keys(ActivityRules::TYPES) as $kind) if (isset($kinds[$kind])) $rows[] = [$t("activity_type_$kind"), (string)count($kinds[$kind]), (string)array_sum(array_column($kinds[$kind], 'participants'))];
            $tables['activities'] = $rows;
        }

        $standards = [];
        foreach ((new RequirementRepository($this->pdo))->board($program, $cycle) as $row) $standards[RequirementCatalogue::standardName((string)$row['standard_code'], (string)$row['standard_title'], $this->t->language)][] = $row['state'];
        if ($standards) {
            $rows = [[$t('standard'), $t('requirements_done'), $t('percent')]];
            foreach ($standards as $name => $states) $rows[] = [$name, count(array_keys($states, 'complete', true)) . '/' . count(array_diff($states, ['not_applicable'])), RequirementRules::percent($states) . '%'];
            $tables['requirements'] = $rows;
        }

        $actions = $repo->actions((int)$cycle['id']);
        if ($actions) $tables['improvement'] = $this->plan($actions);
        return $tables;
    }

    public function report(array $program, array $cycle, ?array $report, array $bodies, array $institution): string
    {
        $t = $this->t;
        $title = $t->get('annual_report') . ' ' . $cycle['label'];
        $word = $this->start($title, $program, $institution);
        if (($report['status'] ?? '') === 'Approved') $word->table([[$t->get('approved_in'), $report['meeting_label'] . ' · ' . $report['meeting_date']], [$t->get('decision_reference'), $report['decision_reference']]], true);
        else $word->paragraph($t->get('report_draft_note'), null, true);
        $tables = $this->tables((int)$program['id'], $cycle);
        foreach (array_keys(AnnualCycleRules::SECTIONS) as $key) {
            $body = trim($bodies[$key] ?? '');
            $word->heading($t->get("report_$key"));
            if ($body !== '') $word->paragraph($body);
            if (isset($tables[$key])) $word->table($tables[$key]);
            if ($body === '' && !isset($tables[$key])) $word->paragraph($t->get('section_empty'));
        }
        return $word->bytes();
    }

    public function improvementPlan(array $program, array $cycle, array $actions, array $institution): string
    {
        $word = $this->start($this->t->get('improvement_plan') . ' ' . $cycle['label'], $program, $institution);
        $word->paragraph($this->t->get('verified_share', ['percent' => AnnualCycleRules::percent(array_column($actions, 'state'))]));
        if ($actions) $word->table($this->plan($actions));
        else $word->paragraph($this->t->get('no_actions'));
        return $word->bytes();
    }

    private function plan(array $actions): array
    {
        $t = $this->t;
        $rows = [[$t->get('improvement_action'), $t->get('action_target'), $t->get('owner'), $t->get('due_date'), $t->get('state')]];
        foreach ($actions as $action) $rows[] = [$action['title'] . ($action['substandard_code'] !== null ? ' (' . $action['substandard_code'] . ')' : ''), $action['target'], $action['owner_name'] ?? '—', $action['due_date'], $t->get('action_' . $action['state']) . ($action['state'] === 'Open' ? ' ' . (int)$action['percent'] . '%' : '')];
        return $rows;
    }

    private function start(string $title, array $program, array $institution): WordDocument
    {
        $word = new WordDocument($this->t->direction() === 'rtl', $title, $title . ' · ' . date('Y-m-d'), $this->t->get('page'));
        $word->paragraph(implode("\n", array_filter([$institution['institution_name'] ?? '', $institution['college_name'] ?? '', $institution['department_name'] ?? '', $program['program_name'] . ' ' . $program['program_code']])), 'Small');
        $word->paragraph($title, 'Title');
        return $word;
    }
}
