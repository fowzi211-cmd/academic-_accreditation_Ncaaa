<?php

declare(strict_types=1);

// A KPI is shared, its results belong to one program. Older results stay unassigned unless only one program exists.
return static function (PDO $pdo): void {
    $columns = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_results' AND COLUMN_NAME = 'program_specification_id'");
    if ((int)$columns->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE kpi_results ADD COLUMN program_specification_id INT NULL AFTER kpi_id,
            ADD KEY ix_kpi_result_program_year (program_specification_id, academic_year),
            ADD CONSTRAINT fk_kpi_result_program FOREIGN KEY (program_specification_id) REFERENCES program_specifications(id) ON DELETE SET NULL');
    }
    $programs = $pdo->query('SELECT id FROM program_specifications LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
    if (count($programs) === 1) $pdo->exec('UPDATE kpi_results SET program_specification_id = ' . (int)$programs[0] . ' WHERE program_specification_id IS NULL');
};
