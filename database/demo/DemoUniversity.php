<?php

declare(strict_types=1);

use QualitySystem\Repositories\ActivityRepository;
use QualitySystem\Repositories\AnnualCycleRepository;
use QualitySystem\Repositories\CommitteeRepository;
use QualitySystem\Repositories\CourseReportRepository;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Repositories\TaskRepository;
use QualitySystem\Services\ActivityService;
use QualitySystem\Services\AnnualCycleReport;
use QualitySystem\Services\AnnualCycleService;
use QualitySystem\Services\CommitteePapers;
use QualitySystem\Services\CommitteeService;
use QualitySystem\Services\CourseReportService;
use QualitySystem\Services\GovernedDocumentService;
use QualitySystem\Services\RequirementService;
use QualitySystem\Services\SetupService;
use QualitySystem\Services\TaskService;
use QualitySystem\Support\Translator;
use QualitySystem\Support\UploadedDocument;
use QualitySystem\Support\WordDocument;

/**
 * Builds the invented university of content.php. Work goes through the same services as in daily use,
 * so reviews, votes, signatures and decisions follow the real rules. Dates follow the day it runs.
 */
final class DemoUniversity
{
    private readonly RequirementRepository $repo;
    private readonly Translator $t;
    private int $program;
    /** @var array<string,int> */
    private array $users = [];
    private array $year;
    private array $lastYear;

    public function __construct(private readonly PDO $pdo, private readonly array $content, private readonly string $password)
    {
        $this->repo = new RequirementRepository($pdo);
        $this->t = new Translator('ar');
    }

    /** @return array<string,string> address => role */
    public function build(): array
    {
        $this->university();
        $this->curriculum();
        $this->results();
        $meeting = $this->committees();
        $this->documents($meeting);
        $this->activities();
        $this->improvement($meeting);
        $this->proofs();
        $this->everydayWork();
        $accounts = [];
        foreach ($this->content['people'] as $key => $person) $accounts[self::address($key)] = $person[1];
        return $accounts;
    }

    private static function address(string $key): string
    {
        return "$key@demo.example";
    }

    private function university(): void
    {
        $today = new DateTimeImmutable('today');
        $start = (int)$today->format('Y') - ($today->format('m-d') < '08-20' ? 1 : 0);
        $years = [];
        foreach ([$start, $start - 1] as $y) $years[] = [$y . '-' . ($y + 1), "$y-08-20", ($y + 1) . '-08-19'];
        $setup = $this->content['setup'] + ['label' => $years[0][0], 'starts_on' => $years[0][1], 'ends_on' => $years[0][2], 'full_name' => $this->content['people']['admin'][0], 'email' => self::address('admin')];
        (new SetupService($this->pdo))->open($setup, $this->password, $this->password);
        $this->program = (int)$this->pdo->query('SELECT MIN(id) FROM program_specifications')->fetchColumn();
        $this->repo->saveCycle($this->program, ...$years[1]);
        foreach ($this->repo->cycles($this->program) as $cycle) $cycle['label'] === $years[0][0] ? $this->year = $cycle : $this->lastYear = $cycle;

        $this->users['admin'] = (int)$this->pdo->query('SELECT MIN(id) FROM users')->fetchColumn();
        $hash = password_hash($this->password, PASSWORD_DEFAULT);
        foreach ($this->content['people'] as $key => [$name, $role, $functions]) {
            $this->users[$key] ??= $this->repo->insert('users', ['full_name' => $name, 'email' => self::address($key), 'password_hash' => $hash, 'role' => $role, 'status' => 'Active']);
            if ($key !== 'admin') $this->repo->insert('user_program_access', ['user_id' => $this->users[$key], 'program_specification_id' => $this->program]);
            foreach ($functions as $function) $this->repo->saveResponsibility($this->program, $function, $this->users[$key]);
        }
        $this->pdo->prepare('UPDATE system_settings SET default_semester = ?, quality_coordinator = ?, program_leader = ?')->execute(['First Semester', $this->content['people']['quality'][0], $this->content['people']['leader'][0]]);
        foreach ($this->content['staff'] as $i => [$name, $rank, $specialty, $role, $user]) {
            $this->repo->insert('program_staff', ['user_id' => $user !== null ? $this->users[$user] : null, 'staff_code' => 'ST-' . ($i + 1), 'full_name' => $name, 'academic_rank' => $rank, 'qualification' => $rank === 'Technician' ? 'بكالوريوس' : 'دكتوراه', 'specialty' => $specialty, 'employment_status' => 'Active', 'role_in_program' => $role] + $this->names(['department', 'college', 'institution']));
        }
    }

