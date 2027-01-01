<?php declare(strict_types=1);
$pageTitle = $tr->get('decision_register');
require dirname(__DIR__) . '/governed_documents/_head.php';
$today = date('Y-m-d');
$link = static fn(string $state): string => $h('/committees/items?' . http_build_query(array_filter(['committee' => $committee ?: null, 'state' => $state])));
$colour = ['Authority' => 'info', 'Open' => 'warning', 'Done' => 'info', 'Verified' => 'success', 'Rejected' => 'muted', 'Cancelled' => 'muted'];
?>
<header class="doc-header"><div><h1><?= $t('decision_register') ?></h1><p><?= $t('register_intro') ?></p></div></header>
<form method="get" class="doc-filters"><label><?= $t('committee') ?><select name="committee" onchange="this.form.submit()"><option value=""><?= $t('all') ?></option><?php foreach ($committees as $row): ?><option value="<?= (int)$row['id'] ?>"<?= (int)$row['id'] === $committee ? ' selected' : '' ?>><?= $h($row['committee_name']) ?></option><?php endforeach; ?></select></label><noscript><button class="btn"><?= $t('apply') ?></button></noscript></form>
<nav class="doc-counts" aria-label="<?= $t('summary') ?>"><?php foreach ($counts as $key => $count): ?><a href="<?= $link($filter === $key ? '' : $key) ?>" class="<?= $key === 'late' && $count ? 'is-late' : '' ?>"<?= $filter === $key ? ' aria-current="true"' : '' ?>><strong><?= $count ?></strong><span><?= $t("items_$key") ?></span></a><?php endforeach; ?></nav>
<?php if (!$items): ?><p class="doc-empty"><?= $t('no_decisions_here') ?></p><?php else: ?><div class="doc-scroll"><table class="doc-list"><thead><tr><th scope="col"><?= $t('decision') ?></th><th scope="col"><?= $t('meeting') ?></th><th scope="col"><?= $t('owner') ?></th><th scope="col"><?= $t('due_date') ?></th><th scope="col"><?= $t('state') ?></th></tr></thead><tbody>
<?php foreach ($items as $item): $late = $item['state'] === 'Open' && $item['target_date'] !== null && $item['target_date'] < $today; ?><tr><td><a href="/committees/items/<?= (int)$item['id'] ?>"><bdi><?= $h(mb_strimwidth($item['recommendation_text'], 0, 200, '…')) ?></bdi></a><small class="doc-hint"><?= $t('itemkind_' . $item['item_kind']) ?> · <bdi><?= $h($item['committee_name']) ?></bdi></small></td><td><bdi><?= $h($item['meeting_date'] ?? '—') ?></bdi></td><td><bdi><?= $h($item['owner_name'] ?? $tr->get('unassigned')) ?></bdi></td><td<?= $late ? ' class="is-late"' : '' ?>><bdi><?= $h($item['target_date'] ?? '—') ?></bdi></td><td><span class="badge badge-<?= $colour[$item['state']] ?>"><?= $t('itemstate_' . $item['state']) ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<p><a href="/committees"><?= $t('back_to_committees') ?></a></p>
</main></body></html>
