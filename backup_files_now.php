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
$backupFile = "";

// ===============================
// Settings
// ===============================
$backupDir = ensureStorageDirectory('backups');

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

// ===============================
// Handle backup request
// ===============================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["run_file_backup"])) {

    try {
        set_time_limit(600);
        $result = (new \QualitySystem\Support\DocumentBackup(storageRoot(), $backupDir))->run();
        $backupFile = $result["file"];
        $message = $result["created"]
            ? "Documents backup created. Documents: " . $result["documents"]
            : "Nothing has changed since the last backup, which is still complete. Documents: " . $result["documents"];
        logActivitySafe("Create", "File Backup", 0, "Documents backup checked: " . basename($backupFile));
    } catch (Throwable $exception) {
        error_log("Documents backup failed: " . $exception->getMessage());
        $error = "The documents backup failed: " . $exception->getMessage();
    }
}

// ===============================
// Existing file backups
// ===============================
$fileBackups = [];

if (is_dir($backupDir)) {
    $files = glob($backupDir . DIRECTORY_SEPARATOR . "*.zip");

    if ($files !== false) {
        sortNewestFirst($files);

        foreach ($files as $file) {
            $fileBackups[] = [
                "name" => basename($file),
                "size" => filesize($file),
                "modified" => date("Y-m-d H:i:s", filemtime($file))
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Documents Backup</title>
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
        <h1>Documents Backup</h1>
        <p>Create a ZIP backup of all stored documents.</p>
    </div>

    <div class="actions">
        <a href="backup_now.php" class="btn">Database Backup</a>
        <a href="health_check.php" class="btn">Health Check</a>
        <a href="home.php" class="btn btn-secondary">Back Home</a>
	<a href="backup_dashboard.php" class="btn btn-purple">Backup Dashboard</a>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert-success">
            <?php echo safeText($message); ?>

            <?php if ($backupFile !== ""): ?>
                <br>
                <span class="small-text">
                    File: <?php echo safeText($backupFile); ?>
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
        <strong>What is included:</strong> every stored document, such as evidence, course specifications,
        manuals and policies. The system does this by itself every night after the database backup.
        <br>
        Program code and configuration are not included. Keep the installation package and the configuration folder separately.
        <br>
        Copy backups to another device regularly: a disk failure would lose both the documents and the backups on it.
    </div>

    <div class="panel">
        <h2>Back Up Documents Now</h2>

        <table>
            <tr>
                <th>Documents Folder</th>
                <td><?php echo safeText(storageRoot()); ?></td>
            </tr>

            <tr>
                <th>Backup Folder</th>
                <td><?php echo safeText($backupDir); ?></td>
            </tr>

            <tr>
                <th>Backup Type</th>
                <td>ZIP archive of stored documents</td>
            </tr>
        </table>

        <br>

        <form method="POST">
            <?php echo csrfField(); ?>
            <button type="submit"
                    name="run_file_backup"
                    class="btn"
                    onclick="return confirm('Back up all stored documents now?');">
                Run Documents Backup Now
            </button>
        </form>
    </div>

    <div class="panel">
        <h2>Existing File Backups</h2>

        <table>
            <tr>
                <th>No.</th>
                <th>File Name</th>
                <th>Size</th>
                <th>Created / Modified</th>
                <th>Folder</th>
            </tr>

            <?php if (count($fileBackups) > 0): ?>
                <?php foreach ($fileBackups as $index => $file): ?>
                    <tr>
                        <td><?php echo safeText($index + 1); ?></td>
                        <td><?php echo safeText($file["name"]); ?></td>
                        <td><?php echo safeText(formatBytes($file["size"])); ?></td>
                        <td><?php echo safeText($file["modified"]); ?></td>
                        <td>
                            <span class="small-text">
                                <?php echo safeText($backupDir); ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5">No file backup ZIP files found yet.</td>
                </tr>
            <?php endif; ?>
        </table>
    </div>

</div>

</body>
</html>
