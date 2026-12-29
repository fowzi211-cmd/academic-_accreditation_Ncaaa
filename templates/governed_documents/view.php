<?php declare(strict_types=1);
use QualitySystem\Domain\GovernedDocument\DocumentText;
$pageTitle = $version['title'];
require __DIR__ . '/_head.php';
$id = (int)$document['id'];
$docDirection = $document['language'] === 'en' ? 'ltr' : 'rtl';
$typed = static fn(string $key): string => $h(is_string($input[$key] ?? null) ? $input[$key] : '');
$steps = ['Draft', 'In Review', 'Ready for Committee', 'Approved', 'Published'];
$position = $version['status'] === 'Superseded' ? 5 : array_search($version['status'], $steps, true);
$versionFields = '<input type="hidden" name="version_id" value="' . (int)$version['id'] . '"><input type="hidden" name="content_revision" value="' . (int)$version['content_revision'] . '">';
$active = $document['status'] === 'Active';
$approvals = array_values(array_filter($decisions, static fn(array $d): bool => (int)$d['version_id'] === (int)$version['id']));
?>
<header class="doc-header"><div><p><bdi><?= $h($document['doc_code']) ?></bdi> · <?= $t('type_' . $document['doc_type']) ?> · <bdi><?= $document['program_name'] !== null ? $h($document['program_name']) : $t('general_scope') ?></bdi></p>
<h1><bdi><?= $h($version['title']) ?></bdi></h1><p><?= $t('version') ?> <?= $label($version) ?> <?= $badge($version['status']) ?><?= $active ? '' : ' ' . $badge('Retired') ?></p></div>
<div class="doc-actions"><a class="btn btn-secondary" href="/documents/<?= $id ?>/export?version=<?= (int)$version['id'] ?>"><?= $t('download_word') ?></a>
<?php if ($version['file_storage_key']): ?><a class="btn btn-secondary" href="/documents/<?= $id ?>/file?version=<?= (int)$version['id'] ?>"><?= $t('download_file') ?></a><?php endif; ?>
<?php if ($isOpen && $version['status'] === 'Draft' && $canChange): ?><a class="btn" href="/documents/<?= $id ?>/edit"><?= $t('edit_draft') ?></a><?php endif; ?></div></header>
<ol class="doc-steps"><?php foreach ($steps as $index => $step): ?><li class="<?= $index < $position ? 'is-done' : ($index === $position ? 'is-now' : '') ?>"<?= $index === $position ? ' aria-current="step"' : '' ?>><?= $t('status_' . $step) ?></li><?php endforeach; ?></ol>
<?php if ($intact === false): ?><p class="alert-error" role="alert"><?= $t('integrity_failed') ?></p><?php endif; ?>
<?php if ($document['open_id'] && !$isOpen): ?><p class="doc-note"><?= $t('open_version_exists', ['version' => $label($document, 'open')]) ?> <a href="/documents/<?= $id ?>?version=<?= (int)$document['open_id'] ?>"><?= $t('open_it') ?></a></p><?php endif; ?>

