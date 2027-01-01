<?php declare(strict_types=1);
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Domain\VisitFile\VisitFileRules;
use QualitySystem\Services\RequirementGapReport;
use QualitySystem\Services\VisitFileService;
$pageTitle = $tr->get('visit_file');
require dirname(__DIR__) . '/governed_documents/_head.php';
$open = array_filter($rows, static fn(array $r): bool => !in_array($r['state'], RequirementRules::CLOSED, true));
$essential = count(array_filter($open, static fn(array $r): bool => $r['essential']));
$leftOut = count(array_filter(array_merge(...array_column($rows, 'proof')), static fn(array $p): bool => $p['problem'] !== null));
$approved = count(array_filter($sections, static fn(array $s): bool => $s['status'] === 'Approved'));
$standards = [];
foreach ($rows as $row) $standards[(int)$row['standard_id']][] = $row;
$colour = ['complete' => 'success', 'awaiting' => 'info', 'progress' => 'warning', 'returned' => 'warning', 'expired' => 'danger', 'missing' => 'danger', 'not_applicable' => 'muted'];
?>
<header class="doc-header"><div><h1><?= $t('visit_file') ?></h1><p><?= $t('visit_intro') ?></p></div><?php if ($rows): ?><div class="doc-actions">
<a class="btn" href="/visit-file/download<?= $h($query) ?>"><?= $t('visit_download') ?></a>
<a class="btn btn-secondary" href="/visit-file/index<?= $h($query) ?>"><?= $t('visit_download_index') ?></a></div><?php endif; ?></header>
<?php require dirname(__DIR__) . '/requirements/_period.php'; ?>
<?php if ($cycle === null): ?><p class="doc-empty"><?= $t('visit_no_cycle') ?><?php if ($canPlan): ?> <a class="btn" href="/academic-years?program=<?= (int)$program ?>"><?= $t('year_add') ?></a><?php endif; ?></p>
<?php elseif (!$rows): ?><p class="doc-empty"><?= $t('visit_empty') ?> <a href="/requirements<?= $h($query) ?>"><?= $t('requirements') ?></a></p>
<?php else: ?>
<nav class="doc-counts" aria-label="<?= $t('summary') ?>">
<a href="#criteria"><strong><?= RequirementRules::percent(array_column($rows, 'state')) ?>%</strong><span><?= $t('readiness') ?></span></a>
<a href="#criteria"><strong><?= count($included) ?></strong><span><?= $t('visit_files_in', ['size' => VisitFileRules::size((int)array_sum(array_column($included, 'size')))]) ?></span></a>
<a href="/requirements<?= $h($query) ?>&amp;state=gaps" class="<?= $essential ? 'is-late' : '' ?>"><strong><?= count($open) ?></strong><span><?= $t('visit_open', ['count' => $essential]) ?></span></a>
<a href="#criteria" class="<?= $leftOut ? 'is-late' : '' ?>"><strong><?= $leftOut ?></strong><span><?= $t('visit_left_out') ?></span></a></nav>
<p class="doc-note"><?= $t('visit_privacy') ?></p>
<p class="doc-note"><?= $sections ? $t('visit_ssr_state', ['approved' => $approved, 'total' => count($sections)]) : $t('visit_ssr_none') ?> <a href="/ssr_builder.php"><?= $t('visit_ssr') ?></a></p>
<section id="criteria"><?php foreach ($standards as $items): ?>
<details class="doc-section visit-standard"><summary><strong><?= $h(RequirementCatalogue::standardName((string)$items[0]['standard_code'], (string)$items[0]['standard_title'], $tr->language)) ?></strong> <span><?= RequirementRules::percent(array_column($items, 'state')) ?>% · <?= $t('visit_standard_files', ['count' => count(VisitFileService::included($items))]) ?></span></summary>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th scope="col"><?= $t('criterion') ?></th><th scope="col"><?= $t('requirement') ?></th><th scope="col"><?= $t('state') ?></th><th scope="col"><?= $t('visit_proof') ?></th></tr></thead><tbody>
<?php foreach ($items as $row): ?><tr><td><bdi><?= $h($row['substandard_code']) ?></bdi><?php if ($row['essential']): ?> <span class="badge badge-info"><?= $t('essential') ?></span><?php endif; ?></td>
<td><a href="/requirements/<?= (int)$row['id'] . $h($query) ?>"><?= $h(RequirementGapReport::title($row, $tr->language)) ?></a></td>
<td><span class="badge badge-<?= $colour[$row['state']] ?>"><?= $t('reqstate_' . $row['state']) ?></span></td>
<td><?php if ($row['proof']): ?><ul class="visit-proof"><?php foreach ($row['proof'] as $proof): ?><li><?php $name = '<bdi>' . $h($proof['title']) . '</bdi>'; ?><?= $proof['link'] !== null ? '<a href="' . $h($proof['link']) . '">' . $name . '</a>' : $name ?><?php if ($proof['problem'] !== null): ?> <span class="is-late"><?= $t('visitproblem_' . $proof['problem']) ?></span><?php endif; ?></li><?php endforeach; ?></ul>
<?php elseif ($row['state'] === 'not_applicable'): ?><?= $h($row['not_applicable_reason']) ?>
<?php elseif ($row['check'] !== null): ?><?= $t('visit_from_records', ['done' => $row['check'][0], 'total' => $row['check'][1]]) ?>
<?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></details><?php endforeach; ?></section>
<?php endif; ?>
</main></body></html>
