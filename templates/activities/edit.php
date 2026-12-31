<?php declare(strict_types=1); $pageTitle = $tr->get('edit_activity'); require dirname(__DIR__) . '/governed_documents/_head.php'; $id = (int)$activity['id']; ?>
<h1><?= $t('edit_activity') ?></h1>
<?php if ($activity['state'] === 'returned'): ?><p class="doc-note"><?= nl2br($h($activity['decision_note'])) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data" action="/activities/<?= $id ?>/edit" class="doc-section"><?= csrfField() ?>
<?php require __DIR__ . '/_fields.php'; ?>
<p class="doc-actions"><button class="btn"><?= $t('save') ?></button><a class="btn btn-secondary" href="/activities/<?= $id ?>"><?= $t('cancel') ?></a></p></form>
</main></body></html>
