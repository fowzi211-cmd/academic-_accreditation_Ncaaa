<?php

declare(strict_types=1);

// Daily quality activities. Once used as proof, an activity points to the evidence item made from it.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS activities (
        id INT AUTO_INCREMENT PRIMARY KEY,
        program_specification_id INT NOT NULL,
        activity_date DATE NOT NULL,
        type_key VARCHAR(30) NOT NULL,
        title VARCHAR(200) NOT NULL,
        details TEXT NULL,
        participants INT NULL,
        substandard_id INT NULL,
        author_user_id INT NULL,
        author_name VARCHAR(150) NOT NULL DEFAULT '',
        decision ENUM('Noted','Returned') NULL,
        decision_note VARCHAR(1000) NULL,
        decided_by_user_id INT NULL,
        decided_by_name VARCHAR(150) NULL,
        decided_at DATETIME NULL,
        evidence_item_id INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY ix_activity_program_date (program_specification_id, activity_date),
        UNIQUE KEY uq_activity_evidence (evidence_item_id),
        CONSTRAINT fk_activity_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE CASCADE,
        CONSTRAINT fk_activity_criterion FOREIGN KEY (substandard_id) REFERENCES substandards(id) ON DELETE SET NULL,
        CONSTRAINT fk_activity_author FOREIGN KEY (author_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_activity_decider FOREIGN KEY (decided_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_activity_evidence FOREIGN KEY (evidence_item_id) REFERENCES evidence_items(id) ON DELETE SET NULL
    ) $options");

    $pdo->exec("CREATE TABLE IF NOT EXISTS activity_files (
        id INT AUTO_INCREMENT PRIMARY KEY,
        activity_id INT NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_activity_file FOREIGN KEY (activity_id) REFERENCES activities(id) ON DELETE CASCADE
    ) $options");
};
