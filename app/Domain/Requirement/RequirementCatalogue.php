<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Requirement;

/**
 * Suggested requirements for each accreditation criterion, in our own words.
 * They are a starting point that the program edits, not the accreditation body's official list.
 */
final class RequirementCatalogue
{
    /** criterion code => [Arabic short title, English short title] */
    private const CRITERIA = [
        '1-1-1' => ['اتساق الرسالة والأهداف', 'Mission and goals'],
        '1-1-2' => ['كفاية الكادر الإداري والفني وصلاحياته', 'Administrative and technical staff'],
        '1-1-3' => ['المناخ التنظيمي الداعم', 'Supportive climate'],
        '1-1-4' => ['متابعة تحقق الأهداف', 'Monitoring goals'],
        '1-1-5' => ['النزاهة والعدالة والمساواة', 'Integrity, fairness and equality'],
        '1-1-6' => ['مشاركة المختصين والمهنيين', 'Views of specialists'],
        '1-1-7' => ['إتاحة المعلومات للجمهور', 'Public information'],
        '1-1-8' => ['الأمانة العلمية والملكية الفكرية', 'Scientific integrity and ethics'],
        '1-1-9' => ['تطبيق اللوائح والتظلمات', 'Regulations and grievances'],
        '1-2-1' => ['نظام الجودة', 'Quality system'],
        '1-2-2' => ['تحليل المؤشرات واستخدامها', 'KPI analysis'],
        '1-2-3' => ['التقويم الشامل وخطط التحسين', 'Periodic evaluation'],
        '2-1-1' => ['مخرجات التعلم وارتباطها بالرسالة', 'Learning outcomes and mission'],
        '2-1-2' => ['توافق المخرجات مع الإطار الوطني', 'Alignment with the national framework'],
        '2-1-3' => ['مخرجات المسارات', 'Outcomes for tracks'],
        '2-1-4' => ['قياس مخرجات التعلم', 'Measuring outcomes'],
        '2-1-5' => ['استراتيجية التعليم والتقويم', 'Teaching and assessment strategy'],
        '2-2-1' => ['تصميم المنهج ومراجعته', 'Curriculum design and review'],
        '2-2-2' => ['توازن الخطة الدراسية', 'Balanced study plan'],
        '2-2-3' => ['متطلبات نقاط الخروج', 'Exit points'],
        '2-2-4' => ['مواءمة مخرجات المقررات والبرنامج', 'Course and program outcomes'],
        '2-2-5' => ['تنوع الاستراتيجيات وطرق التقويم', 'Varied strategies and methods'],
        '2-2-6' => ['التدريب الميداني', 'Field training'],
        '2-2-7' => ['توحيد التطبيق بين الشعب والمواقع', 'Uniform application'],
        '2-3-1' => ['متابعة تطبيق الاستراتيجيات', 'Monitoring teaching'],
        '2-3-2' => ['تدريب الأعضاء على التدريس والتقنية', 'Training in teaching and technology'],
        '2-3-3' => ['معلومات المقرر والتغذية الراجعة', 'Course information and feedback'],
        '2-3-4' => ['دعم التميز والابتكار', 'Teaching excellence'],
        '2-3-5' => ['التحقق من جودة التقييم', 'Assessment quality'],
        '2-3-6' => ['التحقق من أصالة أعمال الطلاب', 'Students\' own work'],
        '3-0-1' => ['معايير القبول والتسجيل والتخرج', 'Admission and graduation criteria'],
        '3-0-2' => ['المعلومات المقدمة للطلاب', 'Information for students'],
        '3-0-3' => ['الإرشاد الأكاديمي والنفسي', 'Advising and guidance'],
        '3-0-4' => ['رعاية الموهوبين والمتعثرين', 'Gifted and at-risk students'],
        '3-0-5' => ['الأنشطة اللاصفية', 'Extracurricular activities'],
        '3-0-6' => ['التواصل مع الخريجين', 'Alumni'],
        '3-0-7' => ['تقييم الخدمات ورضا الطلاب', 'Student satisfaction'],
        '4-0-1' => ['كفاية أعضاء هيئة التدريس', 'Enough faculty'],
        '4-0-2' => ['خبرات مهنية ممارسة', 'Professional practitioners'],
        '4-0-3' => ['النشاط الأكاديمي والبحثي', 'Academic and research activity'],
        '4-0-4' => ['المشاركة المجتمعية للأعضاء', 'Community partnership'],
        '4-0-5' => ['التطوير المهني', 'Professional development'],
        '4-0-6' => ['تقويم أداء الأعضاء', 'Performance evaluation'],
        '5-0-1' => ['كفاية مصادر التعلم', 'Learning resources'],
        '5-0-2' => ['التهيئة والدعم لاستخدام المصادر', 'Orientation and support'],
        '5-0-3' => ['الصحة والسلامة', 'Health and safety'],
        '5-0-4' => ['التقنية والتعليم الإلكتروني', 'Technology and e-learning'],
        '5-0-5' => ['تقييم المصادر والمرافق', 'Evaluating resources'],
    ];

