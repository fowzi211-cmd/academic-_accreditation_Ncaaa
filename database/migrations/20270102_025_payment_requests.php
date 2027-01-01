<?php

declare(strict_types=1);

// Payment requests sent to universities and paid on the page of the payment provider.
return static function (PDO $pdo): void {
    $options = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    if (!in_array('public_address', $pdo->query('SHOW COLUMNS FROM payment_settings')->fetchAll(PDO::FETCH_COLUMN), true)) {
        $pdo->exec("ALTER TABLE payment_settings ADD COLUMN public_address VARCHAR(190) NOT NULL DEFAULT '' AFTER currency");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_requests (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        token CHAR(40) NOT NULL,
        form_key CHAR(40) NOT NULL,
        payer_name VARCHAR(255) NOT NULL,
        description VARCHAR(500) NOT NULL,
        amount_minor BIGINT NOT NULL,
        currency CHAR(3) NOT NULL,
        expires_on DATE NULL,
        provider VARCHAR(20) NOT NULL,
        mode ENUM('test','live') NOT NULL,
        provider_reference VARCHAR(64) NULL,
        checkout_url VARCHAR(500) NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'not_created',
        problem VARCHAR(40) NULL,
        created_by_name VARCHAR(150) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        checked_at DATETIME NULL,
        paid_at DATETIME NULL,
        UNIQUE KEY uq_payment_token (token),
        UNIQUE KEY uq_payment_form (form_key),
        UNIQUE KEY uq_payment_reference (provider, provider_reference)
    ) $options");
};