    private function curriculum(): void
    {
        $c = $this->content;
        $credits = 3 * array_sum(array_map('count', $c['courses']));
        $plan = $this->repo->insert('study_plans', ['plan_title' => 'الخطة الدراسية لبكالوريوس نظم المعلومات', 'program_name' => $c['setup']['program_name'], 'plan_version' => '2.0', 'academic_year' => $this->year['label'], 'total_credit_hours' => $credits, 'approval_status' => 'Approved', 'approval_date' => $this->lastYear['starts_on']] + $this->names(['department_name', 'college_name', 'institution_name']));
        $values = $c['program'] + ['study_plan_id' => $plan, 'total_credit_hours' => $credits, 'last_review_date' => $this->lastYear['starts_on'], 'approval_date' => $this->lastYear['starts_on'], 'approval_date_text' => $this->lastYear['starts_on']];
        $this->pdo->prepare('UPDATE program_specifications SET ' . implode(', ', array_map(static fn(string $f): string => "$f = :$f", array_keys($values))) . ' WHERE id = :id')->execute($values + ['id' => $this->program]);
        $plos = [];
        foreach ($c['plos'] as $code => [$domain, $text]) $plos[$code] = $this->add('plos', ['plo_code' => $code, 'plo_domain' => $domain, 'plo_text' => $text, 'nqf_level' => '6', 'display_order' => count($plos) + 1]);

        $types = ['U' => 'متطلب جامعة', 'C' => 'متطلب كلية', 'P' => 'متطلب برنامج'];
        $counts = array_fill_keys(array_keys($types), 0);
        $sequence = 0;
        foreach ($c['courses'] as $semester => $courses) foreach ($courses as [$code, $title, $type, $serves]) {
            $sequence++;
            $counts[$type]++;
            $lab = in_array('S2', explode(' ', $serves), true);
            $planned = $this->repo->insert('study_plan_course_matrix', ['study_plan_id' => $plan, 'course_sequence' => $sequence, 'semester_no' => $semester, 'course_code_ar' => $code, 'course_code_en' => $code, 'course_name_ar' => $title, 'course_name_en' => $title, 'credit_hours' => 3, 'course_requirement_type' => $types[$type], 'teaching_mode' => 'حضوري', 'course_activity' => $lab ? 'نظري وعملي' : 'نظري', 'credit_theory' => $lab ? 2 : 3, 'credit_practical' => $lab ? 1 : 0, 'contact_theory' => $lab ? 2 : 3, 'contact_practical' => $lab ? 2 : 0, 'responsible_department' => $c['setup']['department_name'], 'course_description' => "يعرّف المقرر الطالب بموضوعات $title وتطبيقاتها في المؤسسات."]);
            $course = $this->add('courses', ['study_plan_course_id' => $planned, 'level_no' => $semester, 'course_code' => $code, 'course_title' => $title, 'required_or_elective' => 'Required', 'credit_hours' => 3, 'requirement_type' => $types[$type]]);
            $level = $semester <= 3 ? 'I' : ($semester <= 6 ? 'P' : 'M');
            foreach (explode(' ', $serves) as $plo) $this->add('plo_course_mapping', ['course_id' => $course, 'course_code' => $code, 'plo_code' => $plo, 'performance_level' => $level]);
            $this->courseSpecification($course, $code, $title, $semester, $types[$type], $serves, $lab, $plos, $level);
        }
        foreach ($types as $key => $label) $this->add('curriculum_structure', ['structure_category' => $label, 'requirement_type' => 'Required', 'number_of_courses' => $counts[$key], 'credit_hours' => 3 * $counts[$key], 'percentage' => round(300 * $counts[$key] / $credits, 1)]);
        foreach (['المحاضرة التفاعلية' => 'K1, K2', 'التعلم بالمشروعات' => 'S1, S2, V2', 'دراسة الحالة' => 'K2, S1, V1', 'التدريب المعملي' => 'S2, S3'] as $name => $codes) $this->add('teaching_strategies', ['strategy_name' => $name, 'strategy_description' => "يُستخدم أسلوب $name في مقررات البرنامج حسب طبيعة المخرج.", 'related_plo_codes' => $codes, 'curricular_or_extra' => 'Curricular']);
        foreach (['اختبار نهائي' => ['Direct', 'K1, K2, S1'], 'مشروع' => ['Direct', 'S1, S2, V2'], 'عرض شفهي' => ['Direct', 'S4'], 'استطلاع الخريجين' => ['Indirect', 'K2, S3, V1']] as $name => [$type, $codes]) $this->add('assessment_methods', ['assessment_method' => $name, 'assessment_type' => $type, 'assessment_description' => 'يُطبق وفق سلم تقدير معلن.', 'related_plo_codes' => $codes]);
        foreach (['اختبار نصفي' => 20, 'أعمال ومشروع' => 30, 'اختبارات قصيرة' => 10, 'اختبار نهائي' => 40] as $name => $marks) $this->add('mark_distributions', ['course_type' => 'Theory and Practical Course', 'assessment_method' => $name, 'marks' => $marks, 'percentage' => $marks]);
        foreach ([['أستاذ مشارك', 'نظم المعلومات', 2, 1], ['أستاذ مساعد', 'علوم البيانات', 2, 2], ['فني معمل', 'شبكات', 1, 1]] as [$rank, $specialty, $male, $female]) $this->add('staffing_needs', ['academic_rank' => $rank, 'general_specialty' => 'الحاسب', 'specific_specialty' => $specialty, 'required_male' => $male, 'required_female' => $female, 'required_total' => $male + $female]);
        $this->add('tracks', ['track_name' => 'لا ينطبق', 'credit_hours' => 0, 'notes' => 'لا توجد مسارات.']);
        $this->add('exit_points', ['exit_point_name' => 'بكالوريوس نظم المعلومات', 'credit_hours' => $credits]);
        foreach (require dirname(__DIR__) . '/baseline/program_starters.php' as $starter) foreach ($starter['rows'] as $row) $this->repo->insert($starter['table'], $row + ['program_specification_id' => $this->program]);
        $this->pdo->prepare("UPDATE program_specification_kpis SET target_value = 'يحدده مجلس القسم' WHERE program_specification_id = ? AND target_value IS NULL")->execute([$this->program]);
    }

