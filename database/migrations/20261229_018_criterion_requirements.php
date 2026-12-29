<?php

declare(strict_types=1);

// What each accreditation criterion needs, who is responsible, when it is due and what proves it.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS criterion_requirements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        substandard_id INT NOT NULL,
        catalogue_key VARCHAR(40) NULL,
        function_key VARCHAR(30) NOT NULL,
        kind ENUM('doc','file','check') NOT NULL,
        kind_detail VARCHAR(40) NOT NULL DEFAULT '',
        frequency ENUM('standing','annual') NOT NULL DEFAULT 'annual',
        due_phase ENUM('start','mid','end') NOT NULL DEFAULT 'end',
        title_ar VARCHAR(255) NOT NULL DEFAULT '',
        title_en VARCHAR(255) NOT NULL DEFAULT '',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_requirement_catalogue (catalogue_key),
        CONSTRAINT fk_requirement_criterion FOREIGN KEY (substandard_id) REFERENCES substandards(id) ON DELETE RESTRICT
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS criterion_cycles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        program_specification_id INT NOT NULL,
        label VARCHAR(20) NOT NULL,
        starts_on DATE NOT NULL,
        ends_on DATE NOT NULL,
        UNIQUE KEY uq_cycle_label (program_specification_id, label),
        CONSTRAINT fk_cycle_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE CASCADE
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS criterion_responsibilities (
        program_specification_id INT NOT NULL,
        function_key VARCHAR(30) NOT NULL,
        user_id INT NOT NULL,
        PRIMARY KEY (program_specification_id, function_key),
        CONSTRAINT fk_responsibility_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE CASCADE,
        CONSTRAINT fk_responsibility_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) $options");

    // period is empty for standing requirements and the cycle label for annual ones.
    $pdo->exec("CREATE TABLE IF NOT EXISTS criterion_requirement_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requirement_id INT NOT NULL,
        program_specification_id INT NOT NULL,
        period VARCHAR(20) NOT NULL DEFAULT '',
        owner_user_id INT NULL,
        due_date DATE NULL,
        not_applicable_reason VARCHAR(500) NULL,
        review_status ENUM('Accepted','Returned') NULL,
        review_note VARCHAR(1000) NULL,
        reviewed_by_user_id INT NULL,
        reviewed_by_name VARCHAR(150) NULL,
        reviewed_at DATETIME NULL,
        UNIQUE KEY uq_requirement_record (requirement_id, program_specification_id, period),
        CONSTRAINT fk_record_requirement FOREIGN KEY (requirement_id) REFERENCES criterion_requirements(id) ON DELETE RESTRICT,
        CONSTRAINT fk_record_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE CASCADE,
        CONSTRAINT fk_record_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_record_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS criterion_requirement_links (
        id INT AUTO_INCREMENT PRIMARY KEY,
        record_id INT NOT NULL,
        evidence_item_id INT NULL,
        governed_document_id INT NULL,
        added_by_user_id INT NULL,
        added_by_name VARCHAR(150) NULL,
        added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_link_evidence (record_id, evidence_item_id),
        UNIQUE KEY uq_link_document (record_id, governed_document_id),
        CONSTRAINT fk_link_record FOREIGN KEY (record_id) REFERENCES criterion_requirement_records(id) ON DELETE CASCADE,
        CONSTRAINT fk_link_evidence FOREIGN KEY (evidence_item_id) REFERENCES evidence_items(id) ON DELETE CASCADE,
        CONSTRAINT fk_link_document FOREIGN KEY (governed_document_id) REFERENCES governed_documents(id) ON DELETE CASCADE,
        CONSTRAINT fk_link_user FOREIGN KEY (added_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) $options");
};
