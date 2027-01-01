<?php
require_once "auth_check.php";
require_once "role_check.php";

requireRole(["Admin", "Quality Coordinator", "Program Leader", "Reviewer"]);

// ===============================
// CSV filename
// ===============================
$filename = "study_plan_course_template_" . date("Y-m-d_H-i-s") . ".csv";

// ===============================
// Output headers
// ===============================
header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// UTF-8 BOM for Arabic support in Excel
echo "\xEF\xBB\xBF";

$output = fopen("php://output", "w");

// ===============================
// Header row - must match upload_study_plan_courses_csv.php
// ===============================
fputcsv($output, [
    "course_sequence",
    "semester_no",
    "course_code_ar",
    "course_name_ar",
    "course_code_en",
    "course_name_en",
    "credit_hours",
    "course_requirement_type",
    "teaching_mode",
    "course_activity",

    "credit_theory",
    "credit_practical",
    "credit_studio",
    "credit_training",
    "credit_graduation_project",
    "credit_seminar",
    "credit_clinical_training",
    "credit_educational_applications",
    "credit_clinical_simulation",
    "credit_other",

    "contact_theory",
    "contact_practical",
    "contact_studio",
    "contact_training",
    "contact_graduation_project",
    "contact_seminar",
    "contact_clinical_training",
    "contact_educational_applications",
    "contact_clinical_simulation",
    "contact_other",

    "prerequisite_1_name",
    "prerequisite_2_name",
    "prerequisite_1_code",
    "prerequisite_2_code",
    "prerequisite_other",

    "responsible_department",
    "course_description",
    "track_name",
    "exit_point",
    "notes"
]);

// ===============================
// Sample row 1
// ===============================
fputcsv($output, [
    "1",
    "1",
    "INT101",
    "مدخل إلى التخصص",
    "INT101",
    "Introduction to the Field",
    "2",
    "College Required Course",
    "Face-to-face",
    "Theory",

    "2",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",

    "2",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",

    "",
    "",
    "",
    "",
    "",

    "Department name",
    "Introduces the field, its main concepts and its terms.",
    "",
    "",
    "Sample row. Replace with actual study plan data."
]);

// ===============================
// Sample row 2
// ===============================
fputcsv($output, [
    "2",
    "1",
    "RES101",
    "مهارات البحث",
    "RES101",
    "Research Skills",
    "3",
    "College Required Course",
    "Face-to-face",
    "Theory",

    "3",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",

    "3",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",

    "",
    "",
    "",
    "",
    "",

    "Department name",
    "Students learn to find, assess and present information.",
    "",
    "",
    "Sample row. Replace with actual study plan data."
]);

// ===============================
// Sample row 3 with prerequisite
// ===============================
fputcsv($output, [
    "3",
    "3",
    "SPC201",
    "مقرر تخصصي",
    "SPC201",
    "Specialized Course",
    "3",
    "Program Required Course",
    "Face-to-face",
    "Theory",

    "3",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",

    "3",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",
    "0",

    "Introduction to the Field",
    "",
    "INT101",
    "",
    "",

    "Department name",
    "Applies the main concepts of the field to practical cases.",
    "",
    "",
    "Sample row with prerequisite."
]);

fclose($output);
exit;