<?php declare(strict_types=1);
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Services\RequirementGapReport;
$pageTitle = $activity['title'];
require dirname(__DIR__) . '/governed_documents/_head.php';
$id = (int)$activity['id'];
$state = $activity['state'];
$criterion = $criteria[(int)$activity['substandard_id']] ?? null;
$name = static fn(string $code): string => $h(trim($code . ' ' . (RequirementCatalogue::criterionTitle($code, $tr->language) ?? '')));
$open = $isAuthor && $state !== 'used';
$chosen = (string)(is_string($input['requirement_id'] ?? null) ? $input['requirement_id'] : '');
$groups = [];
foreach ($choices as $choice) $groups[$choice['substandard_code']][] = $choice;
?>
<h1><bdi><?= $h($activity['title']) ?></bdi></h1>
<p><span class="badge badge-<?= ['new' => 'warning', 'returned' => 'danger', 'used' => 'success', 'noted' => 'muted'][$state] ?>"><?= $t("activity_$state") ?></span></p>
<?php if ($state === 'returned' || ($state === 'noted' && $activity['decision_note'])): ?><p class="doc-note"><strong><?= $t("activity_$state") ?></strong> · <bdi><?= $h($activity['decided_by_name']) ?></bdi> · <bdi><?= $h(substr((string)$activity['decided_at'], 0, 10)) ?></bdi><?php if ($activity['decision_note']): ?><br><?= nl2br($h($activity['decision_note'])) ?><?php endif; ?></p><?php endif; ?>
<div class="doc-columns"><div>
<section class="doc-body"><h2><?= $t('activity_details') ?></h2><p><?= $activity['details'] !== null ? nl2br($h($activity['details'])) : $t('no_details') ?></p>
<h2><?= $t('activity_files') ?></h2><?php if ($files): ?><ul class="req-links"><?php foreach ($files as $file): ?><li><div><a href="/activities/<?= $id ?>/files/<?= (int)$file['id'] ?>"><bdi><?= $h($file['file_name']) ?></bdi></a></div><?php if ($open): ?><form method="post" action="/activities/<?= $id ?>/remove-file" onsubmit="return confirm(<?= $h(json_encode($tr->get('confirm_remove_file'))) ?>)"><?= csrfField() ?><input type="hidden" name="file_id" value="<?= (int)$file['id'] ?>"><button class="btn btn-secondary"><?= $t('remove_file') ?></button></form><?php endif; ?></li><?php endforeach; ?></ul><?php else: ?><p><?= $t('no_activity_file') ?></p><?php endif; ?>
<?php if ($uses): ?><h2><?= $t('activity_proves') ?></h2><ul><?php foreach ($uses as $use): ?><li><bdi><?= $h($use['substandard_code']) ?></bdi> <?php if ($canHandle): ?><a href="/requirements/<?= (int)$use['id'] ?>?program=<?= (int)$use['program_specification_id'] ?><?= $cycle !== null ? '&amp;cycle=' . (int)$cycle['id'] : '' ?>"><?= $h(RequirementGapReport::title($use, $tr->language)) ?></a><?php else: ?><?= $h(RequirementGapReport::title($use, $tr->language)) ?><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?></section>
<?php if ($open): ?><p class="doc-actions"><a class="btn<?= $state === 'returned' ? '' : ' btn-secondary' ?>" href="/activities/<?= $id ?>/edit"><?= $t('edit_activity') ?></a></p><?php endif; ?>
<?php if ($canHandle && $state !== 'returned'): ?><section class="doc-next"><h2><?= $t($state === 'used' ? 'use_again' : 'decide_activity') ?></h2>
<?php if (!$files): ?><p><?= $t('error_activity_file') ?></p><?php elseif (!$groups): ?><p><?= $t('no_requirement_to_prove') ?></p><?php else: ?>
<?php if ($cycle === null): ?><p class="doc-note"><?= $t('error_activity_year') ?></p><?php endif; ?>
<form method="post" action="/activities/<?= $id ?>/use"><?= csrfField() ?><label><?= $t('proves_requirement') ?><select name="requirement_id" required><option value=""><?= $t('select') ?></option><?php foreach ($groups as $code => $items): ?><optgroup label="<?= $name((string)$code) ?>"><?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>"<?= $chosen === (string)$item['id'] ? ' selected' : '' ?>><?= $h(RequirementGapReport::title($item, $tr->language)) ?> (<?= $t('reqstate_' . $item['state']) ?>)</option><?php endforeach; ?></optgroup><?php endforeach; ?></select><small><?= $t('proves_hint') ?></small></label><button class="btn"><?= $t('use_as_proof') ?></button></form><?php endif; ?>
<?php if ($state === 'new'): ?><h3><?= $t('or_decide') ?></h3><form method="post" action="/activities/<?= $id ?>/decide"><?= csrfField() ?><label><?= $t('note') ?><textarea name="note" rows="2" maxlength="1000"><?= $h(is_string($input['note'] ?? null) ? $input['note'] : '') ?></textarea><small><?= $t('return_needs_note') ?></small></label><p class="doc-actions"><button class="btn btn-secondary" name="decision" value="Noted"><?= $t('keep_in_log') ?></button><?php if (!$isAuthor && $activity['author_user_id'] !== null): ?><button class="btn btn-secondary" name="decision" value="Returned"><?= $t('return_to_author') ?></button><?php endif; ?></p></form><?php endif; ?></section><?php endif; ?>
</div><aside><h2><?= $t('details') ?></h2><dl><dt><?= $t('activity_date') ?></dt><dd><bdi><?= $h($activity['activity_date']) ?></bdi></dd><dt><?= $t('activity_type') ?></dt><dd><?= $t('activity_type_' . $activity['type_key']) ?></dd><dt><?= $t('person') ?></dt><dd><bdi><?= $h($activity['author_name']) ?></bdi></dd><dt><?= $t('participants') ?></dt><dd><?= $activity['participants'] !== null ? (int)$activity['participants'] : '—' ?></dd><dt><?= $t('criterion') ?></dt><dd><?= $criterion !== null ? $name($criterion['substandard_code']) : '—' ?></dd><dt><?= $t('recorded_at') ?></dt><dd><bdi><?= $h(substr((string)$activity['created_at'], 0, 16)) ?></bdi></dd></dl>
<?php if ($open): ?><form method="post" action="/activities/<?= $id ?>/delete" onsubmit="return confirm(<?= $h(json_encode($tr->get('confirm_delete_activity'))) ?>)"><?= csrfField() ?><button class="btn btn-secondary"><?= $t('delete_activity') ?></button></form><?php endif; ?></aside></div>
<p><a href="/activities"><?= $t('back_to_activities') ?></a></p>
</main></body></html>
