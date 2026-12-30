<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "auth_check.php";
require_once "role_check.php";
require_once "log_activity.php";

requireRole(["Admin", "Quality Coordinator"]);

$message = "";
$error = "";

$dbBackupFile = "";
$fileBackupFile = "";

// ===============================
// Settings
// ===============================
$databaseConfig = \QualitySystem\Support\DatabaseConfig::load();
$dbName = $databaseConfig['name'];
$dbUser = $databaseConfig['user'];
$dbPass = $databaseConfig['password'];
$dbHost = $databaseConfig['host'];
$dbPort = $databaseConfig['port'];

$backupDir = ensureStorageDirectory('backups');

$mysqldumpPath = "C:\\xampp\\mysql\\bin\\mysqldump.exe";

// ===============================
// Helper functions
// ===============================
function safeText($text) {
    return htmlspecialchars((string)($text ?? ""), ENT_QUOTES, "UTF-8");
}

function formatBytes($bytes) {
    $bytes = (int)$bytes;

    if ($bytes >= 1073741824) {
        return round($bytes / 1073741824, 2) . " GB";
    }

    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . " MB";
    }

    if ($bytes >= 1024) {
        return round($bytes / 1024, 2) . " KB";
    }

    return $bytes . " bytes";
}

function logActivitySafe($action, $module, $recordId, $description) {
    global $conn;

    if (isset($conn) && function_exists("logActivity")) {
        logActivity($conn, $action, $module, $recordId, $description);
    }
}

function runDatabaseBackup($dbHost, $dbPort, $dbUser, $dbPass, $dbName, $mysqldumpPath, $backupDir, &$error) {
    if (!file_exists($mysqldumpPath)) {
        $error = "mysqldump.exe was not found at: " . $mysqldumpPath;
        return "";
    }

    $timestamp = date("Y-m-d_H-i-s");
    $backupFile = $backupDir . DIRECTORY_SEPARATOR . "quality_system_database_backup_" . $timestamp . ".sql";

    $command = '"' . $mysqldumpPath . '"'
        . " --host=" . escapeshellarg($dbHost)
        . " --port=" . (int)$dbPort
        . " --user=" . escapeshellarg($dbUser);

    $command .= " --databases " . escapeshellarg($dbName)
        . " --single-transaction --skip-lock-tables"
        . " > " . escapeshellarg($backupFile)
        . " 2>&1";

    $output = [];
    $returnCode = 0;

    putenv('MYSQL_PWD=' . $dbPass);
    exec($command, $output, $returnCode);
    putenv('MYSQL_PWD');

    if ($returnCode === 0 && file_exists($backupFile) && filesize($backupFile) > 0) {
        return $backupFile;
    }

    if (file_exists($backupFile) && filesize($backupFile) === 0) {
        @unlink($backupFile);
    }

    $error = "Database backup failed.";

    if (!empty($output)) {
        $error .= " Details: " . implode(" | ", $output);
    }

    return "";
}

function runFilesBackup($backupDir, &$error) {
    try {
        set_time_limit(600);
        return (new \QualitySystem\Support\DocumentBackup(storageRoot(), $backupDir))->run()["file"];
    } catch (Throwable $exception) {
        error_log("Documents backup failed: " . $exception->getMessage());
        $error = "Documents backup failed: " . $exception->getMessage();
        return "";
    }
}

// ===============================
// Handle combined backup request
// ===============================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["run_backup_all"])) {

    if (!is_dir($backupDir)) {
        if (!mkdir($backupDir, 0777, true)) {
            $error = "Failed to create backup folder: " . $backupDir;
        }
    }

    if ($error === "") {
        $dbError = "";
        $fileError = "";

        $dbBackupFile = runDatabaseBackup(
            $dbHost,
            $dbPort,
            $dbUser,
            $dbPass,
            $dbName,
            $mysqldumpPath,
            $backupDir,
            $dbError
        );

        $fileBackupFile = runFilesBackup(
            $backupDir,
            $fileError
        );

        if ($dbBackupFile !== "" && $fileBackupFile !== "") {
            $message = "Combined backup completed successfully.";

            logActivitySafe(
                "Create",
                "Combined Backup",
                0,
                "Combined backup created. Database: " . basename($dbBackupFile) . " | Files: " . basename($fileBackupFile)
            );
        } else {
            $error = "Combined backup was not fully completed.";

            if ($dbError !== "") {
                $error .= " Database: " . $dbError;
            }

            if ($fileError !== "") {
                $error .= " Files: " . $fileError;
            }

            if ($dbBackupFile !== "") {
                $message .= "Database backup succeeded: " . basename($dbBackupFile) . ". ";
            }

            if ($fileBackupFile !== "") {
                $message .= "Files backup succeeded: " . basename($fileBackupFile) . ". ";
            }
        }
    }
}

