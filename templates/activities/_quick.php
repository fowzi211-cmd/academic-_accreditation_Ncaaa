<?php /** Quick entry, shown in the activity log and in today's work. Expects $form, $input, $from. */ $criteria = $form['criteria']; ?>
<section class="doc-next" id="record"><h2><?= $t('record_activity') ?></h2>
<?php if ($form['last'] === null || $form['last'] < date('Y-m-d', strtotime('-7 days'))): ?><p><?= $form['last'] === null ? $t('no_entry_yet') : $t('last_entry', ['date' => $form['last']]) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data" action="/activities"><?= csrfField() ?><input type="hidden" name="from" value="<?= $h($from) ?>">
<?php if (count($form['programs']) > 1): ?><label><?= $t('program') ?><select name="program"><?php foreach ($form['programs'] as $item): ?><option value="<?= (int)$item['id'] ?>"<?= (int)$item['id'] === $form['program'] ? ' selected' : '' ?>><?= $h($item['program_name'] . ' ' . $item['program_code'] . ' ' . $item['specification_version']) ?></option><?php endforeach; ?></select></label><?php else: ?><input type="hidden" name="program" value="<?= $form['program'] ?>"><?php endif; ?>
<?php require __DIR__ . '/_fields.php'; ?>
<button class="btn"><?= $t('save_activity') ?></button></form></section>
