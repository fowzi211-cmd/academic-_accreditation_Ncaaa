<?php declare(strict_types=1);
use QualitySystem\Domain\AnnualCycle\AnnualCycleRules;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
$pageTitle = $tr->get($action !== null ? 'edit_action' : 'new_action');
require dirname(__DIR__) . '/governed_documents/_head.php';
$typed = static fn(string $key): string => (string)(is_scalar($input[$key] ?? null) ? $input[$key] : '');
$standards = [];
foreach ($criteria as $criterion) $standards[RequirementCatalogue::standardName((string)$criterion['standard_code'], (string)$criterion['standard_title'], $tr->language)][] = $criterion;
?>
<h1><?= $h($pageTitle) ?></h1><p><?= $t('cycle') ?>: <bdi><?= $h($cycle['label']) ?></bdi></p>
<form method="post" class="doc-section" action="<?= $action !== null ? '/annual-cycle/actions/' . (int)$action['id'] . '/edit' : '/annual-cycle/actions/new' ?>"><?= csrfField() ?><input type="hidden" name="program" value="<?= (int)$program ?>"><input type="hidden" name="cycle" value="<?= (int)$cycle['id'] ?>"><?php if ($typed('source_ref') !== '' && $action === null): ?><input type="hidden" name="source_ref" value="<?= $h($typed('source_ref')) ?>"><?php endif; ?>
<div class="doc-grid"><label class="is-wide"><?= $t('improvement_action') ?> *<input name="title" required maxlength="200" value="<?= $h($typed('title')) ?>"><small><?= $t('action_title_hint') ?></small></label>
<label class="is-wide"><?= $t('action_reason') ?><textarea name="reason" rows="3" maxlength="5000"><?= $h($typed('reason')) ?></textarea></label>
<label class="is-wide"><?= $t('action_target') ?> *<input name="target" required maxlength="500" value="<?= $h($typed('target')) ?>"><small><?= $t('action_target_hint') ?></small></label>
<label><?= $t('owner') ?> *<select name="owner_user_id" required><option value=""><?= $t('select') ?></option><?php foreach ($owners as $user): ?><option value="<?= (int)$user['id'] ?>"<?= $typed('owner_user_id') === (string)$user['id'] ? ' selected' : '' ?>><?= $h($user['full_name']) ?></option><?php endforeach; ?></select></label>
<label><?= $t('due_date') ?> *<input type="date" name="due_date" required min="<?= $h($cycle['starts_on']) ?>" max="<?= $h($cycle['ends_on']) ?>" value="<?= $h($typed('due_date')) ?>"></label>
<label><?= $t('action_source') ?> *<select name="source_type" required><option value=""><?= $t('select') ?></option><?php foreach (AnnualCycleRules::SOURCES as $source): ?><option value="<?= $source ?>"<?= $typed('source_type') === $source ? ' selected' : '' ?>><?= $t("source_$source") ?></option><?php endforeach; ?></select></label>
<label><?= $t('criterion') ?><select name="substandard_id"><option value="">—</option><?php foreach ($standards as $name => $items): ?><optgroup label="<?= $h($name) ?>"><?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>"<?= $typed('substandard_id') === (string)$item['id'] ? ' selected' : '' ?>><?= $h($item['substandard_code'] . ' · ' . (RequirementCatalogue::criterionTitle($item['substandard_code'], $tr->language) ?? mb_strimwidth((string)$item['substandard_text'], 0, 80, '…'))) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label></div>
<p class="doc-actions"><button class="btn"><?= $t('save') ?></button><a class="btn btn-secondary" href="<?= $action !== null ? '/annual-cycle/actions/' . (int)$action['id'] : '/annual-cycle' . $h($query) ?>"><?= $t('cancel') ?></a></p></form>
</main></body></html>
