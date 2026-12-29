<?php declare(strict_types=1);
$pageTitle = $tr->get($existing !== null ? 'edit_definition' : 'new_requirement');
require dirname(__DIR__) . '/governed_documents/_head.php';
$value = static fn(string $key): string => $h(is_scalar($values[$key] ?? '') ? $values[$key] ?? '' : '');
$options = static function (string $name, array $keys, string $prefix) use ($values, $t): void { foreach ($keys as $key) echo '<option value="' . $key . '"' . (($values[$name] ?? '') === $key ? ' selected' : '') . '>' . $t($prefix . $key) . '</option>'; };
$isCheck = $existing !== null && $existing['kind'] === 'check';
?>
<h1><?= $h($pageTitle) ?></h1>
<form method="post" class="doc-section"><?= csrfField() ?><input type="hidden" name="program" value="<?= $program ?>"><?php if ($cycle !== null): ?><input type="hidden" name="cycle" value="<?= (int)$cycle['id'] ?>"><?php endif; ?>
<div class="doc-grid"><label class="is-wide"><?= $t('criterion') ?> *<select name="substandard_id" required><option value=""><?= $t('select') ?></option><?php foreach ($criteria as $criterion): ?><option value="<?= (int)$criterion['id'] ?>"<?= (string)($values['substandard_id'] ?? '') === (string)$criterion['id'] ? ' selected' : '' ?>><?= $h($criterion['substandard_code'] . ' ' . (\QualitySystem\Domain\Requirement\RequirementCatalogue::criterionTitle($criterion['substandard_code'], $tr->language) ?? mb_strimwidth((string)$criterion['substandard_text'], 0, 90, '…'))) ?></option><?php endforeach; ?></select></label>
<label><?= $t('title_ar') ?><input name="title_ar" maxlength="255" dir="rtl" value="<?= $value('title_ar') ?>"></label><label><?= $t('title_en') ?><input name="title_en" maxlength="255" dir="ltr" value="<?= $value('title_en') ?>"></label>
<label><?= $t('kind') ?><?php if ($isCheck): ?><input value="<?= $t('kind_check') ?>" disabled><?php else: ?><select name="kind"><?php $options('kind', ['file', 'doc'], 'kind_'); ?></select><?php endif; ?></label>
<?php if (!$isCheck): ?><label><?= $t('document_type') ?><select name="kind_detail"><option value="">—</option><?php $options('kind_detail', \QualitySystem\Domain\GovernedDocument\DocumentWorkflow::TYPES, 'type_'); ?></select></label><?php endif; ?>
<label><?= $t('function') ?><select name="function_key"><?php $options('function_key', \QualitySystem\Domain\Requirement\RequirementRules::FUNCTIONS, 'function_'); ?></select></label>
<label><?= $t('frequency') ?><?php if ($existing !== null): ?><input type="hidden" name="frequency" value="<?= $h($existing['frequency']) ?>"><input value="<?= $t('frequency_' . $existing['frequency']) ?>" disabled><?php else: ?><select name="frequency"><?php $options('frequency', ['annual', 'standing'], 'frequency_'); ?></select><?php endif; ?></label>
<label><?= $t('due_phase') ?><select name="due_phase"><?php $options('due_phase', ['start', 'mid', 'end'], 'phase_'); ?></select></label></div>
<?php if ($existing !== null): ?><p><label class="doc-inline"><input type="checkbox" name="is_active" value="1"<?= !empty($values['is_active']) ? ' checked' : '' ?>> <?= $t('is_active') ?></label></p><?php endif; ?>
<p class="doc-actions"><button class="btn"><?= $t('save') ?></button><a class="btn btn-secondary" href="/requirements<?= $existing !== null ? '/' . (int)$existing['id'] : '' ?><?= $h($query) ?>"><?= $t('cancel') ?></a></p></form>
</main></body></html>