    /** [key, criterion, function, kind, detail, frequency, due phase, Arabic title, English title] */
    private const REQUIREMENTS = [
        ['1-1-1.1', '1-1-1', 'leader', 'file', '', 'standing', 'start', 'وثيقة رسالة البرنامج وأهدافه المعتمدة', 'Approved program mission and goals'],
        ['1-1-1.2', '1-1-1', 'leader', 'file', '', 'standing', 'start', 'مصفوفة اتساق رسالة البرنامج مع رسالتي الكلية والجامعة', 'Matrix aligning the program mission with the college and university'],
        ['1-1-1.3', '1-1-1', 'quality', 'file', '', 'annual', 'end', 'نتائج استطلاع المستفيدين عن الرسالة والأهداف', 'Stakeholder survey results on the mission and goals'],
        ['1-1-2.1', '1-1-2', 'leader', 'file', '', 'standing', 'start', 'الهيكل التنظيمي المعتمد وخطوط الرفع', 'Approved organizational chart and reporting lines'],
        ['1-1-2.2', '1-1-2', 'leader', 'file', '', 'annual', 'start', 'قائمة الكادر الإداري والفني ومؤهلاتهم ومهامهم', 'List of administrative and technical staff with qualifications and duties'],
        ['1-1-2.3', '1-1-2', 'quality', 'doc', 'regulation', 'standing', 'start', 'لوائح عمل لجان البرنامج', 'Terms of reference for program committees'],
        ['1-1-3.1', '1-1-3', 'quality', 'file', '', 'annual', 'end', 'نتائج استطلاع رضا أعضاء هيئة التدريس والموظفين', 'Staff satisfaction survey results'],
        ['1-1-3.2', '1-1-3', 'leader', 'file', '', 'annual', 'end', 'إجراءات التحسين المتخذة بناءً على الاستطلاع', 'Improvement actions taken from the survey'],
        ['1-1-4.1', '1-1-4', 'leader', 'file', '', 'annual', 'start', 'الخطة التشغيلية السنوية للبرنامج', 'Annual operational plan'],
        ['1-1-4.2', '1-1-4', 'leader', 'file', '', 'annual', 'end', 'تقرير متابعة تنفيذ الخطة التشغيلية', 'Progress report on the operational plan'],
        ['1-1-4.3', '1-1-4', 'quality', 'check', 'committee_meetings', 'annual', 'end', 'جلسات اللجان المنعقدة خلال العام وحضورها', 'Committee meetings held during the year with attendance'],
        ['1-1-5.1', '1-1-5', 'leader', 'file', '', 'annual', 'end', 'ما يثبت تساوي الخدمات بين الشطرين والفروع', 'Proof of equal provision between sections and branches'],
        ['1-1-5.2', '1-1-5', 'quality', 'doc', 'policy', 'standing', 'start', 'سياسة العدالة وتكافؤ الفرص', 'Fairness and equal opportunity policy'],
        ['1-1-6.1', '1-1-6', 'quality', 'file', '', 'annual', 'start', 'قرار تشكيل اللجنة الاستشارية وأعضاؤها', 'Advisory committee formation and members'],
        ['1-1-6.2', '1-1-6', 'quality', 'file', '', 'annual', 'end', 'محاضر اللجنة الاستشارية وتوصياتها وما نُفذ منها', 'Advisory committee minutes, recommendations and follow-up'],
        ['1-1-7.1', '1-1-7', 'leader', 'file', '', 'annual', 'mid', 'رابط صفحة البرنامج أو صورها مع تاريخ التحديث', 'Program web page link or images with update date'],
        ['1-1-8.1', '1-1-8', 'quality', 'doc', 'policy', 'standing', 'start', 'سياسة النزاهة الأكاديمية والملكية الفكرية', 'Academic integrity and intellectual property policy'],
        ['1-1-8.2', '1-1-8', 'development', 'file', '', 'annual', 'end', 'سجل أنشطة التوعية بأخلاقيات البحث والسلوك', 'Records of awareness activities on research ethics and conduct'],
        ['1-1-9.1', '1-1-9', 'affairs', 'doc', 'procedure', 'standing', 'start', 'إجراءات الشكاوى والتظلمات والتأديب', 'Complaints, grievance and discipline procedures'],
        ['1-1-9.2', '1-1-9', 'affairs', 'file', '', 'annual', 'end', 'سجل الشكاوى والتظلمات ومعالجتها دون أسماء', 'Log of complaints and their handling, without names'],
        ['1-2-1.1', '1-2-1', 'quality', 'doc', 'manual', 'standing', 'start', 'دليل الجودة المعتمد', 'Approved quality manual'],
        ['1-2-1.2', '1-2-1', 'quality', 'file', '', 'annual', 'start', 'قرار تشكيل لجنة الجودة وأعضاؤها', 'Quality committee formation and members'],
        ['1-2-2.1', '1-2-2', 'quality', 'check', 'kpi_results', 'annual', 'end', 'نتائج مؤشرات الأداء للعام', 'KPI results for the year'],
        ['1-2-2.2', '1-2-2', 'quality', 'file', '', 'annual', 'end', 'تقرير تحليل المؤشرات والمقارنة المرجعية', 'KPI analysis and benchmarking report'],
        ['1-2-2.3', '1-2-2', 'leader', 'file', '', 'annual', 'end', 'محضر مناقشة النتائج وقرارات التحسين', 'Minutes discussing results and improvement decisions'],
        ['1-2-3.1', '1-2-3', 'leader', 'file', '', 'annual', 'end', 'التقرير السنوي للبرنامج', 'Annual program report'],
        ['1-2-3.2', '1-2-3', 'quality', 'file', '', 'annual', 'end', 'خطة التحسين وحالة تنفيذ إجراءاتها', 'Improvement plan and status of its actions'],
        ['2-1-1.1', '2-1-1', 'curriculum', 'check', 'plos', 'standing', 'start', 'مخرجات تعلم البرنامج في التوصيف', 'Program learning outcomes in the specification'],
        ['2-1-1.2', '2-1-1', 'curriculum', 'file', '', 'standing', 'start', 'مصفوفة المخرجات مع الرسالة وخصائص الخريجين', 'Matrix of outcomes with mission and graduate attributes'],
        ['2-1-2.1', '2-1-2', 'curriculum', 'file', '', 'standing', 'start', 'مصفوفة المخرجات مع الإطار الوطني للمؤهلات', 'Matrix of outcomes with the national qualifications framework'],
        ['2-1-2.2', '2-1-2', 'alumni', 'file', '', 'annual', 'mid', 'آراء جهات التوظيف في مخرجات البرنامج', 'Employer views on program outcomes'],
        ['2-1-3.1', '2-1-3', 'curriculum', 'file', '', 'standing', 'start', 'مخرجات التعلم لكل مسار', 'Learning outcomes for each track'],
        ['2-1-4.1', '2-1-4', 'assessment', 'file', '', 'standing', 'start', 'خطة قياس مخرجات التعلم وأدواتها ومستوياتها', 'Outcomes measurement plan, tools and performance levels'],
        ['2-1-4.2', '2-1-4', 'assessment', 'file', '', 'annual', 'end', 'تقرير نتائج قياس المخرجات والإجراءات', 'Outcomes results report and actions'],
        ['2-1-5.1', '2-1-5', 'curriculum', 'doc', 'policy', 'standing', 'start', 'استراتيجية التعليم والتعلم والتقويم المعتمدة', 'Approved teaching, learning and assessment strategy'],
        ['2-2-1.1', '2-2-1', 'curriculum', 'check', 'program_spec', 'standing', 'start', 'توصيف البرنامج المعتمد', 'Approved program specification'],
        ['2-2-1.2', '2-2-1', 'curriculum', 'file', '', 'annual', 'end', 'تقرير المراجعة الدورية للمنهج', 'Periodic curriculum review report'],
        ['2-2-2.1', '2-2-2', 'curriculum', 'check', 'study_plan', 'standing', 'start', 'الخطة الدراسية المعتمدة', 'Approved study plan'],
        ['2-2-2.2', '2-2-2', 'curriculum', 'check', 'course_specs', 'standing', 'start', 'توصيفات معتمدة لجميع مقررات الخطة', 'Approved specifications for all plan courses'],
        ['2-2-3.1', '2-2-3', 'curriculum', 'file', '', 'standing', 'start', 'متطلبات نقاط الخروج ومقارنتها ببرامج مماثلة', 'Exit point requirements compared with similar programs'],
        ['2-2-4.1', '2-2-4', 'curriculum', 'check', 'plo_map', 'standing', 'start', 'ربط مقررات الخطة بمخرجات البرنامج', 'Plan courses mapped to program outcomes'],
        ['2-2-4.2', '2-2-4', 'courses', 'check', 'clo_map', 'standing', 'start', 'ربط مخرجات المقررات بمخرجات البرنامج', 'Course outcomes linked to program outcomes'],
        ['2-2-5.1', '2-2-5', 'courses', 'file', '', 'annual', 'mid', 'عينة من ملفات المقررات تبين تنوع الطرق', 'Sample course files showing varied methods'],
        ['2-2-6.1', '2-2-6', 'training', 'doc', 'manual', 'standing', 'start', 'دليل التدريب الميداني', 'Field training manual'],
        ['2-2-6.2', '2-2-6', 'training', 'file', '', 'annual', 'start', 'اتفاقيات جهات التدريب وقائمة المواقع', 'Training agreements and list of sites'],
        ['2-2-6.3', '2-2-6', 'training', 'file', '', 'annual', 'end', 'تقرير تقييم التدريب والإشراف عليه', 'Report evaluating training and supervision'],
        ['2-2-7.1', '2-2-7', 'courses', 'file', '', 'annual', 'end', 'ما يثبت توحيد الخطة والتوصيفات والاختبارات بين الشعب', 'Proof of the same plan, specifications and exams across sections'],
        ['2-3-1.1', '2-3-1', 'courses', 'check', 'course_reports', 'annual', 'end', 'تقارير المقررات المعتمدة', 'Approved course reports'],
        ['2-3-1.2', '2-3-1', 'quality', 'file', '', 'annual', 'end', 'تقرير متابعة التزام الأعضاء باستراتيجيات التدريس', 'Report on staff use of the planned strategies'],
        ['2-3-2.1', '2-3-2', 'development', 'file', '', 'annual', 'end', 'سجل الورش والدورات والحضور', 'Records of workshops, courses and attendance'],
        ['2-3-3.1', '2-3-3', 'courses', 'file', '', 'annual', 'start', 'عينة من خطط المقررات المسلّمة للطلاب', 'Sample course plans given to students'],
        ['2-3-3.2', '2-3-3', 'quality', 'file', '', 'annual', 'end', 'نتائج استطلاعات الطلاب للمقررات', 'Student course survey results'],
        ['2-3-4.1', '2-3-4', 'development', 'file', '', 'annual', 'end', 'مبادرات التميز في التدريس وجوائزه', 'Teaching excellence initiatives and awards'],
        ['2-3-5.1', '2-3-5', 'assessment', 'doc', 'policy', 'standing', 'start', 'سياسة تقييم الطلاب والتحقق من جودته', 'Student assessment and moderation policy'],
        ['2-3-5.2', '2-3-5', 'assessment', 'file', '', 'annual', 'end', 'تقارير مراجعة الاختبارات وتحليل نتائجها', 'Exam review and results analysis reports'],
        ['2-3-6.1', '2-3-6', 'assessment', 'file', '', 'annual', 'end', 'تقارير كشف التشابه والإجراءات المتخذة', 'Similarity reports and actions taken'],
        ['3-0-1.1', '3-0-1', 'affairs', 'file', '', 'standing', 'start', 'معايير القبول والتحويل والتخرج المنشورة', 'Published admission, transfer and graduation criteria'],
        ['3-0-1.2', '3-0-1', 'affairs', 'file', '', 'annual', 'mid', 'إحصائية المقبولين والمحوّلين والخريجين', 'Statistics on admitted, transferred and graduated students'],
        ['3-0-2.1', '3-0-2', 'affairs', 'check', 'program_manual', 'standing', 'start', 'دليل البرنامج المعتمد', 'Approved program handbook'],
        ['3-0-2.2', '3-0-2', 'affairs', 'file', '', 'annual', 'start', 'سجل اللقاء التعريفي للطلاب الجدد', 'New student orientation record'],
        ['3-0-3.1', '3-0-3', 'advising', 'doc', 'policy', 'standing', 'start', 'سياسة الإرشاد الأكاديمي', 'Academic advising policy'],
        ['3-0-3.2', '3-0-3', 'advising', 'file', '', 'annual', 'start', 'توزيع الطلاب على المرشدين', 'Allocation of students to advisors'],
        ['3-0-3.3', '3-0-3', 'advising', 'file', '', 'annual', 'end', 'تقرير الإرشاد ومتابعة الحالات', 'Advising report and case follow-up'],
        ['3-0-4.1', '3-0-4', 'advising', 'file', '', 'annual', 'mid', 'خطة دعم المتعثرين ورعاية الموهوبين ونتائجها', 'Support plan for at-risk and gifted students, with results'],
        ['3-0-5.1', '3-0-5', 'activities', 'file', '', 'annual', 'start', 'خطة الأنشطة الطلابية', 'Student activity plan'],
        ['3-0-5.2', '3-0-5', 'activities', 'file', '', 'annual', 'end', 'تقرير الأنشطة والمشاركة فيها', 'Activity and participation report'],
        ['3-0-6.1', '3-0-6', 'alumni', 'file', '', 'annual', 'mid', 'قاعدة بيانات الخريجين المحدثة (ملخص دون بيانات شخصية)', 'Updated alumni database (summary without personal data)'],
        ['3-0-6.2', '3-0-6', 'alumni', 'file', '', 'annual', 'end', 'نتائج استطلاع الخريجين واستخدامها', 'Alumni survey results and their use'],
        ['3-0-7.1', '3-0-7', 'quality', 'file', '', 'annual', 'end', 'نتائج استطلاع رضا الطلاب عن البرنامج والخدمات', 'Student satisfaction results on the program and services'],
        ['3-0-7.2', '3-0-7', 'quality', 'file', '', 'annual', 'end', 'إجراءات التحسين المبنية على نتائج الطلاب', 'Improvements based on student results'],
        ['4-0-1.1', '4-0-1', 'leader', 'file', '', 'annual', 'start', 'قائمة الأعضاء ومؤهلاتهم ونسبة الطلاب إليهم في كل موقع', 'Faculty list, qualifications and student ratio at each site'],
        ['4-0-2.1', '4-0-2', 'leader', 'file', '', 'annual', 'start', 'قائمة الممارسين المهنيين المشاركين في التدريس', 'Practitioners who take part in teaching'],
        ['4-0-3.1', '4-0-3', 'development', 'file', '', 'annual', 'end', 'سجل النشر والمشاركات العلمية', 'Publications and scientific participation'],
        ['4-0-4.1', '4-0-4', 'activities', 'file', '', 'annual', 'end', 'سجل مشاركات الأعضاء في خدمة المجتمع', 'Staff community service records'],
        ['4-0-5.1', '4-0-5', 'development', 'file', '', 'annual', 'start', 'خطة التطوير المهني المبنية على الاحتياج', 'Needs-based professional development plan'],
        ['4-0-5.2', '4-0-5', 'development', 'file', '', 'annual', 'end', 'تقرير تنفيذ خطة التطوير', 'Report on the development plan'],
        ['4-0-6.1', '4-0-6', 'leader', 'doc', 'procedure', 'standing', 'start', 'إجراء تقويم أداء أعضاء هيئة التدريس', 'Faculty performance evaluation procedure'],
        ['4-0-6.2', '4-0-6', 'leader', 'file', '', 'annual', 'end', 'ملخص نتائج التقويم وإجراءات التحسين دون أسماء', 'Summary of evaluation results and actions, without names'],
        ['5-0-1.1', '5-0-1', 'resources', 'file', '', 'annual', 'start', 'حصر القاعات والمعامل ومصادر المكتبة', 'Inventory of classrooms, labs and library resources'],
        ['5-0-2.1', '5-0-2', 'resources', 'file', '', 'annual', 'start', 'سجل التهيئة والتدريب على استخدام المصادر', 'Orientation and training records for using resources'],
        ['5-0-3.1', '5-0-3', 'resources', 'doc', 'procedure', 'standing', 'start', 'إجراءات السلامة وإدارة المخلفات الخطرة', 'Safety and hazardous waste procedures'],
        ['5-0-3.2', '5-0-3', 'resources', 'file', '', 'annual', 'mid', 'تقارير فحص السلامة والتدريب عليها', 'Safety inspection and training reports'],
        ['5-0-4.1', '5-0-4', 'resources', 'file', '', 'annual', 'end', 'تقرير استخدام نظام التعليم الإلكتروني', 'E-learning system usage report'],
        ['5-0-5.1', '5-0-5', 'resources', 'file', '', 'annual', 'end', 'نتائج تقييم المصادر والمرافق وإجراءات التحسين', 'Evaluation of resources and facilities, with improvements'],
    ];