<?php if ($isOpen && $active): ?>
<?php if ($version['status'] === 'Draft' && $canChange): ?>
<section class="doc-next"><h2><?= $t('next_step') ?></h2><p><?= $t('step_submit') ?></p><form method="post" action="/documents/<?= $id ?>/workflow"><?= csrfField() . $versionFields ?><button class="btn" name="action" value="submit"><?= $t('action_submit') ?></button></form></section>
<?php elseif ($version['status'] === 'In Review'): ?>
<section class="doc-next"><h2><?= $t('next_step') ?></h2>
<?php if ($canReview): ?><p><?= $t($ownWork ? 'step_review_own' : 'step_review') ?></p><form method="post" action="/documents/<?= $id ?>/workflow"><?= csrfField() . $versionFields ?><label><?= $t('note') ?><textarea name="note" rows="2"><?= $typed('note') ?></textarea></label><p class="doc-actions"><?php if (!$ownWork): ?><button class="btn" name="action" value="endorse"><?= $t('action_endorse') ?></button><?php endif; ?><button class="btn btn-secondary" name="action" value="return"><?= $t('action_return') ?></button></p></form>
<?php else: ?><p><?= $t('waiting_review') ?></p><?php endif; ?></section>
<?php elseif ($version['status'] === 'Ready for Committee'): ?>
<section class="doc-next"><h2><?= $t('next_step') ?></h2>
<?php if ($canApprove): ?><p><?= $t('step_committee') ?></p>
<?php if (!$meetings): ?><p class="doc-note"><?= $t('no_meetings') ?> <a href="/committees.php"><?= $t('open_committees') ?></a></p><?php else: ?>
<form method="post" action="/documents/<?= $id ?>/workflow"><?= csrfField() . $versionFields ?><div class="doc-grid">
<label class="is-wide"><?= $t('meeting') ?> *<select name="meeting_id" required><option value=""><?= $t('select') ?></option><?php foreach ($meetings as $meeting): ?><option value="<?= (int)$meeting['id'] ?>"<?= $meeting['quorum_met'] ? '' : ' disabled' ?><?= $typed('meeting_id') === (string)$meeting['id'] ? ' selected' : '' ?>><?= $h($meeting['meeting_date'] . ' · ' . $meeting['committee_name'] . ' · ' . $meeting['meeting_title']) ?> · <?= $t($meeting['quorum_met'] ? 'attendance' : 'attendance_short', ['present' => $meeting['present_count'], 'required' => $meeting['required_count']]) ?></option><?php endforeach; ?></select><small><?= $t('meeting_hint') ?></small></label>
<label><?= $t('decision_reference') ?> *<input name="decision_reference" maxlength="100" required value="<?= $typed('decision_reference') ?>"></label>
<label><?= $t('note') ?><textarea name="note" rows="2"><?= $typed('note') ?></textarea></label></div>
<p class="doc-actions"><button class="btn" name="action" value="approve"><?= $t('action_approve') ?></button><button class="btn btn-secondary" name="action" value="committee_return"><?= $t('action_committee_return') ?></button></p></form><?php endif; ?>
<?php else: ?><p><?= $t('waiting_committee') ?></p><?php endif; ?></section>
<?php elseif ($version['status'] === 'Approved'): ?>
<section class="doc-next"><h2><?= $t('next_step') ?></h2>
<?php if ($canApprove): ?><p><?= $t('step_publish') ?></p><form method="post" action="/documents/<?= $id ?>/workflow"><?= csrfField() . $versionFields ?><label><?= $t('effective_date') ?> *<input type="date" name="effective_date" required min="<?= $h($approvals[0]['meeting_date'] ?? '') ?>" max="<?= date('Y-m-d') ?>" value="<?= $typed('effective_date') ?: date('Y-m-d') ?>"></label><p><button class="btn" name="action" value="publish"><?= $t('action_publish') ?></button></p></form>
<?php else: ?><p><?= $t('waiting_publish') ?></p><?php endif; ?></section>
<?php endif; ?>
<?php elseif ($version['status'] === 'Published' && !$document['open_id'] && $canChange): ?>
<details class="doc-next"<?= $problems ? ' open' : '' ?>><summary><?= $t('start_amendment') ?></summary><form method="post" action="/documents/<?= $id ?>/versions"><?= csrfField() ?>
<label><?= $t('change_reason') ?> *<textarea name="change_reason" rows="2" required><?= $typed('change_reason') ?></textarea></label>
<fieldset class="doc-choice"><legend><?= $t('change_type') ?></legend><label><input type="radio" name="change_type" value="Major" checked> <?= $t('change_major') ?></label><label><input type="radio" name="change_type" value="Minor"> <?= $t('change_minor') ?></label></fieldset>
<button class="btn"><?= $t('create_version') ?></button></form></details>
<?php endif; ?>

