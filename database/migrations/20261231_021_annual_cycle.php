<?php

declare(strict_types=1);

// Improvement plan of each academic year with its follow-up, and the annual program report.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    // An action belongs to the year in which it is carried out. source_ref names the result behind it, for example kpi:12.
    $pdo->exec("CREATE TABLE IF NOT EXISTS improvement_actions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        program_specification_id INT NOT NULL,
        cycle_id INT NOT NULL,
        source_type VARCHAR(30) NOT NULL,
        source_ref VARCHAR(60) NULL,
        substandard_id INT NULL,
        title VARCHAR(200) NOT NULL,
        reason TEXT NULL,
        target VARCHAR(500) NOT NULL,
        owner_user_id INT NULL,
        due_date DATE NOT NULL,
        state ENUM('Open','Done','Verified','Cancelled','Carried') NOT NULL DEFAULT 'Open',
        percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
        carried_from_id INT NULL,
        created_by_user_id INT NULL,
        created_by_name VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY ix_improvement_owner (owner_user_id, state),
        UNIQUE KEY uq_improvement_carried (carried_from_id),
        CONSTRAINT fk_improvement_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE CASCADE,
        CONSTRAINT fk_improvement_cycle FOREIGN KEY (cycle_id) REFERENCES criterion_cycles(id) ON DELETE CASCADE,
        CONSTRAINT fk_improvement_criterion FOREIGN KEY (substandard_id) REFERENCES substandards(id) ON DELETE SET NULL,
        CONSTRAINT fk_improvement_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_improvement_carried FOREIGN KEY (carried_from_id) REFERENCES improvement_actions(id) ON DELETE SET NULL,
        CONSTRAINT fk_improvement_creator FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS improvement_action_updates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        action_id INT NOT NULL,
        kind VARCHAR(20) NOT NULL,
        percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
        note VARCHAR(2000) NULL,
        file_name VARCHAR(255) NULL,
        file_path VARCHAR(255) NULL,
        user_id INT NULL,
        user_name VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_improvement_update FOREIGN KEY (action_id) REFERENCES improvement_actions(id) ON DELETE CASCADE,
        CONSTRAINT fk_improvement_update_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS annual_reports (
        id INT AUTO_INCREMENT PRIMARY KEY,
        program_specification_id INT NOT NULL,
        cycle_id INT NOT NULL,
        status ENUM('Draft','Approved') NOT NULL DEFAULT 'Draft',
        revision INT NOT NULL DEFAULT 1,
        updated_by_name VARCHAR(150) NULL,
        updated_at DATETIME NULL,
        meeting_id INT NULL,
        meeting_label VARCHAR(500) NULL,
        meeting_date DATE NULL,
        decision_reference VARCHAR(100) NULL,
        approved_by_name VARCHAR(150) NULL,
        approved_at DATETIME NULL,
        evidence_item_id INT NULL,
        UNIQUE KEY uq_annual_report (program_specification_id, cycle_id),
        CONSTRAINT fk_annual_report_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE CASCADE,
        CONSTRAINT fk_annual_report_cycle FOREIGN KEY (cycle_id) REFERENCES criterion_cycles(id) ON DELETE CASCADE,
        CONSTRAINT fk_annual_report_meeting FOREIGN KEY (meeting_id) REFERENCES committee_meetings(id) ON DELETE SET NULL,
        CONSTRAINT fk_annual_report_evidence FOREIGN KEY (evidence_item_id) REFERENCES evidence_items(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS annual_report_sections (
        report_id INT NOT NULL,
        section_key VARCHAR(30) NOT NULL,
        body MEDIUMTEXT NOT NULL,
        PRIMARY KEY (report_id, section_key),
        CONSTRAINT fk_annual_section_report FOREIGN KEY (report_id) REFERENCES annual_reports(id) ON DELETE CASCADE
    ) $options");
};
