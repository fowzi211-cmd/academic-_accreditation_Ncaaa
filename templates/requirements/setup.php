<?php declare(strict_types=1);
$pageTitle = $tr->get('setup');
require dirname(__DIR__) . '/governed_documents/_head.php';
$typed = static fn(string $key, string $default = ''): string => $h(is_string($input[$key] ?? null) ? $input[$key] : $default);
$fields = '<input type="hidden" name="program" value="' . $program . '">';
$saved = in_array($_GET['saved'] ?? '', ['cycle', 'responsibilities', 'suggestions'], true) ? $_GET['saved'] : null;
?>
<h1><?= $t('setup') ?></h1>
<?php if ($saved !== null && !$problems): ?><p class="alert-success" role="status"><?= $t('saved_' . $saved) ?></p><?php endif; ?>
<?php require __DIR__ . '/_period.php'; ?>
<section class="doc-section"><h2>1. <?= $t('cycle') ?></h2><p><?= $t('cycle_hint') ?></p>
<?php if ($cycles): ?><ul><?php foreach ($cycles as $item): ?><li><bdi><?= $h($item['label']) ?></bdi>: <bdi><?= $h($item['starts_on']) ?></bdi> – <bdi><?= $h($item['ends_on']) ?></bdi></li><?php endforeach; ?></ul><?php endif; ?>
<form method="post" action="/requirements/setup/cycle"><?= csrfField() . $fields ?><div class="doc-grid"><label><?= $t('cycle_label') ?> *<input name="label" required maxlength="20" placeholder="2026-2027" value="<?= $typed('label') ?>"></label><label><?= $t('starts_on') ?> *<input type="date" name="starts_on" required value="<?= $typed('starts_on') ?>"></label><label><?= $t('ends_on') ?> *<input type="date" name="ends_on" required value="<?= $typed('ends_on') ?>"></label></div><button class="btn"><?= $t('save') ?></button></form></section>
<?php if ($canCatalogue): ?><section class="doc-section"><h2>2. <?= $t('suggestions') ?></h2><p><?= $t('suggestions_notice') ?></p><p><?= $t('loaded_count', ['count' => $loaded]) ?></p>
<?php if ($suggestions): ?><form method="post" action="/requirements/setup/suggestions"><?= csrfField() . $fields ?><button class="btn"><?= $t('load_suggestions', ['count' => $suggestions]) ?></button></form><?php endif; ?></section><?php endif; ?>
<section class="doc-section"><h2><?= $canCatalogue ? 3 : 2 ?>. <?= $t('responsibilities') ?></h2><p><?= $t('responsibilities_hint') ?></p>
<form method="post" action="/requirements/setup/responsibilities"><?= csrfField() . $fields ?><div class="doc-grid"><?php foreach (\QualitySystem\Domain\Requirement\RequirementRules::FUNCTIONS as $function): ?><label><?= $t('function_' . $function) ?><select name="responsible[<?= $function ?>]"><option value=""><?= $t('unassigned') ?></option><?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>"<?= ($responsible[$function] ?? 0) === (int)$user['id'] ? ' selected' : '' ?>><?= $h($user['full_name']) ?></option><?php endforeach; ?></select></label><?php endforeach; ?></div><button class="btn"><?= $t('save') ?></button></form></section>
<p><a href="/requirements<?= $h($query) ?>"><?= $t('back_to_requirements') ?></a></p>
</main></body></html>
