<?php
use QualitySystem\Domain\Mail\MailRules;
use QualitySystem\Support\Translator;
/** @var array $settings */
require dirname(__DIR__) . '/governed_documents/_head.php';
$days = explode(',', $settings['send_days']);
$silent = $settings['checked_at'] === null ? $t('mail_check_never') : (strtotime($settings['checked_at']) < time() - 1800 ? $t('mail_check_old', ['date' => "\u{2066}" . substr($settings['checked_at'], 0, 16) . "\u{2069}"]) : null);
?>
<header class="doc-header"><div><h1><?= $t('mail_settings') ?></h1><p><?= $t('mail_intro') ?></p></div></header>
<?php if (isset($_GET['saved'])): ?><p class="alert-success" role="status"><?= $t('mail_saved') ?></p><?php endif; ?>
<?php if ($tested !== null): ?><p class="alert-success" role="status"><?= $t('mail_tested', ['address' => "\u{2066}$tested\u{2069}"]) ?></p><?php endif; ?>
<?php if ($settings['problem'] !== null): ?><p class="doc-note"><?= $t('mail_problem', ['date' => "\u{2066}" . substr((string)$settings['problem_at'], 0, 16) . "\u{2069}"]) ?> <?= $t($settings['problem']) ?></p><?php endif; ?>
<?php if ($settings['is_enabled'] && $settings['updated_at'] !== null && $silent !== null && strtotime($settings['updated_at']) < time() - 600): ?><p class="doc-note"><?= $silent ?></p><?php endif; ?>
<form method="post" action="/email-settings" autocomplete="off"><?= csrfField() ?>
<section class="doc-section"><h2><?= $t('mail_part_server') ?></h2><p><?= $t('mail_part_server_hint') ?></p><div class="doc-grid">
<label><?= $t('mail_host') ?><input name="host" maxlength="190" dir="ltr" spellcheck="false" placeholder="smtp.example.edu.sa" value="<?= $h($settings['host']) ?>"></label>
<label><?= $t('mail_port') ?><input name="port" type="number" min="1" max="65535" required value="<?= $h($settings['port']) ?>"></label>
<label><?= $t('mail_security') ?><select name="security"><?php foreach (MailRules::SECURITY as $way): ?><option value="<?= $way ?>"<?= $settings['security'] === $way ? ' selected' : '' ?>><?= $t('mail_security_' . $way) ?></option><?php endforeach; ?></select></label>
<label><?= $t('mail_username') ?><input name="username" maxlength="190" dir="ltr" autocomplete="off" spellcheck="false" value="<?= $h($settings['username']) ?>"><small><?= $t('mail_username_hint') ?></small></label>
<label><?= $t('mail_password') ?><input type="password" name="mail_password" maxlength="500" dir="ltr" autocomplete="new-password"><small><?= $t($settings['stored'] ? 'mail_password_stored' : 'mail_password_none') ?></small></label></div></section>
<section class="doc-section"><h2><?= $t('mail_part_message') ?></h2><div class="doc-grid">
<label><?= $t('mail_from_address') ?><input name="from_address" type="email" maxlength="190" dir="ltr" value="<?= $h($settings['from_address']) ?>"><small><?= $t('mail_from_address_hint') ?></small></label>
<label><?= $t('mail_from_name') ?><input name="from_name" maxlength="150" value="<?= $h($settings['from_name']) ?>"></label>
<label><?= $t('mail_language') ?><select name="language"><?php foreach (Translator::LANGUAGES as $language): ?><option value="<?= $language ?>"<?= $settings['language'] === $language ? ' selected' : '' ?>><?= $t('mail_lang_' . $language) ?></option><?php endforeach; ?></select><small><?= $t('mail_language_hint') ?></small></label>
<label><?= $t('mail_platform') ?><input name="platform_address" type="url" maxlength="190" dir="ltr" placeholder="https://quality.example.edu.sa" value="<?= $h($settings['platform_address']) ?>"><small><?= $t('mail_platform_hint') ?></small></label></div></section>
<section class="doc-section"><h2><?= $t('mail_part_time') ?></h2>
<fieldset><legend><?= $t('mail_days') ?></legend><div class="doc-choice"><?php for ($day = 0; $day < 7; $day++): ?><label><input type="checkbox" name="send_days[]" value="<?= $day ?>"<?= in_array((string)$day, $days, true) ? ' checked' : '' ?>> <?= $t('mail_day_' . $day) ?></label><?php endfor; ?></div></fieldset>
<div class="doc-grid"><label><?= $t('mail_hour') ?><select name="send_hour"><?php for ($hour = 0; $hour < 24; $hour++): ?><option value="<?= $hour ?>"<?= (int)$settings['send_hour'] === $hour ? ' selected' : '' ?>><?= sprintf('%02d:00', $hour) ?></option><?php endfor; ?></select></label></div>
<label class="doc-inline"><input type="checkbox" name="is_enabled" value="1"<?= $settings['is_enabled'] ? ' checked' : '' ?>> <?= $t('mail_enabled') ?></label></section>
<section class="doc-section"><h2><?= $t('payment_confirm') ?></h2><div class="doc-grid"><label><?= $t('login_password') ?><input type="password" name="password" required autocomplete="current-password"><small><?= $t('payment_confirm_hint') ?></small></label></div>
<div class="doc-actions"><button class="btn"><?= $t('save') ?></button></div>
<?php if ($settings['updated_at'] !== null): ?><p class="doc-hint"><?= $t('payment_last', ['name' => $settings['updated_by_name'], 'date' => substr($settings['updated_at'], 0, 16)]) ?></p><?php endif; ?></section></form>
<?php if ($settings['updated_at'] !== null): ?><section class="doc-section"><h2><?= $t('mail_test') ?></h2><p><?= $t('mail_test_hint') ?></p><form method="post" action="/email-settings/test"><?= csrfField() ?><button class="btn"><?= $t('mail_test_send') ?></button></form></section>
<section class="doc-section"><h2><?= $t('mail_recent') ?></h2><?php if ($recent): ?><div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('person') ?></th><th><?= $t('mail_when') ?></th><th><?= $t('mail_items') ?></th><th><?= $t('mail_state') ?></th></tr></thead><tbody>
<?php foreach ($recent as $row): ?><tr><td><bdi><?= $h($row['full_name']) ?></bdi></td><td><bdi><?= $h(substr($row['tried_at'], 0, 16)) ?></bdi></td><td><?= (int)$row['item_count'] ?></td><td><?= $t('mail_' . $row['status']) ?><?php if ($row['problem'] !== null): ?><small> <?= $t($row['problem']) ?></small><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p><?= $t('mail_recent_none') ?></p><?php endif; ?></section><?php endif; ?>
</main></body></html>
