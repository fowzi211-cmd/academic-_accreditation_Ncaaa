<?php

declare(strict_types=1);

// Adds the common KPIs or evaluation areas to one program specification. Entries that are already there stay as they are.
require_once "auth_check.php";
require_once "role_check.php";
require_once "db.php";
require_once "log_activity.php";

requireRole(["Admin", "Quality Coordinator", "Program Leader"]);
requirePost();

$specId = (int)($_POST["id"] ?? 0);
$kind = (string)($_POST["kind"] ?? "");
$starters = require __DIR__ . "/database/baseline/program_starters.php";
if ($specId < 1 || !isset($starters[$kind])) {
    http_response_code(400);
    exit("Invalid request.");
}
requireProgramSpecificationAccess($conn, $specId);

["table" => $table, "key" => $key, "page" => $page, "rows" => $rows] = $starters[$kind];
$conn->beginTransaction();
try {
    $existing = $conn->prepare("SELECT $key FROM $table WHERE program_specification_id = ?");
    $existing->execute([$specId]);
    $known = array_flip($existing->fetchAll(PDO::FETCH_COLUMN));
    $added = 0;
    foreach ($rows as $row) {
        if (isset($known[$row[$key]])) continue;
        $row["program_specification_id"] = $specId;
        $conn->prepare("INSERT INTO $table (" . implode(", ", array_keys($row)) . ") VALUES (" . implode(", ", array_fill(0, count($row), "?")) . ")")->execute(array_values($row));
        $added++;
    }
    $conn->commit();
} catch (Throwable $error) {
    $conn->rollBack();
    throw $error;
}
logActivity($conn, "Import", "Program Specifications", $specId, "Common entries added ($kind): $added");
header("Location: $page?id=$specId", true, 303);
exit;