    private function courseSpecification(int $course, string $code, string $title, int $semester, string $type, string $serves, bool $lab, array $plos, string $level): void
    {
        $plo = explode(' ', $serves);
        $outcomes = [['CLO1', 'Knowledge and Understanding', "يشرح المفاهيم الأساسية في $title.", $plo[0]], ['CLO2', 'Skills', "يطبق أدوات $title في حل مشكلة عملية.", $plo[1] ?? $plo[0]], ['CLO3', 'Values, Autonomy and Responsibility', 'يعمل في فريق ويلتزم بأخلاقيات المهنة.', $plo[0]]];
        foreach ($outcomes as $i => [$clo, $domain, $text, $target]) {
            $id = $this->repo->insert('program_course_clos', ['program_specification_id' => $this->program, 'program_course_id' => $course, 'clo_code' => $clo, 'clo_domain' => $domain, 'clo_text' => $text, 'display_order' => $i + 1, 'created_by_user_id' => $this->users['leader']]);
            $this->repo->insert('program_plo_clo_matrix', ['program_specification_id' => $this->program, 'clo_id' => $id, 'plo_id' => $plos[$target], 'alignment_level' => ['I' => 'Introductory', 'P' => 'Practical', 'M' => 'Mastery'][$level], 'created_by_user_id' => $this->users['leader']]);
        }
        if (in_array($code, $this->content['without_specification'], true)) return;
        $spec = $this->repo->insert('course_specifications', ['course_code' => $code, 'course_title' => $title, 'program_name' => $this->content['setup']['program_name'], 'program_specification_id' => $this->program, 'program_course_id' => $course, 'specification_version' => '1.0', 'version_no' => '1.0', 'last_revision_date' => $this->lastYear['starts_on'], 'credit_hours' => '3', 'theoretical_hours' => $lab ? '2' : '3', 'practical_hours' => $lab ? '2' : '0', 'level_year' => 'المستوى ' . $semester, 'course_level_year' => 'المستوى ' . $semester, 'requirement_type' => $type, 'course_description' => "يعرّف المقرر الطالب بموضوعات $title وتطبيقاتها.", 'course_general_description' => "يعرّف المقرر الطالب بموضوعات $title وتطبيقاتها.", 'course_main_objectives' => "تمكين الطالب من توظيف $title في بيئة العمل.", 'contact_lectures' => $lab ? 30 : 45, 'contact_laboratory' => $lab ? 30 : 0, 'contact_total' => $lab ? 60 : 45, 'approval_council' => 'مجلس القسم', 'approval_reference_no' => 'ق-14', 'approval_date' => $this->lastYear['starts_on'], 'approval_status' => 'Approved', 'status' => 'Approved'] + $this->names(['department_name', 'college_name', 'institution_name']));
        $part = fn(string $table, array $values): int => $this->repo->insert("course_specification_$table", $values + ['course_specification_id' => $spec]);
        foreach ($outcomes as $i => [$clo, $domain, $text, $target]) $part('clos', ['clo_code' => $clo, 'clo_domain' => $domain, 'clo_text' => $text, 'aligned_plo_code' => $target, 'teaching_strategies' => 'محاضرة تفاعلية، مشروع', 'assessment_methods' => 'اختبار، مشروع', 'display_order' => $i + 1]);
        foreach (["مدخل إلى $title", 'المفاهيم والأدوات الأساسية', 'التطبيق على حالة عملية', 'المشروع والعرض'] as $i => $topic) $part('topics', ['topic_no' => $i + 1, 'topic_title' => $topic, 'contact_hours' => ($lab ? 60 : 45) / 4, 'display_order' => $i + 1]);
        foreach ([['اختبار نصفي', 'الأسبوع 8', 20], ['أعمال ومشروع', 'خلال الفصل', 30], ['اختبارات قصيرة', 'خلال الفصل', 10], ['اختبار نهائي', 'نهاية الفصل', 40]] as $i => [$activity, $timing, $share]) $part('assessments', ['assessment_no' => $i + 1, 'assessment_activity' => $activity, 'assessment_timing' => $timing, 'percentage' => $share, 'display_order' => $i + 1]);
        $part('resources', ['resource_type' => 'المرجع الرئيس', 'resource_text' => 'مذكرة المقرر المعتمدة من القسم (مثال)', 'display_order' => 1]);
        $part('facilities', ['facility_item' => $lab ? 'معمل حاسب' : 'قاعة دراسية', 'facility_resources' => $lab ? '30 جهازًا' : 'جهاز عرض', 'display_order' => 1]);
        $part('quality_assessment', ['assessment_area' => 'فاعلية التدريس', 'assessor' => 'الطلاب', 'assessment_methods' => 'استطلاع نهاية الفصل', 'display_order' => 1]);
        $part('approval', ['council_committee' => 'مجلس القسم', 'reference_no' => 'ق-14', 'approval_date' => $this->lastYear['starts_on'], 'approval_date_text' => $this->lastYear['starts_on']]);
    }

