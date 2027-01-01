<?php declare(strict_types=1);
use QualitySystem\Domain\AnnualCycle\AnnualCycleRules;
$pageTitle = $tr->get('annual_report') . ' ' . $cycle['label'];
require dirname(__DIR__) . '/governed_documents/_head.php';
$approved = ($report['status'] ?? '') === 'Approved';
$revision = is_string($input['revision'] ?? null) ? $input['revision'] : (string)($report['revision'] ?? 1);
$fields = '<input type="hidden" name="program" value="' . (int)$program . '"><input type="hidden" name="cycle" value="' . (int)$cycle['id'] . '"><input type="hidden" name="revision" value="' . $h($revision) . '">';
$typed = static fn(string $key): string => $h(is_string($input[$key] ?? null) ? $input[$key] : '');
?>
<header class="doc-header"><div><h1><?= $h($pageTitle) ?></h1><p><span class="badge badge-<?= $approved ? 'success' : 'warning' ?>"><?= $t($approved ? 'status_Approved' : 'status_Draft') ?></span><?php if ($approved): ?> <bdi><?= $h($report['meeting_label'] . ' · ' . $report['meeting_date']) ?></bdi> · <?= $t('decision_reference') ?> <bdi><?= $h($report['decision_reference']) ?></bdi><?php elseif (!empty($report['updated_at'])): ?> <?= $t('last_saved') ?> <bdi><?= $h($report['updated_by_name']) ?></bdi> · <bdi><?= $h(substr($report['updated_at'], 0, 16)) ?></bdi><?php endif; ?></p></div><div class="doc-actions"><a class="btn btn-secondary" href="/annual-cycle/report/export<?= $h($query) ?>"><?= $t('download_word') ?></a></div></header>
<?php if (isset($_GET['saved'])): ?><p class="doc-note" role="status"><?= $t($approved ? 'report_approved_done' : 'report_saved') ?></p><?php endif; ?>
<?php if ($write): ?><p><?= $t('report_intro') ?></p><form method="post" action="/annual-cycle/report"><?= csrfField() . $fields ?><?php endif; ?>
<?php foreach (AnnualCycleRules::SECTIONS as $key => $required): $body = trim((string)($bodies[$key] ?? '')); ?><section class="doc-section"><h2><?= $t("report_$key") ?><?= $write && $required ? ' *' : '' ?></h2>
<?php if (isset($tables[$key])): ?><div class="doc-scroll"><table class="doc-table"><?php foreach ($tables[$key] as $line => $cells): $cell = $line === 0 ? 'th' : 'td'; ?><tr><?php foreach ($cells as $value): ?><<?= $cell ?>><bdi><?= $h($value) ?></bdi></<?= $cell ?>><?php endforeach; ?></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php if ($write): ?><label><?= $t(isset($tables[$key]) ? 'your_reading' : 'section_text') ?><textarea name="sections[<?= $key ?>]" rows="4" maxlength="20000"><?= $h($body) ?></textarea><small><?= $t("report_{$key}_hint") ?></small></label><?php elseif ($body !== ''): ?><p><?= nl2br($h($body)) ?></p><?php elseif (!isset($tables[$key])): ?><p class="doc-hint"><?= $t('section_empty') ?></p><?php endif; ?></section><?php endforeach; ?>
<?php if ($write): ?><button class="btn"><?= $t('save_report') ?></button></form>
<section class="doc-next" id="approve"><h2><?= $t('approve_report') ?></h2>
<?php if ($unwritten): ?><p><?= $t('report_unwritten') ?> <?= implode('، ', array_map(static fn(string $key): string => $t("report_$key"), $unwritten)) ?></p>
<?php elseif (!$canApprove): ?><p><?= $t('waiting_committee') ?></p>
<?php elseif (!$meetings): ?><p><?= $t('no_meetings_year') ?> <a href="/committees.php"><?= $t('open_committees') ?></a></p>
<?php else: ?><p><?= $t('approve_report_hint') ?></p><form method="post" action="/annual-cycle/report/approve"><?= csrfField() . $fields ?><div class="doc-grid"><label class="is-wide"><?= $t('meeting') ?> *<select name="meeting_id" required><option value=""><?= $t('select') ?></option><?php foreach ($meetings as $meeting): ?><option value="<?= (int)$meeting['id'] ?>"<?= $meeting['quorum_met'] ? '' : ' disabled' ?><?= $typed('meeting_id') === (string)$meeting['id'] ? ' selected' : '' ?>><?= $h($meeting['meeting_date'] . ' · ' . $meeting['committee_name'] . ' · ' . $meeting['meeting_title']) ?> · <?= $t($meeting['quorum_met'] ? 'attendance' : 'attendance_short', ['present' => $meeting['present_count'], 'required' => $meeting['required_count']]) ?></option><?php endforeach; ?></select></label>
<label><?= $t('decision_reference') ?> *<input name="decision_reference" required maxlength="100" value="<?= $typed('decision_reference') ?>"></label></div><button class="btn"><?= $t('approve_report') ?></button></form><?php endif; ?></section>
<?php elseif ($approved && $canApprove): ?><form method="post" action="/annual-cycle/report/reopen" onsubmit="return confirm(<?= $h(json_encode($tr->get('confirm_reopen'))) ?>)"><?= csrfField() . $fields ?><button class="btn btn-secondary"><?= $t('reopen_report') ?></button></form><?php endif; ?>
<p><a href="/annual-cycle<?= $h($query) ?>"><?= $t('back_to_annual') ?></a></p>
</main></body></html>
