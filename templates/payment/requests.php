<?php
use QualitySystem\Domain\Payment\PaymentRequestRules as Rules;
/** @var array $settings @var list<array> $requests @var list<string> $universities @var array $input */
require dirname(__DIR__) . '/governed_documents/_head.php';
$value = static fn(string $key): string => $h(is_string($input[$key] ?? null) ? $input[$key] : '');
$colour = static fn(string $status): string => ['paid' => 'success', 'initiated' => 'info', 'on_hold' => 'info', 'failed' => 'warning', 'not_created' => 'danger', 'refunded' => 'warning'][$status] ?? 'muted';
?>
<header class="doc-header"><div><h1><?= $t('payments') ?></h1><p><?= $t('payments_intro') ?></p></div><div class="doc-actions"><a class="btn btn-secondary" href="/payment-settings"><?= $t('payment_settings') ?></a></div></header>
<?php if (in_array($_GET['saved'] ?? '', ['created', 'refreshed', 'cancelled'], true)): ?><p class="alert-success" role="status"><?= $t('payments_' . $_GET['saved']) ?></p><?php endif; ?>
<?php if (!$settings['ready']): ?><p class="doc-note"><?= $t('payments_off') ?></p><?php else: ?>
<?php if ($settings['mode'] === 'test'): ?><p class="doc-note"><?= $t('payments_test') ?></p><?php endif; ?>
<section class="doc-section"><h2><?= $t('payments_new') ?></h2><form method="post" action="/payments"><?= csrfField() ?><input type="hidden" name="form_key" value="<?= bin2hex(random_bytes(20)) ?>"><div class="doc-grid">
<label><?= $t('payments_payer') ?><input name="payer_name" required maxlength="255" list="payers" value="<?= $value('payer_name') ?>"></label><datalist id="payers"><?php foreach ($universities as $name): ?><option value="<?= $h($name) ?>"></option><?php endforeach; ?></datalist>
<label><?= $t('payments_amount', ['currency' => $settings['currency']]) ?><input name="amount" required inputmode="decimal" maxlength="14" dir="ltr" value="<?= $value('amount') ?>"></label>
<label><?= $t('payments_expires') ?><input type="date" name="expires_on" min="<?= date('Y-m-d') ?>" value="<?= $value('expires_on') ?>"></label>
<label class="is-wide"><?= $t('payments_description') ?><input name="description" required maxlength="250" value="<?= $value('description') ?>"><small><?= $t('payments_description_hint') ?></small></label></div>
<div class="doc-actions"><button class="btn"><?= $t('payments_create') ?></button></div></form></section><?php endif; ?>
<p class="doc-hint"><?= $t('payments_not_tax') ?></p>
<?php if (!$requests): ?><p class="doc-empty"><?= $t('payments_empty') ?></p><?php endif; ?>
<?php foreach ($requests as $row): $open = in_array($row['status'], Rules::OPEN, true); ?>
<section class="doc-section"><h2><?= $h($row['payer_name']) ?> <span class="badge badge-<?= $colour($row['status']) ?>"><?= $t('pay_' . $row['status']) ?></span><?php if ($row['mode'] === 'test'): ?> <span class="badge badge-warning"><?= $t('payments_trial') ?></span><?php endif; ?></h2>
<p><strong dir="ltr"><?= $h(Rules::format((int)$row['amount_minor'], $row['currency'])) ?></strong> · <?= $h($row['description']) ?></p>
<p class="doc-hint"><?= $t('payments_made', ['number' => $row['id'], 'date' => substr($row['created_at'], 0, 10), 'name' => $row['created_by_name']]) ?><?php if ($row['expires_on'] !== null): ?> · <?= $t('payments_until', ['date' => $row['expires_on']]) ?><?php endif; ?><?php if ($row['paid_at'] !== null): ?> · <?= $t('payments_paid_at', ['date' => substr($row['paid_at'], 0, 16)]) ?><?php endif; ?></p>
<?php if ($row['problem'] !== null): ?><p class="doc-note"><?= $t($row['problem']) ?></p><?php endif; ?>
<?php if ($open && $row['checkout_url'] !== null): ?><label><?= $t('payments_link') ?><input readonly dir="ltr" value="<?= $h($settings['public_address'] !== '' ? $settings['public_address'] . '/pay/' . $row['token'] : $row['checkout_url']) ?>" onfocus="this.select()"></label><?php endif; ?>
<?php if ($row['provider_reference'] !== null): ?><div class="doc-actions"><form method="post" action="/payments/<?= (int)$row['id'] ?>/refresh"><?= csrfField() ?><button class="btn btn-secondary btn-small"><?= $t('payments_refresh') ?></button></form>
<?php if ($open): ?><form method="post" action="/payments/<?= (int)$row['id'] ?>/cancel" onsubmit="return confirm(this.dataset.ask)" data-ask="<?= $t('payments_cancel_ask') ?>"><?= csrfField() ?><button class="btn btn-delete btn-small"><?= $t('payments_cancel') ?></button></form><?php endif; ?></div><?php endif; ?></section>
<?php endforeach; ?>
</main></body></html>