    private function results(): void
    {
        foreach ($this->content['kpis'] as [$code, $name, $description, $unit, $target, $last, $now, $analysis, $action]) {
            $kpi = $this->repo->insert('kpis', ['kpi_code' => $code, 'kpi_name' => $name, 'kpi_description' => $description, 'measurement_method' => 'يُحسب من بيانات البرنامج الرسمية أو من الاستطلاع.', 'target_value' => $target, 'unit' => $unit, 'responsible_person' => $this->content['people']['quality'][0], 'status' => 'Active']);
            foreach ([[$this->lastYear, $last, '', ''], [$this->year, $now, $analysis, $action]] as [$year, $value, $why, $then]) {
                if ($value !== null) $this->repo->insert('kpi_results', ['kpi_id' => $kpi, 'program_specification_id' => $this->program, 'academic_year' => $year['label'], 'semester' => 'Annual', 'target_value' => $target, 'actual_value' => $value, 'achievement_percentage' => round(100 * $value / $target, 2), 'analysis' => $why, 'improvement_action' => $then, 'status' => 'Approved']);
            }
        }
        $reports = new CourseReportService($this->pdo, new CourseReportRepository($this->pdo));
        $ids = [];
        foreach ($this->content['course_reports'] as [$code, $students, $passed, $when, $status, $action]) {
            $spec = (int)$this->pdo->query("SELECT MAX(id) FROM course_specifications WHERE course_code = '$code'")->fetchColumn();
            $year = $when === 0 ? $this->year : $this->lastYear;
            $id = $reports->save(['course_specification_id' => (string)$spec, 'academic_year' => $year['label'], 'semester' => 'First Semester', 'course_coordinator' => $this->content['people']['faculty1'][0], 'students_enrolled' => (string)$students, 'students_starting' => (string)$students, 'students_completed' => (string)$students, 'students_passed' => (string)$passed, 'students_failed' => (string)($students - $passed), 'number_of_sections' => '2', 'clo_achievement_summary' => 'تحقق مخرجان من ثلاثة بنسبة تفوق 75%.', 'assessment_summary' => 'روجع الاختبار النهائي قبل تطبيقه.', 'teaching_summary' => 'استُخدم التعلم بالمشروعات.', 'student_feedback_summary' => 'متوسط الرضا 4.1 من 5.', 'general_notes' => 'لا ملاحظات أخرى.', 'course_improvement_actions' => $action, 'status' => $status, 'report_version' => '1.0'], 'Program Leader', $this->users['leader']);
            if ($when === 0) $ids[] = $id;
            foreach (['CLO1' => 82, 'CLO2' => 71, 'CLO3' => 88] as $clo => $score) $this->repo->insert('course_report_clo_results', ['course_report_id' => $id, 'clo_code' => $clo, 'clo_text' => 'نتيجة المخرج ' . $clo, 'target_score' => 75, 'actual_score' => $score, 'targeted_level' => '75', 'actual_level' => (string)$score, 'achievement_percentage' => $score, 'status' => $score >= 75 ? 'Achieved' : 'Partially Achieved']);
            if ($status !== 'Draft') $this->reportDetails($id, $students, $passed, $action);
        }
        $semester = $this->repo->insert('semester_reports', ['academic_year' => $this->year['label'], 'semester' => 'First Semester', 'report_title' => 'التقرير الفصلي للبرنامج', 'prepared_by' => $this->content['people']['leader'][0], 'status' => 'Under Review', 'program_strengths' => 'ارتفاع رضا الطلاب عن المقررات.', 'program_weaknesses' => 'تأخر بعض تقارير المقررات.', 'improvement_actions' => 'متابعة أسبوعية مع منسقي المقررات.', 'course_report_summary' => 'اعتُمدت ثلاثة تقارير، وتقريران قيد العمل.']);
        foreach ($ids as $id) $this->repo->insert('semester_report_course_reports', ['report_id' => $semester, 'course_report_id' => $id]);
        $standards = $this->pdo->query('SELECT id FROM standards ORDER BY standard_code')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($this->content['self_study'] as $number => [$status, $text, $strengths, $gaps]) $this->repo->insert('ssr_sections', ['standard_id' => (int)$standards[$number - 1], 'academic_year' => $this->year['label'], 'report_cycle' => 'الدورة الأولى', 'section_title' => '', 'evidence_based_explanation' => $text, 'strengths' => $strengths, 'areas_for_improvement' => $gaps, 'action_plan' => 'وردت الإجراءات في خطة التحسين.', 'status' => $status, 'prepared_by' => $this->content['people']['leader'][0]]);
    }

