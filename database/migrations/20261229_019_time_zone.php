<?php

declare(strict_types=1);

// The time zone each institution chooses in Settings.
return static function (PDO $pdo): void {
    $pdo->exec("ALTER TABLE system_settings ADD COLUMN IF NOT EXISTS time_zone VARCHAR(64) NOT NULL DEFAULT 'Asia/Riyadh' AFTER default_semester");
};
