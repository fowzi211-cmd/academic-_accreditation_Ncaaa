<?php
/** @var list<array> $universities @var ?array $edited @var array $input */
require dirname(__DIR__) . '/governed_documents/_head.php';
$value = static fn(string $key): string => $h(is_string($input[$key] ?? null) ? $input[$key] : '');
?>
<header class="doc-header"><div><h1><?= $t('portal_manage') ?></h1><p><?= $t('portal_manage_intro') ?></p></div><div class="doc-actions"><a class="btn btn-secondary" href="/portal"><?= $t('portal_open') ?></a></div></header>
<?php if (isset($_GET['saved'])): ?><p class="alert-success" role="status"><?= $t('portal_saved') ?></p><?php endif; ?>
<section class="doc-section"><h2><?= $t($edited ? 'portal_edit' : 'portal_add') ?></h2>
<form method="post" action="/portal/manage<?= $edited ? '/' . (int)$edited['id'] : '' ?>"><?= csrfField() ?><div class="doc-grid">
<label><?= $t('portal_name_ar') ?><input name="name_ar" required maxlength="255" value="<?= $value('name_ar') ?>"></label>
<label><?= $t('portal_name_en') ?><input name="name_en" maxlength="255" dir="ltr" value="<?= $value('name_en') ?>"></label>
<label class="is-wide"><?= $t('portal_address') ?><input name="address" type="url" required maxlength="190" dir="ltr" placeholder="https://quality.example.edu.sa" value="<?= $value('address') ?>"></label>
<label class="is-wide"><input type="checkbox" name="is_listed" value="1"<?= !empty($input['is_listed']) ? ' checked' : '' ?>> <?= $t('portal_listed') ?></label></div>
<div class="doc-actions"><button class="btn"><?= $t('save') ?></button><?php if ($edited): ?><a class="btn btn-secondary" href="/portal/manage"><?= $t('cancel') ?></a><?php endif; ?></div></form></section>
<?php if (!$universities): ?><p class="doc-empty"><?= $t('portal_empty') ?></p><?php else: ?>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th scope="col"><?= $t('portal_university') ?></th><th scope="col"><?= $t('portal_address') ?></th><th scope="col"><?= $t('state') ?></th><th scope="col"></th></tr></thead><tbody>
<?php foreach ($universities as $row): ?><tr><td><?= $h($row['name_ar']) ?><?php if ($row['name_en'] !== ''): ?><br><small dir="ltr"><?= $h($row['name_en']) ?></small><?php endif; ?></td><td><bdi dir="ltr"><?= $h($row['address']) ?></bdi></td><td><span class="badge badge-<?= $row['is_listed'] ? 'success' : 'muted' ?>"><?= $t($row['is_listed'] ? 'portal_shown' : 'portal_hidden') ?></span></td>
<td><div class="doc-actions"><a href="/portal/manage/<?= (int)$row['id'] ?>"><?= $t('edit') ?></a><form method="post" action="/portal/manage/<?= (int)$row['id'] ?>/delete" onsubmit="return confirm(this.dataset.ask)" data-ask="<?= $t('portal_delete_ask') ?>"><?= csrfField() ?><button class="btn btn-delete btn-small"><?= $t('delete') ?></button></form></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</main></body></html>
