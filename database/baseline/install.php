<?php

declare(strict_types=1);

// Creates all tables of a new installation at once. A database that already holds tables is left alone.
return static function (PDO $pdo): bool {
    $tables = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name <> 'schema_migrations'")->fetchColumn();
    if ((int)$tables > 0) return false;
    $structure = require __DIR__ . '/structure.php';

    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) PRIMARY KEY, executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    // Tables refer to one another, so the references are checked once all of them exist.
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($structure['tables'] as $definition) $pdo->exec($definition);
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    $pdo->beginTransaction();
    $standard = $pdo->prepare('INSERT INTO standards (standard_code, standard_title, description) VALUES (?, ?, ?)');
    $criterion = $pdo->prepare('INSERT INTO substandards (standard_id, substandard_code, substandard_text) VALUES (?, ?, ?)');
    foreach (require __DIR__ . '/criteria.php' as $item) {
        $standard->execute([$item['code'], $item['title'], $item['description']]);
        $id = (int)$pdo->lastInsertId();
        foreach ($item['criteria'] as $code => $text) $criterion->execute([$id, $code, $text]);
    }
    $done = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)');
    foreach ($structure['migrations'] as $name) $done->execute([$name]);
    $pdo->commit();
    return true;
};
