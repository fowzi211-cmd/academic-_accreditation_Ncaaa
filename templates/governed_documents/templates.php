<?php declare(strict_types=1); $pageTitle = $tr->get('new_document'); require __DIR__ . '/_head.php'; ?>
<h1><?= $t('choose_template') ?></h1><p><?= $t('choose_template_intro') ?></p>
<form method="get" action="/documents/create">
<fieldset class="doc-choice"><legend><?= $t('document_language') ?></legend>
<label><input type="radio" name="language" value="ar"<?= $language === 'ar' ? ' checked' : '' ?>> العربية</label><label><input type="radio" name="language" value="en"<?= $language === 'en' ? ' checked' : '' ?>> English</label></fieldset>
<div class="doc-templates"><?php foreach ($templates as $key => $template): ?>
<button type="submit" name="template" value="<?= $h($key) ?>"><span class="badge badge-muted"><?= $t('type_' . $template['type']) ?></span><strong><?= $h($template['name']) ?></strong><span><?= $h($template['description']) ?></span><small><?= $t('section_count', ['count' => count($template['sections'])]) ?></small></button>
<?php endforeach; ?></div></form>
<p><a href="/documents"><?= $t('back_to_documents') ?></a></p>
</main></body></html>
