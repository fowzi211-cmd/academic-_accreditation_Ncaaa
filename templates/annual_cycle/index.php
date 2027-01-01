<?php declare(strict_types=1);
use QualitySystem\Domain\AnnualCycle\AnnualCycleRules;
use QualitySystem\Services\RequirementGapReport;
$pageTitle = $tr->get('annual_cycle');
require dirname(__DIR__) . '/governed_documents/_head.php';
$colour = ['complete' => 'success', 'awaiting' => 'info', 'progress' => 'warning', 'missing' => 'muted', 'late' => 'danger'];
$stateColour = ['Open' => 'warning', 'Done' => 'info', 'Verified' => 'success', 'Cancelled' => 'muted', 'Carried' => 'muted'];
$today = date('Y-m-d');
$states = array_column($actions, 'state');
$late = count(array_filter($actions, static fn(array $a): bool => $a['state'] === 'Open' && $a['due_date'] < $today));
$fields = '<input type="hidden" name="program" value="' . (int)$program . '"><input type="hidden" name="cycle" value="' . (int)($cycle['id'] ?? 0) . '">';
$approved = ($report['status'] ?? '') === 'Approved';
$message = is_string($_GET['saved'] ?? null) && in_array($_GET['saved'], ['plan', 'carried'], true) ? 'saved_' . $_GET['saved'] : null;
?>
<header class="doc-header"><div><h1><?= $t('annual_cycle') ?></h1><p><?= $t('annual_cycle_intro') ?></p></div></header>
<?php require dirname(__DIR__) . '/requirements/_period.php'; ?>
<?php if ($message): ?><p class="doc-note" role="status"><?= $t($message) ?></p><?php endif; ?>
<?php if ($cycle === null): ?><p class="doc-empty"><?= $t('annual_no_cycle') ?><?php if ($canPlan): ?> <a class="btn" href="/academic-years?program=<?= (int)$program ?>"><?= $t('year_add') ?></a><?php endif; ?></p><?php else: ?>
<nav class="doc-counts" aria-label="<?= $t('summary') ?>">
<a href="#steps"><strong><?= count(array_keys(array_column($steps, 'state'), 'complete', true)) ?>/<?= count($steps) ?></strong><span><?= $t('steps_complete') ?></span></a>
<a href="#plan"><strong><?= AnnualCycleRules::percent($states) ?>%</strong><span><?= $t('actions_verified') ?></span></a>
<a href="#plan" class="<?= $late ? 'is-late' : '' ?>"><strong><?= $late ?></strong><span><?= $t('actions_late') ?></span></a>
<a href="#report"><strong><?= $t($approved ? 'status_Approved' : ($report !== null ? 'status_Draft' : 'not_started')) ?></strong><span><?= $t('annual_report') ?></span></a></nav>
<section class="doc-section" id="steps"><h2><?= $t('year_steps') ?></h2>
<?php if ($unassigned && $canPlan): ?><p class="doc-note"><a href="/requirements<?= $h($query) ?>&amp;state=unassigned"><?= $t('unassigned_requirements', ['count' => $unassigned]) ?></a></p><?php endif; ?>
<?php if (!$steps): ?><p><?= $t('no_steps') ?><?php if ($canPlan): ?> <a href="/requirements<?= $h($query) ?>"><?= $t('requirements') ?></a><?php endif; ?></p><?php else: ?>
<ol class="year-steps"><?php foreach ($steps as $step): ?><li><details><summary><span class="year-step"><strong><?= $t('yearstep_' . $step['key']) ?></strong><span><?= $t('yearstep_done', ['done' => $step['done'], 'total' => $step['total']]) ?></span><span<?= $step['state'] === 'late' ? ' class="is-late"' : '' ?>><?= $step['due'] !== null ? '<bdi>' . $h($step['due']) . '</bdi>' : '—' ?></span><span class="badge badge-<?= $colour[$step['state']] ?>"><?= $t('stepstate_' . $step['state']) ?></span></span></summary>
<ul><?php foreach ($step['rows'] as $row): ?><li><?php $name = $h(RequirementGapReport::title($row, $tr->language)); ?><?= $canSeeAll ? '<a href="/requirements/' . (int)$row['id'] . $h($query) . '">' . $name . '</a>' : $name ?> · <?= $t('reqstate_' . $row['state']) ?><?= $row['check'] !== null && $row['check'][1] > 1 ? ' <bdi>' . $row['check'][0] . '/' . $row['check'][1] . '</bdi>' : '' ?> · <?= $row['owner_name'] !== null ? '<bdi>' . $h($row['owner_name']) . '</bdi>' : $t('unassigned') ?></li><?php endforeach; ?></ul></details></li><?php endforeach; ?></ol><?php endif; ?></section>
<section class="doc-section" id="plan"><header class="doc-header"><h2><?= $t('improvement_plan') ?></h2><div class="doc-actions">
<?php if ($canPlan): ?><a class="btn" href="/annual-cycle/actions/new<?= $h($query) ?>"><?= $t('new_action') ?></a><?php endif; ?>
<?php if ($canSeeAll && $actions): ?><a class="btn btn-secondary" href="/annual-cycle/plan/export<?= $h($query) ?>"><?= $t('download_word') ?></a><?php endif; ?>
<?php if ($canSavePlan): ?><form method="post" action="/annual-cycle/plan/proof"><?= csrfField() . $fields ?><button class="btn btn-secondary" title="<?= $t('plan_proof_hint') ?>"><?= $t('plan_as_proof') ?></button></form><?php endif; ?></div></header>
<?php if ($carry): ?><form method="post" action="/annual-cycle/carry" class="doc-note" style="margin-block-end:1rem"><?= csrfField() . $fields ?><p><?= $t('carry_offer', ['count' => $carry, 'year' => $previous['label']]) ?></p><button class="btn"><?= $t('carry_actions') ?></button></form><?php endif; ?>
<?php if (!$actions): ?><p><?= $t($canSeeAll ? 'no_actions' : 'no_own_actions') ?></p><?php else: ?>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('improvement_action') ?></th><th><?= $t('owner') ?></th><th><?= $t('due_date') ?></th><th><?= $t('state') ?></th></tr></thead><tbody>
<?php foreach ($actions as $row): $isLate = $row['state'] === 'Open' && $row['due_date'] < $today; ?><tr><td><a href="/annual-cycle/actions/<?= (int)$row['id'] ?>"><bdi><?= $h($row['title']) ?></bdi></a><small class="doc-hint"><?= $t('action_target') ?>: <bdi><?= $h($row['target']) ?></bdi></small></td><td><?= $row['owner_name'] !== null ? '<bdi>' . $h($row['owner_name']) . '</bdi>' : '<span class="is-late">' . $t('unassigned') . '</span>' ?></td><td<?= $isLate ? ' class="is-late"' : '' ?>><bdi><?= $h($row['due_date']) ?></bdi><?= $isLate ? ' · ' . $t('overdue') : '' ?></td><td><span class="badge badge-<?= $stateColour[$row['state']] ?>"><?= $t('action_' . $row['state']) ?></span><?= $row['state'] === 'Open' ? ' ' . (int)$row['percent'] . '%' : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php if ($suggestions): ?><details class="doc-manage"<?= $actions ? '' : ' open' ?>><summary><?= $t('results_need_action', ['count' => count($suggestions)]) ?></summary><ul class="req-links"><?php foreach (array_slice($suggestions, 0, 50, true) as $reference => $item): ?><li><div><strong><bdi><?= $h($item['title']) ?></bdi></strong><small><?= $t('source_' . $item['source_type']) ?><?= $item['target'] !== null ? ' · ' . $t('below_target', ['actual' => $item['actual'], 'target' => $item['target']]) : ' · <bdi>' . $h(mb_strimwidth($item['text'], 0, 160, '…')) . '</bdi>' ?></small></div><a class="btn btn-secondary" href="/annual-cycle/actions/new<?= $h($query) ?>&amp;from=<?= $h($reference) ?>"><?= $t('make_action') ?></a></li><?php endforeach; ?></ul></details><?php endif; ?></section>
<section class="doc-section" id="report"><h2><?= $t('annual_report') ?></h2><?php if ($approved): ?><p><?= $t('approved_in') ?> <bdi><?= $h($report['meeting_label'] . ' · ' . $report['meeting_date']) ?></bdi> · <?= $t('decision_reference') ?> <bdi><?= $h($report['decision_reference']) ?></bdi></p><?php else: ?><p><?= $t('annual_report_hint') ?></p><?php endif; ?>
<?php if ($approved || $canSeeAll): ?><p class="doc-actions"><a class="btn" href="/annual-cycle/report<?= $h($query) ?>"><?= $t($canPlan && !$approved ? 'write_report' : 'open_report') ?></a></p><?php endif; ?></section><?php endif; ?>
</main></body></html>
