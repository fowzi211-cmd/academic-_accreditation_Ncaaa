<?php
/** @var \QualitySystem\Support\Translator $tr */
$h = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$t = static fn(string $key, array $values = []): string => htmlspecialchars($tr->get($key, $values), ENT_QUOTES, 'UTF-8');
$label = static fn(array $row, string $prefix = 'version'): string => $row[$prefix . '_major'] . '.' . $row[$prefix . '_minor'];
$badge = static function (string $status) use ($t): string {
    $class = ['Published' => 'success', 'Approved' => 'info', 'Ready for Committee' => 'info', 'In Review' => 'warning', 'Retired' => 'danger'][$status] ?? 'muted';
    return '<span class="badge badge-' . $class . '">' . $t('status_' . $status) . '</span>';
};
?><!doctype html>
<html lang="<?= $h($tr->language) ?>" dir="<?= $tr->direction() ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $h($pageTitle) ?></title>
<link rel="stylesheet" href="/assets/style.css"><link rel="stylesheet" href="/assets/documents.css">
</head>
<body class="documents">
<?php require dirname(__DIR__, 2) . '/nav.php'; ?>
<main>
<?php if (!empty($problems)): ?><div class="alert-error" role="alert"><strong><?= $t('fix_these') ?></strong><ul><?php foreach ($problems as $problem): ?><li><?= $t($problem[0], $problem[1] ?? []) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
