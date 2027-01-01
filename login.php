<?php
require_once __DIR__ . '/security.php';

require_once "db.php";
require_once "log_activity.php";

use QualitySystem\Controllers\LoginController;

$tr = \QualitySystem\Support\Translator::fromRequest();
$t = static fn(string $key): string => htmlspecialchars($tr->get($key), ENT_QUOTES, "UTF-8");
$error = "";

// ===============================
// If already logged in, go home
// ===============================
if (isset($_SESSION["user_id"])) {
    header("Location: home.php");
    exit;
}

// A new installation has no accounts yet.
if ($_SERVER["REQUEST_METHOD"] !== "POST" && \QualitySystem\Services\SetupService::isOpen($conn)) {
    header("Location: /setup");
    exit;
}

// ===============================
// Handle login
// ===============================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    if ($email === "" || $password === "") {
        $error = $tr->get("login_required");
    } else {
        $result=(new LoginController($conn))->authenticate($email,$password,$clientIp);
        $user=$result['user'];
        if ($result['status'] !== 'allowed') {
            $error = $result['status'] === 'throttled' ? $tr->get("login_wait") : $tr->get("login_wrong");
        } else {
            session_regenerate_id(true);
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["email"] = $user["email"];
            $_SESSION["role"] = $user["role"];

            logActivity(
                $conn,
                "Login",
                "Authentication",
                $user["id"],
                "User logged in successfully."
            );

            header("Location: home.php");
            exit;
        }
    }
}

$institution = [];
$hasPortal = false;
try {
    $institution = $conn->query("SELECT institution_name, college_name FROM system_settings ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $hasPortal = (new \QualitySystem\Services\PortalService($conn))->listed() !== [];
} catch (PDOException $failure) {
    // The names are decoration: signing in must work without them.
    error_log("Entry page details are unavailable: " . $failure->getMessage());
}
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
$other = $tr->language === "ar" ? "en" : "ar";
?>
<!DOCTYPE html>
<html lang="<?= $tr->language ?>" dir="<?= $tr->direction() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $t("login_title") ?></title>
    <link rel="stylesheet" href="/assets/entry.css?v=1">
</head>
<body class="entry entry--login">

<section class="entry__side" aria-label="<?= $t("login_brand") ?>">
    <p class="entry__brand"><?= $t("login_brand") ?></p>
    <?php if (($institution["institution_name"] ?? "") !== ""): ?><p class="entry__name"><?= $e($institution["institution_name"]) ?></p><?php endif; ?>
    <?php if (($institution["college_name"] ?? "") !== ""): ?><p><?= $e($institution["college_name"]) ?></p><?php endif; ?>
    <ul class="entry__points"><li><?= $t("login_point_daily") ?></li><li><?= $t("login_point_gaps") ?></li><li><?= $t("login_point_evidence") ?></li></ul>
</section>

<main class="entry__form">
    <h1><?= $t("login_title") ?></h1>
    <p class="entry__lead"><?= $t("login_intro") ?></p>
    <?php if ($error !== ""): ?><p class="entry__error" role="alert"><?= $e($error) ?></p><?php endif; ?>
    <?php if (isset($_GET["ready"])): ?><p class="entry__done" role="status"><?= $t("login_ready") ?></p><?php endif; ?>

    <form method="POST" action="/login.php">
        <?php echo csrfField(); ?>
        <label for="email"><?= $t("login_email") ?></label>
        <input type="email" id="email" name="email" dir="ltr" autocomplete="username" required autofocus>
        <label for="password"><?= $t("login_password") ?></label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
        <button type="submit" class="entry__button"><?= $t("login_button") ?></button>
    </form>

    <div class="entry__foot">
        <?php if ($hasPortal): ?><a href="/portal"><?= $t("login_other_university") ?></a><?php endif; ?>
        <a href="/login.php?lang=<?= $other ?>" lang="<?= $other ?>"><?= $other === "ar" ? "العربية" : "English" ?></a>
    </div>
</main>

</body>
</html>
