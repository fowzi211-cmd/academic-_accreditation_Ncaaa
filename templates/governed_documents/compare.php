<?php declare(strict_types=1); $pageTitle = $tr->get('compare_versions'); require __DIR__ . '/_head.php'; $id = (int)$document['id']; $docDirection = $document['language'] === 'en' ? 'ltr' : 'rtl'; ?>
<h1><?= $t('compare_versions') ?></h1><p><bdi><?= $h($document['doc_code'] . ' · ' . $new['title']) ?></bdi></p>
<form method="get" class="doc-filters"><?php foreach (['from' => $old, 'to' => $new] as $name => $chosen): ?><label><?= $t('compare_' . $name) ?><select name="<?= $name ?>"><?php foreach ($versions as $row): ?><option value="<?= (int)$row['id'] ?>"<?= (int)$row['id'] === (int)$chosen['id'] ? ' selected' : '' ?>><?= $label($row) ?> · <?= $t('status_' . $row['status']) ?></option><?php endforeach; ?></select></label><?php endforeach; ?><button class="btn"><?= $t('apply') ?></button></form>
<?php if ($old['title'] !== $new['title']): ?><p><strong><?= $t('title') ?>:</strong> <del><?= $h($old['title']) ?></del> <ins><?= $h($new['title']) ?></ins></p><?php endif; ?>
<?php if ($old['file_sha256'] !== $new['file_sha256']): ?><p class="doc-note"><?= $t('file_differs') ?></p><?php endif; ?>
<?php $changes = array_filter($diff, static fn(array $s): bool => $s['status'] !== 'same'); if (!$changes): ?><p class="doc-empty"><?= $t('no_text_changes') ?></p><?php endif; ?>
<?php foreach ($changes as $section): ?><section class="doc-diff" dir="<?= $docDirection ?>"><h2><?= $h($section['heading']) ?> <span class="badge badge-<?= ['added' => 'success', 'removed' => 'danger', 'changed' => 'warning'][$section['status']] ?>"><?= $t('diff_' . $section['status']) ?></span></h2>
<?php foreach ($section['lines'] as [$kind, $line]): ?><p><?= $kind === '+' ? '<ins>' . $h($line) . '</ins>' : ($kind === '-' ? '<del>' . $h($line) . '</del>' : $h($line)) ?></p><?php endforeach; ?></section><?php endforeach; ?>
<p><a href="/documents/<?= $id ?>"><?= $t('back_to_document') ?></a></p>
</main></body></html>
