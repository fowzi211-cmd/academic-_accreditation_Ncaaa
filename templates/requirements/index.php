<?php declare(strict_types=1);
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Services\RequirementGapReport;
$pageTitle = $tr->get('requirements');
require dirname(__DIR__) . '/governed_documents/_head.php';
$stateBadge = static fn(string $state): string => '<span class="badge badge-' . ['complete' => 'success', 'awaiting' => 'info', 'progress' => 'warning', 'returned' => 'warning', 'expired' => 'danger', 'missing' => 'danger'][$state] . '">' . $t('reqstate_' . $state) . '</span>';
$link = static fn(array $extra): string => $h('/requirements' . $query . '&' . http_build_query(array_filter($extra, static fn($v) => $v !== '')));
$states = array_column($rows, 'state');
$applicable = count(array_diff($states, ['not_applicable']));
$counts = ['gaps' => count(array_filter($states, static fn($s) => !in_array($s, RequirementRules::CLOSED, true))), 'late' => count(array_filter($rows, static fn($r) => $r['late'])), 'awaiting' => count(array_keys($states, 'awaiting', true)), 'unassigned' => count(array_filter($rows, static fn($r) => $r['owner_name'] === null && $r['state'] !== 'not_applicable'))];
$standards = [];
foreach ($rows as $row) $standards[(int)$row['standard_id']][] = $row;
?>
<header class="doc-header"><div><h1><?= $t('requirements') ?></h1><p><?= $t('requirements_intro') ?></p></div><div class="doc-actions">
<?php if ($rows): ?><a class="btn btn-secondary" href="/requirements/export<?= $h($query) ?>"><?= $t('download_gaps') ?></a><?php endif; ?>
<?php if ($canPlan): ?><a class="btn btn-secondary" href="/requirements/setup<?= $h($query) ?>"><?= $t('setup') ?></a><?php endif; ?>
<?php if ($canCatalogue): ?><a class="btn" href="/requirements/new<?= $h($query) ?>"><?= $t('new_requirement') ?></a><?php endif; ?></div></header>
<?php require __DIR__ . '/_period.php'; ?>
<?php if ($cycle === null): ?><p class="doc-note"><?= $t('no_cycle') ?><?php if ($canPlan): ?> <a class="btn" href="/academic-years?program=<?= (int)$program ?>"><?= $t('year_add') ?></a><?php endif; ?></p><?php endif; ?>
<?php if (!$rows): ?><p class="doc-empty"><?= $t($canPlan ? 'no_requirements' : 'none_assigned') ?></p><?php else: ?>
<nav class="doc-counts" aria-label="<?= $t('summary') ?>">
<a href="<?= $link([]) ?>"><strong><?= RequirementRules::percent($states) ?>%</strong><span><?= $t('complete_of', ['done' => count(array_keys($states, 'complete', true)), 'total' => $applicable]) ?></span></a>
<?php foreach ($counts as $state => $count): ?><a href="<?= $link(['state' => $state]) ?>" class="<?= $state === 'late' && $count ? 'is-late' : '' ?>"<?= $filters['state'] === $state ? ' aria-current="true"' : '' ?>><strong><?= $count ?></strong><span><?= $t('state_' . $state) ?></span></a><?php endforeach; ?></nav>
<div class="req-standards"><?php foreach ($standards as $id => $items): $percent = RequirementRules::percent(array_column($items, 'state')); ?>
<a href="<?= $link(['standard' => $filters['standard'] === (string)$id ? '' : (string)$id, 'state' => $filters['state'], 'mine' => $filters['mine']]) ?>"<?= $filters['standard'] === (string)$id ? ' aria-current="true"' : '' ?>><span><?= $h(RequirementCatalogue::standardName((string)$items[0]['standard_code'], (string)$items[0]['standard_title'], $tr->language)) ?></span><span class="req-bar"><span style="inline-size:<?= $percent ?>%"></span></span><strong><?= $percent ?>%</strong></a><?php endforeach; ?></div>
<p class="doc-actions req-tabs"><a href="<?= $link(['standard' => $filters['standard']]) ?>"<?= $filters['state'] === '' && $filters['mine'] === '' ? ' aria-current="true"' : '' ?>><?= $t('all') ?></a><a href="<?= $link(['mine' => '1', 'standard' => $filters['standard']]) ?>"<?= $filters['mine'] === '1' ? ' aria-current="true"' : '' ?>><?= $t('mine') ?></a><?php foreach (['gaps', 'late', 'missing', 'awaiting', 'returned', 'expired', 'complete', 'not_applicable', 'unassigned'] as $state): ?><a href="<?= $link(['state' => $state, 'standard' => $filters['standard'], 'mine' => $filters['mine']]) ?>"<?= $filters['state'] === $state ? ' aria-current="true"' : '' ?>><?= $t(isset($counts[$state]) ? 'state_' . $state : 'reqstate_' . $state) ?></a><?php endforeach; ?></p>
<?php if (!$shown): ?><p class="doc-empty"><?= $t('no_matching_requirements') ?></p><?php else: ?>
<div class="doc-scroll"><table class="doc-list req-list"><thead><tr><th><?= $t('requirement') ?></th><th><?= $t('state') ?></th><th><?= $t('owner') ?></th><th><?= $t('due_date') ?></th></tr></thead><tbody>
<?php $current = null; foreach ($shown as $row): if ($current !== $row['substandard_code']): $current = $row['substandard_code']; $short = RequirementCatalogue::criterionTitle($current, $tr->language); ?>
<tr class="req-criterion"><th colspan="4" scope="colgroup"><bdi><?= $h($current) ?></bdi> <?= $h($short ?? $row['substandard_text']) ?><?= $row['essential'] ? ' <span class="badge badge-info">' . $t('essential') . '</span>' : '' ?></th></tr><?php endif; ?>
<tr><td><a href="/requirements/<?= (int)$row['id'] ?><?= $h($query) ?>"><?= $h(RequirementGapReport::title($row, $tr->language)) ?></a></td>
<td><?= $row['state'] === 'not_applicable' ? '<span class="badge badge-muted">' . $t('reqstate_not_applicable') . '</span>' : $stateBadge($row['state']) ?><?= $row['check'] !== null && $row['check'][1] > 1 ? ' <bdi>' . $row['check'][0] . '/' . $row['check'][1] . '</bdi>' : '' ?></td>
<td><?= $row['owner_name'] !== null ? '<bdi>' . $h($row['owner_name']) . '</bdi>' : $t('function_' . $row['function_key']) . ' · <span class="is-late">' . $t('unassigned') . '</span>' ?></td>
<td<?= $row['late'] ? ' class="is-late"' : '' ?>><bdi><?= $h($row['due'] ?? '—') ?></bdi><?= $row['late'] ? ' · ' . $t('overdue') : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<p class="doc-hint"><?= $t('suggestions_notice') ?></p><?php endif; ?>
</main></body></html>
