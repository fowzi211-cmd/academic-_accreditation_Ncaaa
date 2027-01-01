<?php
use QualitySystem\Domain\Payment\PaymentRules;
/** @var array $settings */
require dirname(__DIR__) . '/governed_documents/_head.php';
?>
<header class="doc-header"><div><h1><?= $t('payment_settings') ?></h1><p><?= $t('payment_intro') ?></p></div></header>
<?php if (isset($_GET['saved'])): ?><p class="alert-success" role="status"><?= $t('payment_saved') ?></p><?php endif; ?>
<p class="doc-note"><?= $t($settings['provider'] === 'moyasar' ? 'payment_connected' : 'payment_not_connected') ?></p>
<form method="post" action="/payment-settings" autocomplete="off"><?= csrfField() ?>
<section class="doc-section"><h2><?= $t('payment_part_provider') ?></h2><div class="doc-grid">
<label><?= $t('payment_provider') ?><select name="provider" id="provider"><option value=""><?= $t('payment_choose') ?></option><?php foreach (PaymentRules::PROVIDERS as $provider): ?><option value="<?= $provider ?>"<?= $settings['provider'] === $provider ? ' selected' : '' ?>><?= $t('payment_' . $provider) ?></option><?php endforeach; ?></select><small><?= $t('payment_provider_hint') ?></small></label>
<label id="provider-name"><?= $t('payment_provider_name') ?><input name="provider_name" maxlength="100" value="<?= $h($settings['provider_name']) ?>"></label>
<label><?= $t('payment_currency') ?><select name="currency"><?php foreach (PaymentRules::CURRENCIES as $currency): ?><option<?= $settings['currency'] === $currency ? ' selected' : '' ?>><?= $currency ?></option><?php endforeach; ?></select></label>
<label><?= $t('payment_address') ?><input name="public_address" type="url" maxlength="190" dir="ltr" placeholder="https://quality.example.edu.sa" value="<?= $h($settings['public_address']) ?>"><small><?= $t('payment_address_hint') ?></small></label></div>
<fieldset><legend><?= $t('payment_mode') ?></legend><div class="doc-choice"><?php foreach (PaymentRules::MODES as $mode): ?><label><input type="radio" name="mode" value="<?= $mode ?>"<?= $settings['mode'] === $mode ? ' checked' : '' ?>> <?= $t('payment_mode_' . $mode) ?></label><?php endforeach; ?></div></fieldset>
<label class="doc-inline"><input type="checkbox" name="is_enabled" value="1"<?= $settings['is_enabled'] ? ' checked' : '' ?>> <?= $t('payment_enabled') ?></label></section>
<?php foreach (PaymentRules::MODES as $mode): ?>
<section class="doc-section"><h2><?= $t('payment_keys_' . $mode) ?></h2><p><?= $t('payment_keys_hint') ?></p><div class="doc-grid">
<?php foreach (PaymentRules::KEYS as $key): $name = $mode . '_' . $key; $stored = $settings['stored'][$name]; ?>
<div><label><?= $t('payment_' . $key) ?><input type="<?= $key === 'public_key' ? 'text' : 'password' ?>" name="<?= $name ?>" maxlength="500" dir="ltr" autocomplete="<?= $key === 'public_key' ? 'off' : 'new-password' ?>" spellcheck="false"><small><?= $t($stored ? 'payment_key_stored' : 'payment_key_none') ?></small></label>
<?php if ($stored): ?><label class="doc-inline"><input type="checkbox" name="remove[<?= $name ?>]" value="1"> <?= $t('payment_key_remove') ?></label><?php endif; ?></div>
<?php endforeach; ?></div></section>
<?php endforeach; ?>
<section class="doc-section"><h2><?= $t('payment_confirm') ?></h2><div class="doc-grid"><label><?= $t('login_password') ?><input type="password" name="password" required autocomplete="current-password"><small><?= $t('payment_confirm_hint') ?></small></label></div>
<div class="doc-actions"><button class="btn"><?= $t('save') ?></button></div>
<?php if ($settings['updated_at'] !== null): ?><p class="doc-hint"><?= $t('payment_last', ['name' => $settings['updated_by_name'], 'date' => substr($settings['updated_at'], 0, 16)]) ?></p><?php endif; ?></section></form>
<script>(function () { var choice = document.getElementById('provider'), name = document.getElementById('provider-name'); function show() { name.hidden = choice.value !== 'other'; } choice.addEventListener('change', show); show(); })();</script>
</main></body></html>
