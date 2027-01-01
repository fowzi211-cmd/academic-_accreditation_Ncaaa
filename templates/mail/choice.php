<?php
use QualitySystem\Domain\Mail\MailRules;
use QualitySystem\Support\Translator;
/** @var array $choice */
require dirname(__DIR__) . '/governed_documents/_head.php';
$days = implode($tr->language === 'ar' ? '، ' : ', ', array_map(static fn(string $day): string => $tr->get('mail_day_' . $day), explode(',', $settings['send_days'])));
?>
<header class="doc-header"><div><h1><?= $t('mail_alerts') ?></h1><p><?= $t('mail_alerts_intro') ?></p></div></header>
<?php if (isset($_GET['saved'])): ?><p class="alert-success" role="status"><?= $t('mail_choice_saved') ?></p><?php endif; ?>
<?php if (!(int)$settings['is_enabled']): ?><p class="doc-note"><?= $t('mail_alerts_off') ?></p><?php endif; ?>
<form method="post" action="/email-alerts"><?= csrfField() ?><section class="doc-section">
<fieldset><legend><?= $t('mail_rhythm') ?></legend><?php foreach (MailRules::RHYTHMS as $rhythm): ?><p><label class="doc-inline"><input type="radio" name="rhythm" value="<?= $rhythm ?>"<?= $choice['rhythm'] === $rhythm ? ' checked' : '' ?>> <?= $t('mail_rhythm_' . $rhythm, ['days' => $days]) ?></label></p><?php endforeach; ?></fieldset>
<div class="doc-grid"><label><?= $t('mail_my_language') ?><select name="language"><?php foreach (Translator::LANGUAGES as $language): ?><option value="<?= $language ?>"<?= $choice['language'] === $language ? ' selected' : '' ?>><?= $t('mail_lang_' . $language) ?></option><?php endforeach; ?></select></label></div>
<div class="doc-actions"><button class="btn"><?= $t('save') ?></button></div>
<p class="doc-hint"><?= $t('mail_address_is', ['address' => "\u{2066}$address\u{2069}"]) ?></p></section></form>
</main></body></html>
