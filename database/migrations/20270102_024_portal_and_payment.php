<?php

declare(strict_types=1);

// Universities shown on the public entry page, and the settings of the payment provider.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS portal_universities (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name_ar VARCHAR(255) NOT NULL,
        name_en VARCHAR(255) NOT NULL DEFAULT '',
        address VARCHAR(190) NOT NULL,
        is_listed TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_portal_address (address)
    ) $options");
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_settings (
        id TINYINT NOT NULL PRIMARY KEY,
        is_enabled TINYINT(1) NOT NULL DEFAULT 0,
        provider VARCHAR(20) NOT NULL DEFAULT '',
        provider_name VARCHAR(100) NOT NULL DEFAULT '',
        mode ENUM('test','live') NOT NULL DEFAULT 'test',
        currency CHAR(3) NOT NULL DEFAULT 'SAR',
        test_public_key VARCHAR(500) NULL,
        test_secret_key TEXT NULL,
        test_webhook_secret TEXT NULL,
        live_public_key VARCHAR(500) NULL,
        live_secret_key TEXT NULL,
        live_webhook_secret TEXT NULL,
        updated_by_name VARCHAR(150) NOT NULL DEFAULT '',
        updated_at DATETIME NULL
    ) $options");
};