    private function reportDetails(int $report, int $students, int $passed, string $action): void
    {
        $add = fn(string $table, array $values): int => $this->repo->insert("course_report_$table", $values + ['course_report_id' => $report]);
        $grades = ['A' => intdiv($passed, 5), 'B' => intdiv($passed, 3), 'C' => intdiv($passed, 4)];
        $grades += ['D' => $passed - array_sum($grades), 'F' => $students - $passed];
        foreach ($grades as $grade => $count) $add('grade_distribution', ['group_type' => '', 'grade_label' => $grade, 'student_count' => $count, 'percentage' => round(100 * $count / $students, 2)]);
        foreach (['اختبار نصفي' => ['CLO1', 20, 15.5], 'أعمال ومشروع' => ['CLO2', 30, 24], 'اختبار نهائي' => ['CLO1', 40, 28.5]] as $name => [$clo, $full, $average]) $add('exam_alignment', ['assessment_component' => $name, 'related_clo' => $clo, 'max_score' => $full, 'average_score' => $average, 'alignment_notes' => 'يقيس المخرج المعلن في التوصيف.']);
        $add('topics_not_covered', ['topic_title' => 'غُطيت كل الموضوعات', 'reason_not_covered' => 'لا ينطبق', 'corrective_action' => 'لا ينطبق']);
        $add('previous_improvement_actions', ['previous_recommendation' => 'تنويع أساليب التقييم', 'action_taken' => 'أضيف مشروع جماعي', 'status' => 'Completed', 'evidence' => 'نموذج المشروع وسلم التقدير']);
        if ($action !== '') $add('improvement_plan', ['improvement_area' => 'التعلم والتطبيق', 'proposed_action' => $action, 'responsible_person' => $this->content['people']['faculty1'][0], 'target_date' => $this->day(60), 'priority' => 'Medium', 'follow_up_status' => 'In Progress']);
    }