// ===============================
// Existing backups
// ===============================
$backupFiles = [];

if (is_dir($backupDir)) {
    $files = glob($backupDir . DIRECTORY_SEPARATOR . "*");

    if ($files !== false) {
        sortNewestFirst($files);

        foreach ($files as $file) {
            if (is_file($file)) {
                $backupFiles[] = [
                    "name" => basename($file),
                    "size" => filesize($file),
                    "modified" => date("Y-m-d H:i:s", filemtime($file))
                ];
            }
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Combined Backup</title>
    <link rel="stylesheet" href="assets/style.css">

    <style>
        .panel {
            background: white;
            border: 1px solid #ddd;
            border-radius: 10px;
            padding: 18px;
            margin-bottom: 22px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }

        .alert-success {
            background: #d1e7dd;
            border: 1px solid #badbcc;
            color: #0f5132;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-weight: bold;
        }

        .alert-error {
            background: #f8d7da;
            border: 1px solid #f5c2c7;
            color: #842029;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-weight: bold;
        }

        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffeeba;
            color: #856404;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 16px;
        }

        .small-text {
            font-size: 12px;
            color: #555;
        }

        .actions {
            margin-bottom: 18px;
        }
    </style>
</head>

<body>

<?php include "nav.php"; ?>

<div class="container">

    <div class="page-header">
        <h1>Combined Backup</h1>
        <p>Create both database backup and stored documents backup from one page.</p>
    </div>

    <div class="actions">
        <a href="backup_now.php" class="btn">Database Backup</a>
        <a href="backup_files_now.php" class="btn">Files Backup</a>
        <a href="health_check.php" class="btn">Health Check</a>
        <a href="home.php" class="btn btn-secondary">Back Home</a>
	<a href="backup_dashboard.php" class="btn btn-purple">Backup Dashboard</a>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert-success">
            <?php echo safeText($message); ?>

            <?php if ($dbBackupFile !== ""): ?>
                <br>
                <span class="small-text">
                    Database file: <?php echo safeText($dbBackupFile); ?>
                </span>
            <?php endif; ?>

            <?php if ($fileBackupFile !== ""): ?>
                <br>
                <span class="small-text">
                    Files ZIP: <?php echo safeText($fileBackupFile); ?>
                </span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert-error">
            <?php echo safeText($error); ?>
        </div>
    <?php endif; ?>

    <div class="warning-box">
        <strong>Important:</strong> This creates two backup files:
        <br>
        1. Database SQL backup.
        <br>
        2. Stored documents ZIP backup. If no document has changed, the last ZIP is kept as the current one.
        <br>
        Program code and configuration are not included.
    </div>

    <div class="panel">
        <h2>Run Combined Backup</h2>

        <table>
            <tr>
                <th>Database</th>
                <td><?php echo safeText($dbName); ?></td>
            </tr>

            <tr>
                <th>Documents Folder</th>
                <td><?php echo safeText(storageRoot()); ?></td>
            </tr>

            <tr>
                <th>Backup Folder</th>
                <td><?php echo safeText($backupDir); ?></td>
            </tr>

            <tr>
                <th>mysqldump Path</th>
                <td><?php echo safeText($mysqldumpPath); ?></td>
            </tr>
        </table>

        <br>

        <form method="POST">
            <?php echo csrfField(); ?>
            <button type="submit"
                    name="run_backup_all"
                    class="btn"
                    onclick="return confirm('Create database and documents backups now?');">
                Run Combined Backup Now
            </button>
        </form>
    </div>

    <div class="panel">
        <h2>Existing Backup Files</h2>

        <table>
            <tr>
                <th>No.</th>
                <th>File Name</th>
                <th>Size</th>
                <th>Created / Modified</th>
                <th>Folder</th>
            </tr>

            <?php if (count($backupFiles) > 0): ?>
                <?php foreach ($backupFiles as $index => $file): ?>
                    <tr>
                        <td><?php echo safeText($index + 1); ?></td>
                        <td><?php echo safeText($file["name"]); ?></td>
                        <td><?php echo safeText(formatBytes($file["size"])); ?></td>
                        <td><?php echo safeText($file["modified"]); ?></td>
                        <td><span class="small-text"><?php echo safeText($backupDir); ?></span></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5">No backup files found yet.</td>
                </tr>
            <?php endif; ?>
        </table>
    </div>

</div>

</body>
</html>
