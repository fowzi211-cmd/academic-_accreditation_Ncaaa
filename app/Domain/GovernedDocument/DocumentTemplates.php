<?php

declare(strict_types=1);

namespace QualitySystem\Domain\GovernedDocument;

/** Starting points for new documents. General wording only: nothing here belongs to one institution. */
final class DocumentTemplates
{
    /** Each section: [Arabic heading, English heading, Arabic guidance, English guidance]. */
    private const TEMPLATES = [
        'policy_general' => ['type' => 'policy', 'months' => 24, 'name' => ['سياسة عامة', 'General policy'], 'description' => ['هيكل يصلح لأي سياسة.', 'A structure that fits any policy.'], 'title' => ['', ''], 'sections' => [
            ['الغرض', 'Purpose', 'لماذا وُضعت هذه الوثيقة، وما المشكلة أو الحاجة التي تعالجها.', 'Why this document exists and what need it meets.'],
            ['نطاق التطبيق', 'Scope', 'من وما تنطبق عليه: الطلاب، أعضاء هيئة التدريس، المقررات، مواقع التدريب.', 'Who and what it covers: students, faculty, courses, training sites.'],
            ['التعريفات', 'Definitions', 'المصطلحات التي قد تُفهم بأكثر من معنى.', 'Terms that could be read in more than one way.'],
            ['نص السياسة', 'Policy statement', 'القواعد الملزمة في بنود قصيرة يمكن التحقق من تطبيقها.', 'The binding rules, in short points that can be checked.'],
            ['إجراءات التنفيذ', 'Procedures', 'الخطوات بالترتيب، ولكل خطوة مسؤول وموعد.', 'The steps in order, each with an owner and a deadline.'],
            ['المسؤوليات', 'Responsibilities', 'جدول: المهمة | المسؤول | الموعد.', 'A table: task | owner | deadline.'],
            ['المتابعة وقياس الالتزام', 'Monitoring and compliance', 'كيف يُعرف أن الوثيقة مطبقة: المؤشر، ومصدر البيانات، ودورية القياس.', 'How you know it is applied: indicator, data source and frequency.'],
            ['السجلات والشواهد', 'Records and evidence', 'ما الذي يُحفظ لإثبات التطبيق، وأين، ومدة الحفظ.', 'What is kept to prove it was applied, where, and for how long.'],
            ['الوثائق المرتبطة', 'Related documents', 'اللوائح والسياسات والنماذج ذات الصلة.', 'Related regulations, policies and forms.'],
        ]],
        'policy_assessment' => ['type' => 'policy', 'months' => 24, 'name' => ['سياسة تقييم الطلاب', 'Student assessment policy'], 'description' => ['بناء التقييم وتصحيحه ومراجعته والتظلم منه.', 'Design, marking, moderation and appeals.'], 'title' => ['سياسة تقييم الطلاب', 'Student assessment policy'], 'sections' => [
            ['الغرض', 'Purpose', 'لماذا وُضعت هذه الوثيقة، وما المشكلة أو الحاجة التي تعالجها.', 'Why this document exists and what need it meets.'],
            ['نطاق التطبيق', 'Scope', 'من وما تنطبق عليه: الطلاب، أعضاء هيئة التدريس، المقررات، مواقع التدريب.', 'Who and what it covers: students, faculty, courses, training sites.'],
            ['مواءمة التقييم مع مخرجات التعلم', 'Alignment with learning outcomes', 'كيف يُربط كل تقييم بمخرجات المقرر، ومن يراجع الربط.', 'How each assessment is linked to course outcomes and who checks it.'],
            ['إعداد الاختبارات ومراجعتها', 'Preparing and reviewing exams', 'المواصفات، والمراجعة قبل التطبيق، والسرية.', 'Blueprints, review before use, and security.'],
            ['التصحيح والتحقق من الدرجات', 'Marking and verification', 'معايير التصحيح والعينات التي يعاد تصحيحها.', 'Marking criteria and samples that are second-marked.'],
            ['التغذية الراجعة للطلاب', 'Feedback to students', 'ما يُقدَّم للطالب ومتى.', 'What students receive and when.'],
            ['التظلم من الدرجات', 'Grade appeals', 'المدة والجهة والخطوات.', 'Time limit, body and steps.'],
            ['المسؤوليات', 'Responsibilities', 'جدول: المهمة | المسؤول | الموعد.', 'A table: task | owner | deadline.'],
            ['المتابعة وقياس الالتزام', 'Monitoring and compliance', 'كيف يُعرف أن الوثيقة مطبقة: المؤشر، ومصدر البيانات، ودورية القياس.', 'How you know it is applied: indicator, data source and frequency.'],
            ['السجلات والشواهد', 'Records and evidence', 'ما الذي يُحفظ لإثبات التطبيق، وأين، ومدة الحفظ.', 'What is kept to prove it was applied, where, and for how long.'],
        ]],
        'policy_integrity' => ['type' => 'policy', 'months' => 24, 'name' => ['سياسة النزاهة الأكاديمية', 'Academic integrity policy'], 'description' => ['المخالفات والتحقق منها والتوعية بها.', 'Misconduct, verification and awareness.'], 'title' => ['سياسة النزاهة الأكاديمية', 'Academic integrity policy'], 'sections' => [
            ['الغرض', 'Purpose', 'لماذا وُضعت هذه الوثيقة، وما المشكلة أو الحاجة التي تعالجها.', 'Why this document exists and what need it meets.'],
            ['نطاق التطبيق', 'Scope', 'من وما تنطبق عليه: الطلاب، أعضاء هيئة التدريس، المقررات، مواقع التدريب.', 'Who and what it covers: students, faculty, courses, training sites.'],
            ['صور المخالفات', 'Types of misconduct', 'الغش، والانتحال، والتلفيق، واستخدام الذكاء الاصطناعي دون إذن.', 'Cheating, plagiarism, fabrication and unauthorised use of AI.'],
            ['الوقاية والتوعية', 'Prevention and awareness', 'ما يُعرَّف به الطلاب ومتى، وأدوات كشف التشابه.', 'What students are told and when, and similarity tools.'],
            ['التعامل مع الاشتباه', 'Handling suspected cases', 'من يبلّغ، وكيف يُسمع الطالب، ومن يقرر.', 'Who reports, how the student is heard and who decides.'],
            ['المسؤوليات', 'Responsibilities', 'جدول: المهمة | المسؤول | الموعد.', 'A table: task | owner | deadline.'],
            ['المتابعة وقياس الالتزام', 'Monitoring and compliance', 'كيف يُعرف أن الوثيقة مطبقة: المؤشر، ومصدر البيانات، ودورية القياس.', 'How you know it is applied: indicator, data source and frequency.'],
            ['السجلات والشواهد', 'Records and evidence', 'ما الذي يُحفظ لإثبات التطبيق، وأين، ومدة الحفظ.', 'What is kept to prove it was applied, where, and for how long.'],
        ]],
        'policy_advising' => ['type' => 'policy', 'months' => 24, 'name' => ['سياسة الإرشاد الأكاديمي', 'Academic advising policy'], 'description' => ['توزيع الطلاب ومتابعتهم وحالات التعثر.', 'Allocation, follow-up and students at risk.'], 'title' => ['سياسة الإرشاد الأكاديمي', 'Academic advising policy'], 'sections' => [
            ['الغرض', 'Purpose', 'لماذا وُضعت هذه الوثيقة، وما المشكلة أو الحاجة التي تعالجها.', 'Why this document exists and what need it meets.'],
            ['نطاق التطبيق', 'Scope', 'من وما تنطبق عليه: الطلاب، أعضاء هيئة التدريس، المقررات، مواقع التدريب.', 'Who and what it covers: students, faculty, courses, training sites.'],
            ['توزيع الطلاب على المرشدين', 'Allocating students to advisors', 'العدد لكل مرشد وموعد التوزيع.', 'Students per advisor and timing.'],
            ['الساعات الإرشادية والتواصل', 'Advising hours and contact', 'الحد الأدنى للقاءات وطرق التواصل.', 'Minimum meetings and contact channels.'],
            ['الطلاب المتعثرون', 'Students at risk', 'كيف يُكتشف التعثر، وخطة الدعم، والتصعيد.', 'How risk is detected, the support plan and escalation.'],
            ['المسؤوليات', 'Responsibilities', 'جدول: المهمة | المسؤول | الموعد.', 'A table: task | owner | deadline.'],
            ['المتابعة وقياس الالتزام', 'Monitoring and compliance', 'كيف يُعرف أن الوثيقة مطبقة: المؤشر، ومصدر البيانات، ودورية القياس.', 'How you know it is applied: indicator, data source and frequency.'],
            ['السجلات والشواهد', 'Records and evidence', 'ما الذي يُحفظ لإثبات التطبيق، وأين، ومدة الحفظ.', 'What is kept to prove it was applied, where, and for how long.'],
        ]],
        'regulation_committee' => ['type' => 'regulation', 'months' => 24, 'name' => ['لائحة عمل لجنة', 'Committee terms of reference'], 'description' => ['مهام اللجنة وتشكيلها ونصابها.', 'Mandate, membership and quorum.'], 'title' => ['', ''], 'sections' => [
            ['الغرض', 'Purpose', 'لماذا وُضعت هذه الوثيقة، وما المشكلة أو الحاجة التي تعالجها.', 'Why this document exists and what need it meets.'],
            ['المهام والصلاحيات', 'Mandate and authority', 'ما تقرره اللجنة وما توصي به.', 'What it decides and what it recommends.'],
            ['التشكيل ومدة العضوية', 'Membership and term', 'الأعضاء وصفاتهم، ومشاركة الطلاب وجهات التوظيف.', 'Members and their roles, including students and employers.'],
            ['الاجتماعات والنصاب', 'Meetings and quorum', 'عدد الاجتماعات والنصاب وطريقة التصويت.', 'Frequency, quorum and voting.'],
            ['المحاضر ومتابعة التوصيات', 'Minutes and follow-up', 'موعد إصدار المحضر ومن يتابع التنفيذ.', 'When minutes are issued and who follows up.'],
            ['الوثائق المرتبطة', 'Related documents', 'اللوائح والسياسات والنماذج ذات الصلة.', 'Related regulations, policies and forms.'],
        ]],
        'manual_quality' => ['type' => 'manual', 'months' => 12, 'name' => ['دليل الجودة للبرنامج', 'Program quality manual'], 'description' => ['نظام الجودة ودورته السنوية.', 'The quality system and its annual cycle.'], 'title' => ['دليل الجودة', 'Quality manual'], 'sections' => [
            ['مقدمة الدليل', 'Introduction', 'لمن كُتب الدليل وكيف يُستخدم.', 'Who the manual is for and how to use it.'],
            ['الرسالة والأهداف', 'Mission and goals', 'رسالة البرنامج وأهدافه وارتباطها برسالة الكلية.', 'Program mission and goals and their link to the college.'],
            ['هيكل الجودة', 'Quality structure', 'اللجان والأدوار وخطوط الرفع.', 'Committees, roles and reporting lines.'],
            ['الدورة السنوية للجودة', 'Annual quality cycle', 'جدول: النشاط | المسؤول | الموعد | المخرج.', 'A table: activity | owner | date | output.'],
            ['قياس مخرجات التعلم', 'Measuring learning outcomes', 'الطرق المباشرة وغير المباشرة وخطة القياس.', 'Direct and indirect methods and the plan.'],
            ['مؤشرات الأداء', 'Performance indicators', 'المؤشرات ومستهدفاتها ومصادر بياناتها.', 'Indicators, targets and data sources.'],
            ['الاستطلاعات وآراء المستفيدين', 'Surveys and stakeholder feedback', 'الاستطلاعات وموعدها وكيف تُستخدم نتائجها.', 'Which surveys, when, and how results are used.'],
            ['التحسين وإغلاق الحلقة', 'Improvement and closing the loop', 'من النتيجة إلى الإجراء إلى إعادة القياس.', 'From result to action to measuring again.'],
            ['السجلات والشواهد', 'Records and evidence', 'ما الذي يُحفظ لإثبات التطبيق، وأين، ومدة الحفظ.', 'What is kept to prove it was applied, where, and for how long.'],
            ['الوثائق المرتبطة', 'Related documents', 'اللوائح والسياسات والنماذج ذات الصلة.', 'Related regulations, policies and forms.'],
        ]],
        'manual_student' => ['type' => 'manual', 'months' => 12, 'name' => ['دليل الطالب', 'Student handbook'], 'description' => ['ما يحتاجه الطالب من القبول إلى التخرج.', 'What students need from admission to graduation.'], 'title' => ['دليل الطالب', 'Student handbook'], 'sections' => [
            ['كلمة ترحيبية', 'Welcome', 'كلمة قصيرة من قائد البرنامج.', 'A short message from the program leader.'],
            ['التعريف بالبرنامج', 'About the program', 'الرسالة والأهداف ومخرجات التعلم وفرص العمل.', 'Mission, goals, outcomes and careers.'],
            ['الخطة الدراسية', 'Study plan', 'المستويات والمقررات والساعات والمتطلبات السابقة.', 'Levels, courses, hours and prerequisites.'],
            ['التقييم والدرجات', 'Assessment and grades', 'نظام التقدير وشروط الاجتياز.', 'Grading system and pass requirements.'],
            ['الحضور والانضباط', 'Attendance and conduct', 'نسب الغياب وآثارها.', 'Absence limits and consequences.'],
            ['الإرشاد والدعم', 'Advising and support', 'المرشد والخدمات وطرق الوصول إليها.', 'Advisors, services and how to reach them.'],
            ['الحقوق والواجبات والشكاوى', 'Rights, duties and complaints', 'كيف يقدّم الطالب شكوى أو تظلمًا.', 'How to make a complaint or appeal.'],
            ['جهات التواصل', 'Contacts', 'جدول: الجهة | الغرض | وسيلة التواصل.', 'A table: office | purpose | contact.'],
        ]],
        'manual_faculty' => ['type' => 'manual', 'months' => 12, 'name' => ['دليل عضو هيئة التدريس', 'Faculty handbook'], 'description' => ['مهام العضو وأعمال الجودة المطلوبة منه.', 'Duties and required quality work.'], 'title' => ['دليل عضو هيئة التدريس', 'Faculty handbook'], 'sections' => [
            ['مقدمة الدليل', 'Introduction', 'لمن كُتب الدليل وكيف يُستخدم.', 'Who the manual is for and how to use it.'],
            ['المهام والمسؤوليات', 'Duties and responsibilities', 'التدريس والإرشاد والبحث وخدمة المجتمع.', 'Teaching, advising, research and community service.'],
            ['ملف المقرر', 'Course file', 'محتوياته وموعد تسليمه.', 'Its contents and when it is due.'],
            ['التقييم وتقرير المقرر', 'Assessment and course report', 'خطوات إعداد التقرير وموعده.', 'Steps and deadline for the report.'],
            ['التطوير المهني', 'Professional development', 'الفرص وطريقة الترشيح.', 'Opportunities and how to apply.'],
            ['تقويم الأداء', 'Performance evaluation', 'المعايير والمصادر والتظلم.', 'Criteria, sources and appeals.'],
            ['الوثائق المرتبطة', 'Related documents', 'اللوائح والسياسات والنماذج ذات الصلة.', 'Related regulations, policies and forms.'],
        ]],
        'manual_field' => ['type' => 'manual', 'months' => 12, 'name' => ['دليل التدريب الميداني', 'Field training manual'], 'description' => ['مواقع التدريب والإشراف والتقييم.', 'Sites, supervision and assessment.'], 'title' => ['دليل التدريب الميداني', 'Field training manual'], 'sections' => [
            ['الغرض', 'Purpose', 'لماذا وُضعت هذه الوثيقة، وما المشكلة أو الحاجة التي تعالجها.', 'Why this document exists and what need it meets.'],
            ['مخرجات التدريب', 'Training outcomes', 'المهارات المتوقعة وربطها بمخرجات البرنامج.', 'Expected skills and their link to program outcomes.'],
            ['اختيار مواقع التدريب', 'Choosing training sites', 'الشروط والاتفاقيات والتقييم الدوري.', 'Criteria, agreements and regular evaluation.'],
            ['مهام المشرفين', 'Supervisor duties', 'المشرف الأكاديمي ومشرف الموقع.', 'Academic and site supervisors.'],
            ['واجبات المتدرب', 'Trainee duties', 'الحضور والسلوك والسرية.', 'Attendance, conduct and confidentiality.'],
            ['السلامة وإدارة المخاطر', 'Safety and risk', 'المخاطر المتوقعة والتصرف عند الحوادث.', 'Expected risks and what to do in an incident.'],
            ['تقييم المتدرب', 'Trainee assessment', 'الأدوات والأوزان.', 'Tools and weights.'],
            ['السجلات والشواهد', 'Records and evidence', 'ما الذي يُحفظ لإثبات التطبيق، وأين، ومدة الحفظ.', 'What is kept to prove it was applied, where, and for how long.'],
        ]],
        'procedure_general' => ['type' => 'procedure', 'months' => 24, 'name' => ['إجراء عمل', 'Work procedure'], 'description' => ['خطوات عمل متكرر.', 'Steps for a recurring task.'], 'title' => ['', ''], 'sections' => [
            ['الغرض', 'Purpose', 'لماذا وُضعت هذه الوثيقة، وما المشكلة أو الحاجة التي تعالجها.', 'Why this document exists and what need it meets.'],
            ['نطاق التطبيق', 'Scope', 'من وما تنطبق عليه: الطلاب، أعضاء هيئة التدريس، المقررات، مواقع التدريب.', 'Who and what it covers: students, faculty, courses, training sites.'],
            ['المدخلات والمتطلبات', 'Inputs and requirements', 'ما يجب توفره قبل البدء.', 'What must be ready before starting.'],
            ['الخطوات', 'Steps', 'جدول: الخطوة | المسؤول | الموعد | المخرج.', 'A table: step | owner | deadline | output.'],
            ['الحالات الاستثنائية', 'Exceptions', 'ما يُعمل إذا تعذرت خطوة.', 'What to do when a step is not possible.'],
            ['السجلات والشواهد', 'Records and evidence', 'ما الذي يُحفظ لإثبات التطبيق، وأين، ومدة الحفظ.', 'What is kept to prove it was applied, where, and for how long.'],
        ]],
        'blank' => ['type' => 'form', 'months' => 24, 'name' => ['وثيقة فارغة', 'Blank document'], 'description' => ['نموذج أو ملف جاهز دون أقسام محددة.', 'A form or existing file with no set sections.'], 'title' => ['', ''], 'sections' => []],
    ];

    /** @return array<string, array> */
    public static function all(string $language): array
    {
        $i = $language === 'en' ? 1 : 0;
        return array_map(static fn(array $t): array => [
            'type' => $t['type'], 'review_months' => $t['months'], 'name' => $t['name'][$i], 'description' => $t['description'][$i], 'default_title' => $t['title'][$i],
            'sections' => array_map(static fn(array $s): array => ['heading' => $s[$i], 'body' => '', 'guidance' => $s[$i + 2]], $t['sections']),
        ], self::TEMPLATES);
    }

    public static function find(string $key, string $language): ?array
    {
        return self::all($language)[$key] ?? null;
    }
}