<div class="doc-columns"><article class="doc-body" lang="<?= $h($document['language']) ?>" dir="<?= $docDirection ?>">
<?php foreach ($sections as $index => $section): ?><h2><?= $index + 1 ?>. <?= $h($section['heading']) ?></h2><?= trim((string)$section['body']) !== '' ? DocumentText::html((string)$section['body']) : '<p class="doc-hint">' . $t('empty_section') . '</p>' ?><?php endforeach; ?>
<?php if (!$sections): ?><p><?= $t('content_in_file') ?></p><?php endif; ?></article>
<aside><h2><?= $t('details') ?></h2><dl>
<dt><?= $t('owner') ?></dt><dd><bdi><?= $h($document['owner_name'] ?? '—') ?></bdi></dd>
<dt><?= $t('prepared_by') ?></dt><dd><bdi><?= $h($version['prepared_by_name'] ?? '—') ?></bdi></dd>
<dt><?= $t('reviewed_by') ?></dt><dd><bdi><?= $h($version['reviewed_by_name'] ?? '—') ?></bdi></dd>
<dt><?= $t('effective_date') ?></dt><dd><?= $h($version['effective_date'] ?? '—') ?></dd>
<dt><?= $t('next_review') ?></dt><dd><?= $h($version['next_review_date'] ?? '—') ?></dd>
<?php if ($version['change_reason']): ?><dt><?= $t('change_reason') ?></dt><dd><?= nl2br($h($version['change_reason'])) ?></dd><?php endif; ?>
<?php if ($version['change_summary']): ?><dt><?= $t('change_summary') ?></dt><dd><?= nl2br($h($version['change_summary'])) ?></dd><?php endif; ?></dl>
<h2><?= $t('committee_decision') ?></h2>
<?php if (!$approvals): ?><p><?= $t('no_decision') ?></p><?php endif; ?>
<?php foreach ($approvals as $decision): ?><div class="doc-decision"><strong><?= $t('decision_' . $decision['decision']) ?></strong> · <?= $t('decision_reference') ?> <bdi><?= $h($decision['decision_reference']) ?></bdi><br><a href="/committee_meeting_profile.php?id=<?= (int)$decision['meeting_id'] ?>"><bdi><?= $h($decision['committee_name'] . ' · ' . $decision['meeting_title']) ?></bdi></a><br><?= $h($decision['meeting_date']) ?> · <?= $t('attendance', ['present' => $decision['present_count'], 'required' => $decision['required_count']]) ?><?= $decision['notes'] ? '<br>' . nl2br($h($decision['notes'])) : '' ?></div><?php endforeach; ?>
</aside></div>

<?php if ($events): ?>
<section><header class="doc-header"><h2><?= $t('versions') ?></h2><?php if (count($versions) > 1): ?><a class="btn btn-secondary" href="/documents/<?= $id ?>/compare"><?= $t('compare_versions') ?></a><?php endif; ?></header>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('version') ?></th><th><?= $t('state') ?></th><th><?= $t('effective_date') ?></th><th><?= $t('approved_in') ?></th><th><?= $t('change_summary') ?></th></tr></thead><tbody>
<?php foreach ($versions as $row): $approval = array_values(array_filter($decisions, static fn(array $d): bool => (int)$d['version_id'] === (int)$row['id'] && $d['decision'] === 'Approved'))[0] ?? null; ?>
<tr><td><a href="/documents/<?= $id ?>?version=<?= (int)$row['id'] ?>"><?= $label($row) ?></a></td><td><?= $badge($row['status']) ?></td><td><?= $h($row['effective_date'] ?? '—') ?></td><td><bdi><?= $approval ? $h($approval['committee_name'] . ' · ' . $approval['meeting_date'] . ' · ' . $approval['decision_reference']) : '—' ?></bdi></td><td><?= nl2br($h($row['change_summary'] ?? '—')) ?></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<section><h2><?= $t('history') ?></h2><ul class="doc-history"><?php foreach ($events as $event): ?><li><time><?= $h(substr((string)$event['created_at'], 0, 16)) ?></time><span><strong><?= $t('event_' . $event['action']) ?></strong><?= $event['version_label'] ? ' · ' . $t('version') . ' ' . $h($event['version_label']) : '' ?> · <bdi><?= $h($event['user_name']) ?></bdi><?= $event['note'] ? '<br>' . nl2br($h($event['note'])) : '' ?></span></li><?php endforeach; ?></ul></section>
<?php endif; ?>

<?php if ($canApprove || $canDelete): ?><details class="doc-manage"><summary><?= $t('manage') ?></summary>
<?php if ($canApprove && $document['published_id'] && ($active ? !$document['open_id'] : true)): ?><form method="post" action="/documents/<?= $id ?>/status"><?= csrfField() ?><input type="hidden" name="status" value="<?= $active ? 'Retired' : 'Active' ?>"><label><?= $t($active ? 'retire_reason' : 'reactivate_reason') ?> *<textarea name="note" rows="2" required></textarea></label><button class="btn btn-secondary"><?= $t($active ? 'retire' : 'reactivate') ?></button></form><?php endif; ?>
<?php if ($canDelete && !$decisions): ?><form method="post" action="/documents/<?= $id ?>/delete" onsubmit="return confirm(this.dataset.confirm)" data-confirm="<?= $t('confirm_delete') ?>"><?= csrfField() ?><p><?= $t('delete_hint') ?></p><button class="btn btn-danger"><?= $t('delete') ?></button></form><?php elseif ($canDelete): ?><p><?= $t('delete_blocked') ?></p><?php endif; ?></details><?php endif; ?>
<p><a href="/documents"><?= $t('back_to_documents') ?></a></p>
</main></body></html>
