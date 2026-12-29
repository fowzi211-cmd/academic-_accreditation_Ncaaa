<?php

declare(strict_types=1);

// Policies, manuals, regulations and procedures: versions, sections, meeting decisions and history.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS governed_documents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        doc_code VARCHAR(40) NOT NULL,
        doc_type ENUM('policy','manual','regulation','procedure','form') NOT NULL,
        language ENUM('ar','en') NOT NULL DEFAULT 'ar',
        program_specification_id INT NULL,
        owner_user_id INT NULL,
        review_cycle_months SMALLINT UNSIGNED NOT NULL DEFAULT 12,
        status ENUM('Active','Retired') NOT NULL DEFAULT 'Active',
        created_by_user_id INT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_governed_document_code (doc_code),
        KEY idx_governed_document_type (doc_type, status),
        CONSTRAINT fk_governed_document_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE RESTRICT,
        CONSTRAINT fk_governed_document_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_governed_document_creator FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS governed_document_versions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        document_id INT NOT NULL,
        version_major SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        version_minor SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        title VARCHAR(255) NOT NULL,
        status ENUM('Draft','In Review','Ready for Committee','Approved','Published','Superseded') NOT NULL DEFAULT 'Draft',
        change_summary TEXT NULL,
        change_reason TEXT NULL,
        prepared_by_user_id INT NULL,
        prepared_by_name VARCHAR(150) NULL,
        submitted_by_user_id INT NULL,
        reviewed_by_user_id INT NULL,
        reviewed_by_name VARCHAR(150) NULL,
        reviewed_at DATETIME NULL,
        effective_date DATE NULL,
        next_review_date DATE NULL,
        published_at DATETIME NULL,
        content_sha256 CHAR(64) NULL,
        content_revision INT UNSIGNED NOT NULL DEFAULT 1,
        file_original_name VARCHAR(255) NULL,
        file_storage_key VARCHAR(255) NULL,
        file_sha256 CHAR(64) NULL,
        file_mime VARCHAR(120) NULL,
        file_size BIGINT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_governed_version (document_id, version_major, version_minor),
        KEY idx_governed_version_status (status, next_review_date),
        CONSTRAINT fk_governed_version_document FOREIGN KEY (document_id) REFERENCES governed_documents(id) ON DELETE CASCADE,
        CONSTRAINT fk_governed_version_preparer FOREIGN KEY (prepared_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_governed_version_submitter FOREIGN KEY (submitted_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_governed_version_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS governed_document_sections (
        id INT AUTO_INCREMENT PRIMARY KEY,
        version_id INT NOT NULL,
        sort_order SMALLINT UNSIGNED NOT NULL,
        heading VARCHAR(255) NOT NULL,
        body MEDIUMTEXT NULL,
        guidance VARCHAR(1000) NULL,
        UNIQUE KEY uq_governed_section_order (version_id, sort_order),
        CONSTRAINT fk_governed_section_version FOREIGN KEY (version_id) REFERENCES governed_document_versions(id) ON DELETE CASCADE
    ) $options");

    // Meeting details are copied so that later edits to the meeting do not alter the approval record.
    $pdo->exec("CREATE TABLE IF NOT EXISTS governed_document_decisions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        version_id INT NOT NULL,
        meeting_id INT NOT NULL,
        committee_name VARCHAR(255) NOT NULL,
        meeting_title VARCHAR(255) NOT NULL,
        meeting_date DATE NOT NULL,
        present_count INT UNSIGNED NOT NULL,
        required_count INT UNSIGNED NOT NULL,
        decision ENUM('Approved','Returned') NOT NULL,
        decision_reference VARCHAR(100) NOT NULL,
        notes TEXT NULL,
        recorded_by_user_id INT NULL,
        recorded_by_name VARCHAR(150) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_governed_decision_version (version_id),
        CONSTRAINT fk_governed_decision_version FOREIGN KEY (version_id) REFERENCES governed_document_versions(id) ON DELETE CASCADE,
        CONSTRAINT fk_governed_decision_meeting FOREIGN KEY (meeting_id) REFERENCES committee_meetings(id) ON DELETE RESTRICT,
        CONSTRAINT fk_governed_decision_recorder FOREIGN KEY (recorded_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS governed_document_events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        document_id INT NOT NULL,
        version_id INT NULL,
        version_label VARCHAR(20) NULL,
        action VARCHAR(40) NOT NULL,
        note TEXT NULL,
        user_id INT NULL,
        user_name VARCHAR(150) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_governed_event_document (document_id, id),
        CONSTRAINT fk_governed_event_document FOREIGN KEY (document_id) REFERENCES governed_documents(id) ON DELETE CASCADE,
        CONSTRAINT fk_governed_event_version FOREIGN KEY (version_id) REFERENCES governed_document_versions(id) ON DELETE SET NULL,
        CONSTRAINT fk_governed_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");
};
