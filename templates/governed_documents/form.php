<?php declare(strict_types=1);
$editing = isset($values['id']);
$pageTitle = $tr->get($editing ? 'edit_draft' : 'new_document');
require __DIR__ . '/_head.php';
$value = static fn(string $key): string => $h(is_scalar($values[$key] ?? '') ? $values[$key] ?? '' : '');
$docDirection = ($values['language'] ?? 'ar') === 'en' ? 'ltr' : 'rtl';
$amending = $draft !== null && !((int)$draft['version_major'] === 1 && (int)$draft['version_minor'] === 0);
$sectionRow = static function (array $section, string $number) use ($h, $t, $docDirection): void { ?>
<section class="doc-section"><div class="doc-section__bar"><strong><?= $t('section') ?> <span data-number><?= $number ?></span></strong><span><button type="button" data-move="-1" aria-label="<?= $t('move_up') ?>">↑</button><button type="button" data-move="1" aria-label="<?= $t('move_down') ?>">↓</button><button type="button" data-remove><?= $t('remove') ?></button></span></div>
<label><?= $t('heading') ?><input name="section_heading[]" maxlength="255" dir="<?= $docDirection ?>" value="<?= $h($section['heading'] ?? '') ?>"></label>
<?php if (!empty($section['guidance'])): ?><p class="doc-guidance" dir="<?= $docDirection ?>"><?= $h($section['guidance']) ?></p><?php endif; ?>
<input type="hidden" name="section_guidance[]" value="<?= $h($section['guidance'] ?? '') ?>">
<label><?= $t('content') ?><textarea name="section_body[]" rows="7" dir="<?= $docDirection ?>"><?= $h($section['body'] ?? '') ?></textarea></label></section>
<?php };
?>
<h1><?= $h($pageTitle) ?><?= $draft !== null ? ' · ' . $t('version') . ' ' . $label($draft) : '' ?></h1>
<form method="post" enctype="multipart/form-data" class="doc-form" data-document-form data-confirm-remove="<?= $t('confirm_remove_section') ?>">
<?= csrfField() ?>
<?php if ($editing): ?><input type="hidden" name="content_revision" value="<?= $value('content_revision') ?>"><?php else: ?><input type="hidden" name="doc_type" value="<?= $value('doc_type') ?>"><input type="hidden" name="language" value="<?= $value('language') ?>"><?php endif; ?>
<div class="doc-grid">
<label class="is-wide"><?= $t('title') ?> *<input name="title" maxlength="255" required dir="<?= $docDirection ?>" value="<?= $value('title') ?>"></label>
<label><?= $t('type') ?><input value="<?= in_array($values['doc_type'] ?? '', \QualitySystem\Domain\GovernedDocument\DocumentWorkflow::TYPES, true) ? $t('type_' . $values['doc_type']) : '' ?>" disabled></label>
<label><?= $t('code') ?><input name="doc_code" maxlength="40" value="<?= $value('doc_code') ?>"<?= $editing ? ' required' : '' ?>><?php if (!$editing): ?><small><?= $t('code_hint') ?></small><?php endif; ?></label>
<label><?= $t('scope') ?><select name="program_specification_id"><?php if ($canBeGeneral): ?><option value=""><?= $t('general_scope') ?></option><?php endif; ?><?php foreach ($programs as $program): ?><option value="<?= (int)$program['id'] ?>"<?= (string)($values['program_specification_id'] ?? '') === (string)$program['id'] ? ' selected' : '' ?>><?= $h($program['program_name'] . ' ' . $program['program_code']) ?></option><?php endforeach; ?></select></label>
<label><?= $t('owner') ?> *<select name="owner_user_id" required><option value=""><?= $t('select') ?></option><?php foreach ($owners as $owner): ?><option value="<?= (int)$owner['id'] ?>"<?= (string)($values['owner_user_id'] ?? '') === (string)$owner['id'] ? ' selected' : '' ?>><?= $h($owner['full_name']) ?></option><?php endforeach; ?></select><small><?= $t('owner_hint') ?></small></label>
<label><?= $t('review_cycle') ?> *<input type="number" name="review_cycle_months" min="1" max="120" required value="<?= $value('review_cycle_months') ?>"></label>
</div>
<?php if ($amending): ?><fieldset><legend><?= $t('amendment') ?></legend>
<label><?= $t('change_reason') ?><textarea name="change_reason" rows="2"><?= $value('change_reason') ?></textarea></label>
<label><?= $t('change_summary') ?> *<textarea name="change_summary" rows="3"><?= $value('change_summary') ?></textarea><small><?= $t('change_summary_hint') ?></small></label></fieldset><?php endif; ?>
<h2><?= $t('sections') ?></h2><p class="doc-hint"><?= $t('writing_hint') ?></p>
<div data-sections><?php foreach (array_values($sections) as $index => $section) $sectionRow($section, (string)($index + 1)); ?></div>
<p><button type="button" class="btn btn-secondary" data-add><?= $t('add_section') ?></button></p>
<template data-blank><?php $sectionRow([], ''); ?></template>
<fieldset><legend><?= $t('attached_file') ?></legend><p class="doc-hint"><?= $t('attached_file_hint') ?></p>
<?php if ($draft !== null && $draft['file_storage_key']): ?><p><bdi><?= $h($draft['file_original_name']) ?></bdi> <label class="doc-inline"><input type="checkbox" name="remove_file" value="1"> <?= $t('remove_file') ?></label></p><?php endif; ?>
<input type="file" name="document_file" accept=".pdf,.docx" aria-label="<?= $t('attached_file') ?>"></fieldset>
<p class="doc-actions"><button class="btn" type="submit"><?= $t('save_draft') ?></button><a class="btn btn-secondary" href="<?= $editing ? '/documents/' . (int)$values['id'] : '/documents' ?>"><?= $t('cancel') ?></a></p>
</form>
<script src="/assets/documents.js"></script>
</main></body></html>