    private const STANDARDS = [
        'Program Management and Quality Assurance' => 'إدارة البرنامج وضمان جودته',
        'Teaching and Learning' => 'التعليم والتعلم',
        'Students' => 'الطلاب',
        'Teaching Staff' => 'هيئة التدريس',
        'Learning Resources, Facilities, and Equipment' => 'مصادر التعلم والمرافق والتجهيزات',
    ];

    /** "Standard 1 · Students" in the language of the page; a renamed standard keeps its own title. */
    public static function standardName(string $code, string $title, string $language, string $separator = ' · '): string
    {
        if ($language === 'ar') {
            $title = self::STANDARDS[trim($title)] ?? $title;
            $code = preg_replace('/^Standard (?=\d)/', 'المعيار ', $code) ?? $code;
        }
        return $code . $separator . $title;
    }

    public static function criterionTitle(string $code, string $language): ?string
    {
        return self::CRITERIA[$code][$language === 'en' ? 1 : 0] ?? null;
    }

    /** @return list<array<string,string>> */
    public static function requirements(): array
    {
        $names = ['catalogue_key', 'criterion', 'function_key', 'kind', 'kind_detail', 'frequency', 'due_phase', 'title_ar', 'title_en'];
        return array_map(static fn(array $row): array => array_combine($names, $row), self::REQUIREMENTS);
    }
}
