<?php

declare(strict_types=1);

// One cycle for every committee: formation, duties, meetings with quorum, votes and signed minutes, then follow-up of each decision.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $has = static fn(string $table, string $column): bool => in_array($column, $pdo->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN), true);

    if (!$has('committees', 'committee_kind')) $pdo->exec("ALTER TABLE committees
        ADD COLUMN program_specification_id INT NULL AFTER id,
        ADD COLUMN committee_kind VARCHAR(30) NOT NULL DEFAULT 'other' AFTER committee_type,
        ADD COLUMN vote_rule ENUM('present','cast') NOT NULL DEFAULT 'present' AFTER quorum_percent,
        ADD CONSTRAINT fk_committee_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE SET NULL");
    if (!$has('committee_members', 'member_name')) $pdo->exec("ALTER TABLE committee_members
        MODIFY staff_id INT NULL,
        ADD COLUMN user_id INT NULL AFTER staff_id,
        ADD COLUMN member_name VARCHAR(255) NOT NULL DEFAULT '' AFTER user_id,
        ADD COLUMN member_position VARCHAR(255) NULL AFTER member_name,
        ADD UNIQUE KEY uq_committee_member_user (committee_id, user_id),
        ADD CONSTRAINT fk_committee_member_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL");
    if (!$has('committee_meetings', 'minutes_sha256')) $pdo->exec("ALTER TABLE committee_meetings
        ADD COLUMN meeting_no INT NULL AFTER committee_id,
        ADD COLUMN guests VARCHAR(1000) NULL AFTER agenda,
        ADD COLUMN cancel_reason VARCHAR(1000) NULL,
        ADD COLUMN returned_note VARCHAR(1000) NULL,
        ADD COLUMN minutes_sha256 CHAR(64) NULL,
        ADD COLUMN submitted_by_user_id INT NULL,
        ADD COLUMN submitted_at DATETIME NULL,
        ADD COLUMN approved_by_user_id INT NULL,
        ADD COLUMN approved_by_name VARCHAR(150) NULL,
        ADD COLUMN approved_at DATETIME NULL,
        ADD COLUMN minutes_file_path VARCHAR(255) NULL,
        ADD COLUMN minutes_file_sha256 CHAR(64) NULL,
        ADD COLUMN signed_file_name VARCHAR(255) NULL,
        ADD COLUMN signed_file_path VARCHAR(255) NULL,
        ADD COLUMN evidence_item_id INT NULL,
        ADD CONSTRAINT fk_meeting_submitter FOREIGN KEY (submitted_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
        ADD CONSTRAINT fk_meeting_approver FOREIGN KEY (approved_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
        ADD CONSTRAINT fk_meeting_evidence FOREIGN KEY (evidence_item_id) REFERENCES evidence_items(id) ON DELETE SET NULL");
    if (!$has('committee_meeting_attendance', 'member_id')) $pdo->exec("ALTER TABLE committee_meeting_attendance
        MODIFY staff_id INT NULL,
        ADD COLUMN member_id INT NULL AFTER staff_id,
        ADD COLUMN member_name VARCHAR(255) NOT NULL DEFAULT '' AFTER member_id,
        ADD COLUMN member_role VARCHAR(100) NULL AFTER member_name,
        ADD COLUMN signed_sha256 CHAR(64) NULL AFTER signed_at,
        ADD UNIQUE KEY uq_meeting_member (meeting_id, member_id),
        ADD CONSTRAINT fk_attendance_member FOREIGN KEY (member_id) REFERENCES committee_members(id) ON DELETE SET NULL");

    $pdo->exec("CREATE TABLE IF NOT EXISTS committee_formations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        committee_id INT NOT NULL,
        academic_year VARCHAR(100) NULL,
        reference VARCHAR(255) NULL,
        decision_date DATE NULL,
        ends_on DATE NULL,
        file_name VARCHAR(255) NULL,
        file_path VARCHAR(255) NULL,
        evidence_item_id INT NULL,
        recorded_by_name VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_formation_committee FOREIGN KEY (committee_id) REFERENCES committees(id) ON DELETE CASCADE,
        CONSTRAINT fk_formation_evidence FOREIGN KEY (evidence_item_id) REFERENCES evidence_items(id) ON DELETE SET NULL
    ) $options");
    $pdo->exec("CREATE TABLE IF NOT EXISTS committee_duties (
        id INT AUTO_INCREMENT PRIMARY KEY,
        committee_id INT NOT NULL,
        sort_order INT NOT NULL,
        duty VARCHAR(1000) NOT NULL,
        substandard_id INT NULL,
        CONSTRAINT fk_duty_committee FOREIGN KEY (committee_id) REFERENCES committees(id) ON DELETE CASCADE,
        CONSTRAINT fk_duty_criterion FOREIGN KEY (substandard_id) REFERENCES substandards(id) ON DELETE SET NULL
    ) $options");

    if (!$has('committee_recommendations', 'state')) {
        $pdo->exec("ALTER TABLE committee_recommendations
            ADD COLUMN item_kind ENUM('Decision','Recommendation') NOT NULL DEFAULT 'Recommendation' AFTER committee_id,
            ADD COLUMN agenda_item_id INT NULL AFTER item_kind,
            ADD COLUMN vote_state ENUM('None','Open','Adopted','Not adopted') NOT NULL DEFAULT 'None',
            ADD COLUMN state ENUM('Draft','Authority','Open','Done','Verified','Rejected','Cancelled') NOT NULL DEFAULT 'Draft',
            ADD COLUMN responsible_user_id INT NULL AFTER responsible_staff_id,
            ADD COLUMN authority_name VARCHAR(255) NULL,
            ADD COLUMN authority_reference VARCHAR(255) NULL,
            ADD COLUMN authority_date DATE NULL,
            ADD COLUMN last_event VARCHAR(20) NULL,
            ADD KEY ix_recommendation_owner (responsible_user_id, state),
            ADD CONSTRAINT fk_recommendation_agenda FOREIGN KEY (agenda_item_id) REFERENCES committee_meeting_agenda_items(id) ON DELETE SET NULL,
            ADD CONSTRAINT fk_recommendation_owner FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE SET NULL");
        // Records made by the earlier pages continue in the new cycle.
        $pdo->exec("UPDATE committee_recommendations r LEFT JOIN program_staff s ON s.id = r.responsible_staff_id
            SET r.responsible_user_id = COALESCE((SELECT u.id FROM users u WHERE u.id = s.user_id), (SELECT MIN(u.id) FROM users u WHERE u.email = s.email)),
                r.vote_state = IF(r.approval_stage = 'Approved', 'Adopted', 'None'),
                r.state = CASE WHEN r.status IN ('Completed','Closed') THEN 'Verified' WHEN r.status = 'Cancelled' THEN 'Cancelled' WHEN r.status = 'Rejected' OR r.approval_stage = 'Rejected' THEN 'Rejected' ELSE 'Open' END");
        $pdo->exec("INSERT INTO committee_recommendations (committee_id, item_kind, recommendation_text, responsible_user_id, target_date, state, followup_notes)
            SELECT t.committee_id, 'Decision', CONCAT_WS('\n', t.task_title, NULLIF(t.task_description, '')), COALESCE((SELECT u.id FROM users u WHERE u.id = s.user_id), (SELECT MIN(u.id) FROM users u WHERE u.email = s.email)), t.due_date, 'Open', t.notes
            FROM committee_tasks t LEFT JOIN program_staff s ON s.id = t.assigned_to_staff_id WHERE t.linked_task_id IS NULL AND COALESCE(t.status, '') NOT IN ('Completed','Closed','Cancelled')");
        $pdo->exec("UPDATE committees SET committee_kind = CASE WHEN committee_type LIKE '%advis%' OR committee_name LIKE '%advis%' OR committee_name LIKE '%استشاري%' THEN 'advisory' WHEN committee_type LIKE '%quality%' OR committee_name LIKE '%quality%' OR committee_name LIKE '%جودة%' THEN 'quality' ELSE 'other' END");
        $pdo->exec("INSERT INTO committee_formations (committee_id, academic_year, reference, decision_date) SELECT id, academic_year, formation_reference, formation_date FROM committees WHERE formation_reference IS NOT NULL OR formation_date IS NOT NULL");
        foreach (['chair_staff_id' => 'Chair', 'secretary_staff_id' => 'Secretary'] as $column => $role) $pdo->exec("INSERT INTO committee_members (committee_id, staff_id, member_role) SELECT c.id, c.$column, '$role' FROM committees c JOIN program_staff s ON s.id = c.$column ON DUPLICATE KEY UPDATE member_role = VALUES(member_role)");
        $pdo->exec("UPDATE committee_members m JOIN program_staff s ON s.id = m.staff_id SET m.member_name = s.full_name, m.member_position = s.academic_rank");
        $pdo->exec("UPDATE committee_members SET member_role = CASE WHEN member_role IN ('Chair','Secretary','Deputy') THEN member_role WHEN member_role LIKE '%chair%' OR member_role LIKE '%head%' THEN 'Chair' WHEN member_role LIKE '%secretary%' THEN 'Secretary' ELSE 'Member' END");
        // One account per committee: the first matching member keeps it.
        $pdo->exec("UPDATE committee_members m JOIN (SELECT MIN(x.id) id, u.id user_id FROM committee_members x JOIN program_staff s ON s.id = x.staff_id JOIN users u ON (u.id = s.user_id OR (s.user_id IS NULL AND u.email = s.email)) GROUP BY x.committee_id, u.id) f ON f.id = m.id SET m.user_id = f.user_id");
        $pdo->exec("UPDATE committee_meeting_attendance a JOIN committee_meetings g ON g.id = a.meeting_id LEFT JOIN program_staff s ON s.id = a.staff_id LEFT JOIN committee_members m ON m.committee_id = g.committee_id AND m.staff_id = a.staff_id
            SET a.member_id = m.id, a.member_role = m.member_role, a.member_name = COALESCE(s.full_name, a.signature_name, ''), a.attendance_status = CASE WHEN a.attendance_status IN ('Present','Online','Absent','Excused','Invited') THEN a.attendance_status WHEN a.attendance_status = 'Late' THEN 'Present' ELSE 'Absent' END");
        $pdo->exec("UPDATE committee_meetings SET status = CASE WHEN status = 'Cancelled' THEN 'Cancelled' WHEN minutes_approved = 1 THEN 'Closed' WHEN meeting_date < CURDATE() THEN 'Held' ELSE 'Scheduled' END");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS committee_votes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        recommendation_id INT NOT NULL,
        attendance_id INT NOT NULL,
        vote ENUM('For','Against','Abstain') NOT NULL,
        own TINYINT(1) NOT NULL DEFAULT 0,
        recorded_by_user_id INT NULL,
        recorded_by_name VARCHAR(150) NOT NULL DEFAULT '',
        voted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_committee_vote (recommendation_id, attendance_id),
        CONSTRAINT fk_vote_recommendation FOREIGN KEY (recommendation_id) REFERENCES committee_recommendations(id) ON DELETE CASCADE,
        CONSTRAINT fk_vote_attendance FOREIGN KEY (attendance_id) REFERENCES committee_meeting_attendance(id) ON DELETE CASCADE,
        CONSTRAINT fk_vote_recorder FOREIGN KEY (recorded_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");
    $pdo->exec("CREATE TABLE IF NOT EXISTS committee_recommendation_updates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        recommendation_id INT NOT NULL,
        kind VARCHAR(20) NOT NULL,
        note VARCHAR(2000) NULL,
        file_name VARCHAR(255) NULL,
        file_path VARCHAR(255) NULL,
        user_id INT NULL,
        user_name VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_recommendation_update FOREIGN KEY (recommendation_id) REFERENCES committee_recommendations(id) ON DELETE CASCADE,
        CONSTRAINT fk_recommendation_update_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");
};