    /** @return int a closed meeting of the quality committee */
    private function committees(): int
    {
        $board = fn(string $key): CommitteeService => new CommitteeService($this->pdo, $this->content['people'][$key][1], $this->users[$key], $this->content['people'][$key][0]);
        $leader = $board('leader');
        $secretary = $board('faculty2');
        $papers = new CommitteePapers($this->t, $this->repo->institution());
        $start = function (string $name, string $kind, string $mandate, array $members, array $duties, string $reference) use ($leader): int {
            $id = $leader->saveCommittee(null, ['committee_name' => $name, 'committee_kind' => $kind, 'program_specification_id' => (string)$this->program, 'quorum_percent' => '50', 'vote_rule' => 'present', 'mandate' => $mandate]);
            foreach ($members as [$person, $role, $position]) $leader->saveMember($leader->committee($id), (isset($this->users[$person]) ? ['user_id' => (string)$this->users[$person]] : ['member_name' => $person]) + ['member_role' => $role, 'member_position' => $position]);
            $leader->saveDuties($leader->committee($id), ['duty' => $duties, 'substandard_id' => array_fill(0, count($duties), '')]);
            $leader->addFormation($leader->committee($id), ['reference' => $reference, 'decision_date' => $this->year['starts_on'], 'ends_on' => $this->year['ends_on'], 'academic_year' => $this->year['label']], []);
            return $id;
        };
        // items: text, owner, due in days, authority for a recommendation
        $hold = function (int $committee, string $title, int $ago, array $agenda, array $items) use ($secretary): int {
            $id = $secretary->schedule($secretary->committee($committee), ['meeting_title' => $title, 'meeting_date' => $this->day(-$ago), 'meeting_time' => '10:00', 'location' => 'قاعة الاجتماعات', 'meeting_mode' => 'In Person', 'agenda' => implode("\n", $agenda)]);
            $people = $this->pdo->query("SELECT id FROM committee_meeting_attendance WHERE meeting_id = $id")->fetchAll(PDO::FETCH_COLUMN);
            $secretary->saveAttendance($id, ['attendance' => array_fill_keys($people, 'Present')]);
            foreach ($items as [$text, $owner, $due, $authority]) $secretary->saveItem($id, ['item_kind' => $authority !== '' ? 'Recommendation' : 'Decision', 'recommendation_text' => $text, 'responsible_user_id' => $owner !== '' ? (string)$this->users[$owner] : '', 'target_date' => $owner !== '' ? $this->day($due) : '', 'authority_name' => $authority]);
            return $id;
        };
        $close = function (int $id) use ($leader, $secretary, $board, $papers): void {
            foreach ($this->pdo->query("SELECT id FROM committee_recommendations WHERE meeting_id = $id")->fetchAll(PDO::FETCH_COLUMN) as $item) $secretary->adoptByConsensus($id, (int)$item);
            $agenda = $this->pdo->query("SELECT id FROM committee_meeting_agenda_items WHERE meeting_id = $id")->fetchAll(PDO::FETCH_COLUMN);
            $secretary->saveMinutes($id, ['agenda_state' => array_fill_keys($agenda, 'Discussed'), 'discussion' => array_fill_keys($agenda, 'عُرض الموضوع وناقشه الأعضاء واتفقوا على ما ورد في القرارات.')]);
            $secretary->submitMinutes($id);
            foreach ((new CommitteeRepository($this->pdo))->attendance($id) as $member) if ($member['user_id'] !== null && $member['member_role'] !== 'Chair') $board((string)array_search((int)$member['user_id'], $this->users, true))->sign($id, $this->password);
            $leader->approveMinutes($id, $this->password, [], static fn(...$parts): string => $papers->minutes(...$parts));
        };

        $quality = $start('لجنة الجودة في البرنامج', 'quality', 'متابعة أعمال الجودة ورفع التوصيات إلى مجلس القسم.', [['leader', 'Chair', 'رئيس البرنامج'], ['faculty2', 'Secretary', 'عضو هيئة تدريس'], ['quality', 'Member', 'منسقة الجودة'], ['faculty1', 'Member', 'عضو هيئة تدريس']], ['متابعة تنفيذ خطة التحسين', 'مراجعة تقارير المقررات', 'مراجعة وثائق الجودة'], 'ق-21');
        $advisory = $start('اللجنة الاستشارية للبرنامج', 'advisory', 'ربط البرنامج باحتياج سوق العمل.', [['leader', 'Chair', 'رئيس البرنامج'], ['faculty2', 'Secretary', 'عضو هيئة تدريس'], ['faculty3', 'Member', 'منسق التدريب'], ['ممثل جهة توظيف', 'Member', 'شركة تقنية'], ['ممثلة الخريجين', 'Member', 'خريجة']], ['مراجعة مخرجات البرنامج', 'اقتراح فرص التدريب'], 'ق-22');

        $first = $hold($quality, 'الجلسة 1', 70, ['اعتماد وثائق الجودة', 'مناقشة التقرير السنوي'], [['توحيد نموذج الاختبار النهائي بين الشعب', 'faculty1', -20, ''], ['توفير معمل إضافي لمقررات قواعد البيانات', 'quality', 50, 'مجلس القسم'], ['متابعة تسليم تقارير المقررات أسبوعيًا', 'quality', -10, '']]);
        $close($first);
        $items = $this->pdo->query("SELECT id FROM committee_recommendations WHERE meeting_id = $first ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $leader->recordAuthority((int)$items[1], ['decision' => 'Approved', 'authority_reference' => 'مجلس القسم 3/12', 'authority_date' => $this->day(-45), 'note' => ''], []);
        $owner = $board('faculty1');
        $owner->progress((int)$items[0], 'أُعد النموذج وعُرض على منسقي المقررات.', [], false);
        $this->attach('committee_recommendation_updates', 'committees', 'النموذج الموحد للاختبار النهائي');
        $owner->progress((int)$items[0], 'اعتُمد النموذج وطُبق في ستة مقررات.', [], true);
        $board('quality')->verify((int)$items[0], true, 'رُوجعت عينة من الاختبارات ووُجدت مطابقة للنموذج.');

        $close($hold($advisory, 'اللقاء الأول', 35, ['مراجعة مخرجات البرنامج', 'فرص التدريب'], [['إضافة موضوع تحليل البيانات السحابي إلى المنهج', 'leader', 75, ''], ['توفير عشرة مقاعد تدريب إضافية', 'faculty3', 40, '']]));
        // One meeting is left in the middle of a vote, and one is ahead.
        $open = $hold($quality, 'الجلسة 2', 1, ['متابعة قرارات الجلسة السابقة', 'نتائج المؤشرات'], [['عقد ورشة عن تحليل نتائج المؤشرات', 'quality', 35, ''], ['تأجيل تحديث دليل الطالب إلى الفصل القادم', '', 0, '']]);
        $vote = (int)$this->pdo->query("SELECT MIN(id) FROM committee_recommendations WHERE meeting_id = $open")->fetchColumn();
        $secretary->openVote($open, $vote);
        $secretary->vote($open, $vote, 'For');
        $secretary->schedule($secretary->committee($advisory), ['meeting_title' => 'اللقاء الثاني', 'meeting_date' => $this->day(28), 'meeting_time' => '11:00', 'location' => 'عن بُعد', 'meeting_mode' => 'Online', 'agenda' => "متابعة التوصيات\nاستطلاع جهات التوظيف"]);
        return $first;
    }

    private function documents(int $meeting): void
    {
        $service = fn(string $key): GovernedDocumentService => new GovernedDocumentService($this->pdo, new GovernedDocumentRepository($this->pdo), $this->content['people'][$key][1], $this->users[$key], $this->content['people'][$key][0]);
        $leader = $service('leader');
        $quality = $service('quality');
        $repo = new GovernedDocumentRepository($this->pdo);
        $held = (string)$this->pdo->query("SELECT meeting_date FROM committee_meetings WHERE id = $meeting")->fetchColumn();
        $number = 0;
        foreach ($this->content['documents'] as $requirement => [$type, $title, $state, $sections]) {
            $sections += $this->content['common_sections'];
            $id = $leader->create(['doc_type' => $type, 'title' => $title, 'language' => 'ar', 'program_specification_id' => (string)$this->program, 'owner_user_id' => (string)$this->users['leader'], 'review_cycle_months' => '24', 'section_heading' => array_keys($sections), 'section_body' => array_values($sections)], []);
            $act = function (GovernedDocumentService $who, string $action, array $more = []) use ($id, $repo): void {
                $version = $repo->versions($id)[0];
                $who->transition($id, $action, $more + ['version_id' => $version['id'], 'content_revision' => $version['content_revision']]);
            };
            if ($state !== 'draft') $act($leader, 'submit');
            if ($state === 'published') {
                $act($service('reviewer'), 'endorse');
                $act($quality, 'approve', ['meeting_id' => $meeting, 'decision_reference' => '1/' . ++$number]);
                $act($quality, 'publish', ['effective_date' => $held]);
            }
            $row = $this->requirement($requirement, $this->year);
            $this->requirements('leader')->addLink($row, $this->program, $this->year, "document:$id");
            if ($requirement === $this->content['amendment'][0]) $leader->startVersion($id, ['change_type' => 'Minor', 'change_reason' => $this->content['amendment'][1]]);
        }
    }

    private function activities(): void
    {
        $service = fn(string $key): ActivityService => new ActivityService($this->pdo, $this->content['people'][$key][1], $this->users[$key], $this->content['people'][$key][0]);
        $repo = new ActivityRepository($this->pdo);
        foreach ($this->content['activities'] as [$person, $type, $title, $people, $ago, $then, $detail]) {
            $id = $service($person)->record($this->program, ['title' => $title, 'type_key' => $type, 'activity_date' => $this->day(-$ago), 'participants' => (string)$people, 'details' => 'نُفذ النشاط حسب الخطة، وجُمعت ملاحظات المشاركين.'], []);
            $repo->insert('activity_files', ['activity_id' => $id, 'file_name' => "$title.docx", 'file_path' => $this->file($title, 'activities')]);
            $leader = $service('leader');
            if ($then === 'used') $leader->useAsProof($repo->find($id), (int)$this->requirement($detail, $this->year)['id']);
            elseif ($then !== 'new') $leader->decide($repo->find($id), ucfirst($then), $detail);
        }
    }

    private function improvement(int $meeting): void
    {
        $service = fn(string $key): AnnualCycleService => new AnnualCycleService($this->pdo, $this->content['people'][$key][1], $this->users[$key], $this->content['people'][$key][0]);
        $repo = new AnnualCycleRepository($this->pdo);
        $leader = $service('leader');
        $create = function (array $cycle, array $action, string $due) use ($leader): int {
            [$source, $title, $reason, $target, $owner] = $action;
            return $leader->create($this->program, $cycle, ['source_type' => $source, 'title' => $title, 'reason' => $reason, 'target' => $target, 'owner_user_id' => (string)$this->users[$owner], 'due_date' => $due]);
        };
        foreach ($this->content['improvements'] as $action) {
            [, $title, , , $owner, $due, $percent, $state, $note] = $action;
            $id = $create($this->year, $action, $this->day($due));
            $service($owner)->progress($repo->action($id), ['note' => $note, 'percent' => (string)$percent], [], false);
            if ($state === 'open') continue;
            $this->attach('improvement_action_updates', 'improvements', $title);
            $service($owner)->progress($repo->action($id), ['note' => $note], [], true);
            if ($state === 'verified') $service('quality')->verify($repo->action($id), true, 'أكد استطلاع الطلاب الأثر المطلوب.');
        }
        $carried = $this->content['carried'];
        $old = $create($this->lastYear, $carried, $this->lastYear['ends_on']);
        $service($carried[4])->progress($repo->action($old), ['note' => $carried[6], 'percent' => (string)$carried[5]], [], false);
        $leader->carry($this->program, $this->year);

        $leader->saveReport($this->program, $this->lastYear, ['revision' => '1', 'sections' => $this->content['annual_report']]);
        $report = $repo->report($this->program, (int)$this->lastYear['id']);
        $program = $this->pdo->query("SELECT * FROM program_specifications WHERE id = $this->program")->fetch(PDO::FETCH_ASSOC);
        $leader->approveReport($this->program, $this->lastYear, ['revision' => (string)$report['revision'], 'meeting_id' => (string)$meeting, 'decision_reference' => '1/12'], fn(array $approved): string => (new AnnualCycleReport($this->pdo, $this->t))->report($program, $this->lastYear, $approved, $this->content['annual_report'], $this->repo->institution()));
    }

    private function proofs(): void
    {
        $c = $this->content;
        foreach ([$this->lastYear, $this->year] as $cycle) foreach ($this->repo->board($this->program, $cycle) as $row) {
            $key = (string)$row['catalogue_key'];
            if ($row['kind'] !== 'file' || ($row['frequency'] === 'standing' && $cycle === $this->lastYear)) continue;
            if (isset($c['not_applicable'][$key])) { $this->requirements('leader')->settings($row, $this->program, $cycle, ['not_applicable' => '1', 'not_applicable_reason' => $c['not_applicable'][$key]]); continue; }
            $state = $cycle === $this->lastYear ? 'accepted' : ($c['proof'][$key] ?? ($row['due_phase'] === 'start' && !in_array($key, $c['no_proof'], true) ? 'accepted' : null));
            if (!$row['links']) {
                if ($state === null) continue;
                $owner = (string)array_search((int)$row['owner_id'], $this->users, true);
                $title = $row['title_ar'] . ($row['frequency'] === 'annual' ? ' ' . $cycle['label'] : '');
                $this->requirements($owner)->linkMade($row, $this->program, $cycle, function () use ($row, $cycle, $title): int {
                    $evidence = $this->repo->insert('evidence_items', ['substandard_id' => (int)$row['substandard_id'], 'title' => $title, 'standard_name' => $row['standard_code'], 'substandard_code' => $row['substandard_code'], 'evidence_type' => 'Document', 'responsible_person' => (string)$row['owner_name'], 'status' => 'Available', 'academic_year' => $cycle['label']]);
                    $this->repo->insert('evidence_files', ['evidence_id' => $evidence, 'file_name' => "$title.docx", 'file_path' => $this->file($title, 'uploads')]);
                    return $evidence;
                }, 'file_added');
            }
            if ($state !== 'accepted' && $state !== 'returned') continue;
            $now = $this->repo->board($this->program, $cycle, (int)$row['id'])[0];
            $this->requirements('reviewer')->review($now, $this->program, $cycle, ucfirst($state), $state === 'returned' ? $c['returned_note'] : '');
        }
    }

    private function everydayWork(): void
    {
        foreach ($this->content['specification_proof'] as $section => $key) foreach ($this->requirement($key, $this->year)['links'] as $link) $this->add('evidence_links', ['section_name' => $section, 'evidence_item_id' => (int)$link['evidence_item_id']]);
        $tasks = new TaskService($this->pdo, new TaskRepository($this->pdo));
        foreach ($this->content['tasks'] as [$title, $person, $due, $priority, $status]) $tasks->save(['task_title' => $title, 'assigned_user_id' => (string)$this->users[$person], 'program_specification_id' => (string)$this->program, 'due_date' => $this->day($due), 'priority' => $priority, 'status' => $status], 'Quality Coordinator', $this->users['quality']);
    }

    private function requirements(string $key): RequirementService
    {
        return new RequirementService($this->pdo, $this->repo, $this->content['people'][$key][1], $this->users[$key], $this->content['people'][$key][0]);
    }

    private function requirement(string $key, array $cycle): array
    {
        return array_column($this->repo->board($this->program, $cycle), null, 'catalogue_key')[$key];
    }

    private function add(string $part, array $values): int
    {
        return $this->repo->insert("program_specification_$part", $values + ['program_specification_id' => $this->program]);
    }

    /** Names of the university under the columns asked for. */
    private function names(array $columns): array
    {
        $names = [];
        foreach ($columns as $column) $names[$column] = $this->content['setup'][str_replace('_name', '', $column) . '_name'];
        return $names;
    }

    /** A day relative to today, kept inside the current academic year. */
    private function day(int $offset): string
    {
        $day = (new DateTimeImmutable('today'))->modify(sprintf('%+d days', $offset))->format('Y-m-d');
        return max($this->year['starts_on'], min($this->year['ends_on'], $day));
    }

    private function file(string $title, string $folder): string
    {
        $word = new WordDocument(true, $title, $title, $this->t->get('page'));
        $word->paragraph($title, 'Title');
        $word->paragraph('مستند مثال من بيانات العرض. لا يحتوي على بيانات حقيقية.');
        $word->table([['البند', 'الحالة'], ['الإعداد', 'مكتمل'], ['المراجعة', 'مكتملة']]);
        return UploadedDocument::keep($word->bytes(), 'docx', $folder);
    }

    /** Uploads only arrive through the browser, so the file of the follow-up just written is added here. */
    private function attach(string $table, string $folder, string $title): void
    {
        $this->pdo->prepare("UPDATE $table SET file_name = ?, file_path = ? ORDER BY id DESC LIMIT 1")->execute(["$title.docx", $this->file($title, $folder)]);
    }
}
