<?php declare(strict_types=1);
use QualitySystem\Domain\Activity\ActivityRules;
$pageTitle = $tr->get('activities');
require dirname(__DIR__) . '/governed_documents/_head.php';
$base = ['program' => $program, 'cycle' => $cycle['id'] ?? 'all'];
$link = static fn(array $extra, string $path = '/activities'): string => $h($path . '?' . http_build_query($base + array_filter($extra, static fn($v) => $v !== '')));
$keep = array_diff_key($filters, ['state' => 1]);
$counts = array_count_values(array_column($rows, 'state'));
$colour = ['new' => 'warning', 'returned' => 'danger', 'used' => 'success', 'noted' => 'muted'];
?>
<header class="doc-header"><div><h1><?= $t('activities') ?></h1><p><?= $t('activities_intro') ?></p></div><div class="doc-actions"><?php if ($rows): ?><a class="btn btn-secondary" href="<?= $link($filters, '/activities/export') ?>"><?= $t('download_activities') ?></a><?php endif; ?></div></header>
<?php if ($saved): require __DIR__ . '/_saved.php'; endif; ?>
<?php if (isset($_GET['deleted'])): ?><p class="doc-note" role="status"><?= $t('activity_deleted') ?></p><?php endif; ?>
<?php if ($form !== null) require __DIR__ . '/_quick.php'; ?>
<form method="get" action="/activities" class="doc-filters">
<label><?= $t('program') ?><select name="program" onchange="this.form.submit()"><?php foreach ($programs as $item): ?><option value="<?= (int)$item['id'] ?>"<?= (int)$item['id'] === $program ? ' selected' : '' ?>><?= $h($item['program_name'] . ' ' . $item['program_code'] . ' ' . $item['specification_version']) ?></option><?php endforeach; ?></select></label>
<label><?= $t('cycle') ?><select name="cycle" onchange="this.form.submit()"><option value="all"><?= $t('all') ?></option><?php foreach ($cycles as $item): ?><option value="<?= (int)$item['id'] ?>"<?= (int)$item['id'] === (int)($cycle['id'] ?? 0) ? ' selected' : '' ?>><?= $h($item['label']) ?></option><?php endforeach; ?></select></label>
<label><?= $t('activity_type') ?><select name="type" onchange="this.form.submit()"><option value=""><?= $t('all') ?></option><?php foreach (array_keys(ActivityRules::TYPES) as $type): ?><option value="<?= $type ?>"<?= $filters['type'] === $type ? ' selected' : '' ?>><?= $t("activity_type_$type") ?></option><?php endforeach; ?></select></label>
<noscript><button class="btn"><?= $t('apply') ?></button></noscript></form>
<p class="doc-actions req-tabs"><a href="<?= $link($keep) ?>"<?= $filters['state'] === '' ? ' aria-current="true"' : '' ?>><?= $t('all') ?> (<?= count($rows) ?>)</a><?php foreach (ActivityRules::STATES as $state): ?><a href="<?= $link(['state' => $state] + $keep) ?>"<?= $filters['state'] === $state ? ' aria-current="true"' : '' ?>><?= $t("activity_$state") ?> (<?= $counts[$state] ?? 0 ?>)</a><?php endforeach; ?><?php if ($canSeeAll && $form !== null): ?><a href="<?= $link(['mine' => $filters['mine'] === '1' ? '' : '1', 'type' => $filters['type'], 'state' => $filters['state']]) ?>"<?= $filters['mine'] === '1' ? ' aria-current="true"' : '' ?>><?= $t('my_activities') ?></a><?php endif; ?></p>
<?php if (!$shown): ?><p class="doc-empty"><?= $t('no_activities') ?></p><?php else: ?>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('activity_date') ?></th><th><?= $t('activity') ?></th><th><?= $t('person') ?></th><th><?= $t('criterion') ?></th><th><?= $t('state') ?></th></tr></thead><tbody>
<?php foreach ($shown as $row): ?><tr><td><bdi><?= $h($row['activity_date']) ?></bdi></td><td><a href="/activities/<?= (int)$row['id'] ?>"><bdi><?= $h($row['title']) ?></bdi></a><small class="doc-hint"><?= $t('activity_type_' . $row['type_key']) ?> · <?= $t('files_count', ['count' => $row['file_count']]) ?></small></td><td><bdi><?= $h($row['author_name']) ?></bdi></td><td><bdi><?= $h($row['substandard_code'] ?? '—') ?></bdi></td><td><span class="badge badge-<?= $colour[$row['state']] ?>"><?= $t('activity_' . $row['state']) ?></span></td></tr><?php endforeach; ?></tbody></table></div>
<?php if ($total > count($shown)): ?><p class="doc-hint"><?= $t('shown_of', ['shown' => count($shown), 'total' => $total]) ?></p><?php endif; ?><?php endif; ?>
<?php if ($people): ?><section class="doc-section" id="people"><h2><?= $t('activity_people') ?></h2><div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('person') ?></th><th><?= $t('last_30_days') ?></th><th><?= $t('last_activity') ?></th></tr></thead><tbody>
<?php foreach ($people as $person): ?><tr><td><a href="<?= $h('/activities?' . http_build_query(['program' => $program, 'cycle' => 'all', 'author' => $person['id']])) ?>"><bdi><?= $h($person['full_name']) ?></bdi></a></td><td<?= (int)$person['recent'] === 0 ? ' class="is-late"' : '' ?>><?= (int)$person['recent'] ?></td><td><bdi><?= $h($person['last_date'] ?? '—') ?></bdi></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
</main></body></html>
