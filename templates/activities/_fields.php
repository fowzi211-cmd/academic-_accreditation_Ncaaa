<?php
/** Fields shared by entry and editing. Expects $input, $criteria, $t, $h, $tr. */
use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
$typed = static fn(string $key, string $default = ''): string => (string)(is_scalar($input[$key] ?? null) ? $input[$key] : $default);
$standards = [];
foreach ($criteria as $criterion) $standards[RequirementCatalogue::standardName((string)$criterion['standard_code'], (string)$criterion['standard_title'], $tr->language)][] = $criterion;
?>
<div class="doc-grid"><label class="is-wide"><?= $t('activity_title') ?> *<input name="title" required maxlength="200" value="<?= $h($typed('title')) ?>" placeholder="<?= $t('activity_title_example') ?>"></label>
<label><?= $t('activity_type') ?> *<select name="type_key" required><option value=""><?= $t('select') ?></option><?php foreach (array_keys(ActivityRules::TYPES) as $type): ?><option value="<?= $type ?>"<?= $typed('type_key') === $type ? ' selected' : '' ?>><?= $t("activity_type_$type") ?></option><?php endforeach; ?></select></label>
<label><?= $t('activity_date') ?> *<input type="date" name="activity_date" required max="<?= date('Y-m-d') ?>" value="<?= $h($typed('activity_date', date('Y-m-d'))) ?>"></label>
<label class="is-wide"><?= $t('activity_files') ?><input type="file" name="files[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png"><small><?= $t('activity_files_hint') ?></small></label></div>
<details<?= $typed('details') . $typed('participants') !== '' ? ' open' : '' ?>><summary><?= $t('more_details') ?></summary>
<label><?= $t('activity_details') ?><textarea name="details" rows="3" maxlength="5000"><?= $h($typed('details')) ?></textarea><small><?= $t('activity_details_hint') ?></small></label>
<div class="doc-grid"><label><?= $t('participants') ?><input type="number" name="participants" min="0" max="1000000" inputmode="numeric" value="<?= $h($typed('participants')) ?>"></label>
<label><?= $t('criterion') ?><select name="substandard_id"><option value=""><?= $t('criterion_by_type') ?></option><?php foreach ($standards as $name => $items): ?><optgroup label="<?= $h($name) ?>"><?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>"<?= $typed('substandard_id') === (string)$item['id'] ? ' selected' : '' ?>><?= $h($item['substandard_code'] . ' · ' . (RequirementCatalogue::criterionTitle($item['substandard_code'], $tr->language) ?? mb_strimwidth((string)$item['substandard_text'], 0, 80, '…'))) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select><small><?= $t('criterion_by_type_hint') ?></small></label></div></details>
