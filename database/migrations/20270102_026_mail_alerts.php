<?php

declare(strict_types=1);

// The mail server, each person's choice, and one line per person and day so that nobody is written to twice.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS mail_settings (
        id TINYINT NOT NULL PRIMARY KEY,
        is_enabled TINYINT(1) NOT NULL DEFAULT 0,
        host VARCHAR(190) NOT NULL DEFAULT '',
        port SMALLINT UNSIGNED NOT NULL DEFAULT 587,
        security ENUM('tls','ssl','none') NOT NULL DEFAULT 'tls',
        username VARCHAR(190) NOT NULL DEFAULT '',
        password TEXT NULL,
        from_address VARCHAR(190) NOT NULL DEFAULT '',
        from_name VARCHAR(150) NOT NULL DEFAULT '',
        language CHAR(2) NOT NULL DEFAULT 'ar',
        send_days VARCHAR(13) NOT NULL DEFAULT '0,1,2,3,4',
        send_hour TINYINT UNSIGNED NOT NULL DEFAULT 7,
        platform_address VARCHAR(190) NOT NULL DEFAULT '',
        updated_by_name VARCHAR(150) NOT NULL DEFAULT '',
        updated_at DATETIME NULL,
        checked_at DATETIME NULL,
        problem VARCHAR(40) NULL,
        problem_at DATETIME NULL
    ) $options");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mail_preferences (
        user_id INT NOT NULL PRIMARY KEY,
        rhythm ENUM('days','week','off') NOT NULL DEFAULT 'days',
        language CHAR(2) NOT NULL DEFAULT 'ar',
        updated_at DATETIME NOT NULL,
        CONSTRAINT fk_mail_preference_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) $options");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mail_log (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        mail_date DATE NOT NULL,
        status ENUM('sending','sent','failed','nothing') NOT NULL,
        item_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
        problem VARCHAR(40) NULL,
        tried_at DATETIME NOT NULL,
        UNIQUE KEY uq_mail_day (user_id, mail_date),
        KEY idx_mail_date (mail_date),
        CONSTRAINT fk_mail_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) $options");
};
