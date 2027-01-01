<?php declare(strict_types=1);
use QualitySystem\Domain\Setup\SetupRules;
use QualitySystem\Support\TimeZone;
/** @var \QualitySystem\Support\Translator $tr */
$h = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$t = static fn(string $key, array $values = []): string => $h($tr->get($key, $values));
$other = $tr->language === 'ar' ? 'en' : 'ar';
$field = static fn(string $name, string $rest): string => '<label>' . $t('setup_' . $name) . '<input name="' . $name . '" value="' . $h($input[$name]) . '" ' . $rest . '></label>';
?><!doctype html>
<html lang="<?= $tr->language ?>" dir="<?= $tr->direction() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $t('first_setup') ?></title>
<link rel="stylesheet" href="/assets/style.css"><link rel="stylesheet" href="/assets/documents.css"></head>
<body class="documents"><main>
<p class="language"><a href="/setup?lang=<?= $other ?>" lang="<?= $other ?>"><?= $other === 'ar' ? 'العربية' : 'English' ?></a></p>
<?php if ($problems): ?><div class="alert-error" role="alert"><strong><?= $t('fix_these') ?></strong><ul><?php foreach ($problems as $problem): ?><li><?= $t($problem[0], $problem[1] ?? []) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<header class="doc-header"><div><h1><?= $t('first_setup') ?></h1><p><?= $t('first_setup_intro') ?></p></div></header>
<form method="post" action="/setup"><?= csrfField() ?>
<section class="doc-section"><h2><?= $t('setup_part_program') ?></h2><div class="doc-grid">
<?= $field('institution_name', 'required maxlength="255"') . $field('college_name', 'required maxlength="255"') . $field('department_name', 'required maxlength="255"') . $field('program_name', 'required maxlength="255"') . $field('program_code', 'maxlength="100"') ?>
<label><?= $t('setup_qualification_level') ?><select name="qualification_level"><option value=""></option><?php foreach (SetupRules::LEVELS as $level): ?><option value="<?= $level ?>"<?= $input['qualification_level'] === $level ? ' selected' : '' ?>><?= $t('level_' . $level) ?></option><?php endforeach; ?></select></label></div></section>
<section class="doc-section"><h2><?= $t('setup_part_year') ?></h2><p><?= $t('year_hint') ?></p><div class="doc-grid">
<?= $field('label', 'required maxlength="20" placeholder="2026-2027"') . $field('starts_on', 'required type="date"') . $field('ends_on', 'required type="date"') ?>
<label><?= $t('setup_time_zone') ?><select name="time_zone" required><?php foreach (TimeZone::all() as $zone): ?><option value="<?= $h($zone) ?>"<?= $input['time_zone'] === $zone ? ' selected' : '' ?>><?= $h($zone . ' (' . TimeZone::offset($zone) . ')') ?></option><?php endforeach; ?></select></label></div></section>
<section class="doc-section"><h2><?= $t('setup_part_admin') ?></h2><p><?= $t('setup_admin_hint', ['count' => SetupRules::SHORTEST_PASSWORD]) ?></p><div class="doc-grid">
<?= $field('full_name', 'required maxlength="150" autocomplete="name"') . $field('email', 'required type="email" maxlength="150" autocomplete="username" dir="ltr"') ?>
<label><?= $t('setup_password') ?><input type="password" name="password" required minlength="<?= SetupRules::SHORTEST_PASSWORD ?>" autocomplete="new-password"></label>
<label><?= $t('setup_password_repeat') ?><input type="password" name="password_repeat" required autocomplete="new-password"></label></div></section>
<section class="doc-section"><h2><?= $t('setup_part_code') ?></h2><p><?= $t('setup_code_hint') ?></p><div class="doc-grid"><label><?= $t('setup_code') ?><input name="code" required autocomplete="off" dir="ltr"></label></div></section>
<div class="doc-actions"><button class="btn"><?= $t('setup_start') ?></button></div></form>
</main></body></html>
