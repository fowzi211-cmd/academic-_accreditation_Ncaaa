<?php declare(strict_types=1); $pageTitle = $tr->get('documents'); require __DIR__ . '/_head.php'; $today = date('Y-m-d'); ?>
<header class="doc-header"><div><h1><?= $t('documents') ?></h1><p><?= $t('documents_intro') ?></p></div>
<?php if ($canCreate): ?><a class="btn" href="/documents/create"><?= $t('new_document') ?></a><?php endif; ?></header>
<nav class="doc-counts" aria-label="<?= $t('summary') ?>">
<?php foreach ($counts as $state => $count): if ($state === 'open' && !$seesDrafts) continue; ?>
<a href="/documents?state=<?= $state ?>" class="<?= $state === 'overdue' && $count > 0 ? 'is-late' : '' ?>"><strong><?= (int)$count ?></strong><span><?= $t('state_' . $state) ?></span></a>
<?php endforeach; ?></nav>
<form method="get" action="/documents" class="doc-filters">
<label><?= $t('search') ?><input type="search" name="q" value="<?= $h($filters['q']) ?>"></label>
<label><?= $t('type') ?><select name="type"><option value=""><?= $t('all') ?></option><?php foreach (\QualitySystem\Domain\GovernedDocument\DocumentWorkflow::TYPES as $type): ?><option value="<?= $type ?>"<?= $filters['type'] === $type ? ' selected' : '' ?>><?= $t('type_' . $type) ?></option><?php endforeach; ?></select></label>
<label><?= $t('state') ?><select name="state"><option value=""><?= $t('all') ?></option><?php foreach ($seesDrafts ? ['published', 'open', 'overdue', 'due', 'retired'] : ['published', 'overdue', 'due'] as $state): ?><option value="<?= $state ?>"<?= $filters['state'] === $state ? ' selected' : '' ?>><?= $t('state_' . $state) ?></option><?php endforeach; ?></select></label>
<button class="btn" type="submit"><?= $t('apply') ?></button>
</form>
<?php if (!$rows): ?><p class="doc-empty"><?= $t(implode('', $filters) === '' ? 'no_documents' : 'no_matches') ?></p><?php else: ?>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('code') ?></th><th><?= $t('title') ?></th><th><?= $t('type') ?></th><th><?= $t('scope') ?></th><th><?= $t('published_version') ?></th><?php if ($seesDrafts): ?><th><?= $t('in_progress') ?></th><?php endif; ?><th><?= $t('next_review') ?></th><th><?= $t('owner') ?></th></tr></thead><tbody>
<?php foreach ($rows as $row): $late = $row['status'] === 'Active' && $row['next_review_date'] !== null && $row['next_review_date'] < $today; ?>
<tr><td><bdi><?= $h($row['doc_code']) ?></bdi></td><td><a href="/documents/<?= (int)$row['id'] ?>"><bdi><?= $h($row['published_title'] ?? $row['open_title']) ?></bdi></a><?= $row['status'] === 'Retired' ? ' ' . $badge('Retired') : '' ?></td><td><?= $t('type_' . $row['doc_type']) ?></td><td><bdi><?= $row['program_name'] !== null ? $h($row['program_name']) : $t('general_scope') ?></bdi></td>
<td><?= $row['published_id'] ? $label($row, 'published') : '—' ?></td><?php if ($seesDrafts): ?><td><?= $row['open_id'] ? $label($row, 'open') . ' ' . $badge($row['open_status']) : '—' ?></td><?php endif; ?>
<td<?= $late ? ' class="is-late"' : '' ?>><?= $h($row['next_review_date'] ?? '—') ?><?= $late ? ' · ' . $t('overdue') : '' ?></td><td><bdi><?= $h($row['owner_name'] ?? '—') ?></bdi></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</main></body></html>
