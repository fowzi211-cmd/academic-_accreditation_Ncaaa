<?php declare(strict_types=1);
$pageTitle = $tr->get('committees');
require dirname(__DIR__) . '/governed_documents/_head.php';
?>
<header class="doc-header"><div><h1><?= $t('committees') ?></h1><p><?= $t('committees_intro') ?></p></div><div class="doc-actions"><a class="btn btn-secondary" href="/committees/items"><?= $t('decision_register') ?></a><?php if ($canPlan): ?><a class="btn" href="/committees/new"><?= $t('new_committee') ?></a><?php endif; ?></div></header>
<?php if (!$committees): ?><p class="doc-empty"><?= $t($canPlan ? 'no_committees' : 'no_own_committees') ?></p><?php else: ?>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th scope="col"><?= $t('committee') ?></th><th scope="col"><?= $t('program') ?></th><th scope="col"><?= $t('members') ?></th><th scope="col"><?= $t('last_meeting') ?></th><th scope="col"><?= $t('open_decisions') ?></th></tr></thead><tbody>
<?php foreach ($committees as $row): ?><tr><td><a href="/committees/<?= (int)$row['id'] ?>"><bdi><?= $h($row['committee_name']) ?></bdi></a> <?php if ($row['status'] !== 'Active'): ?><span class="badge badge-muted"><?= $t('committee_archived') ?></span><?php endif; ?><small class="doc-hint"><?= $t('kind_' . $row['committee_kind']) ?><?= $row['own_role'] !== null ? ' · ' . $t('your_role', ['role' => $tr->get('role_' . $row['own_role'])]) : '' ?></small></td>
<td><?= $row['program_name'] !== null ? '<bdi>' . $h($row['program_name'] . ' ' . $row['program_code']) . '</bdi>' : $t('all_programs') ?></td><td><?= (int)$row['member_count'] ?></td><td><bdi><?= $h($row['last_meeting'] ?? '—') ?></bdi></td><td><?= (int)$row['open_items'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</main></body></html>
