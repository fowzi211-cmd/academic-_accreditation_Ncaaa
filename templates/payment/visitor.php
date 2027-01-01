<?php declare(strict_types=1);
use QualitySystem\Domain\Payment\PaymentRequestRules as Rules;
/** @var \QualitySystem\Support\Translator $tr @var array $request @var string $institution */
$h = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$t = static fn(string $key, array $values = []): string => $h($tr->get($key, $values));
$other = $tr->language === 'ar' ? 'en' : 'ar';
$open = in_array($request['status'], Rules::OPEN, true) && $request['checkout_url'] !== null;
?><!doctype html>
<html lang="<?= $tr->language ?>" dir="<?= $tr->direction() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $t('pay_title') ?></title>
<link rel="stylesheet" href="/assets/entry.css?v=2"></head>
<body class="entry entry--list"><main class="entry__pay">
<header class="entry__top"><p class="entry__brand"><?= $h($institution !== '' ? $institution : $tr->get('login_brand')) ?></p><a href="/pay/<?= $h($request['token']) ?>?lang=<?= $other ?>" lang="<?= $other ?>"><?= $other === 'ar' ? 'العربية' : 'English' ?></a></header>
<h1><?= $t('pay_title') ?></h1>
<?php if ($request['mode'] === 'test'): ?><p class="entry__error"><?= $t('pay_test') ?></p><?php endif; ?>
<p class="<?= $request['status'] === 'paid' ? 'entry__done' : 'entry__lead' ?>" role="status"><?= $t('pay_say_' . $request['status']) ?></p>
<dl class="entry__facts"><dt><?= $t('payments_payer') ?></dt><dd><?= $h($request['payer_name']) ?></dd><dt><?= $t('pay_for') ?></dt><dd><?= $h($request['description']) ?></dd><dt><?= $t('pay_amount') ?></dt><dd><strong dir="ltr"><?= $h(Rules::format((int)$request['amount_minor'], $request['currency'])) ?></strong></dd><?php if ($open && $request['expires_on'] !== null): ?><dt><?= $t('pay_until') ?></dt><dd><?= $h($request['expires_on']) ?></dd><?php endif; ?></dl>
<?php if ($open): ?><a class="entry__button entry__button--link" href="<?= $h($request['checkout_url']) ?>"><?= $t('pay_button') ?></a><p class="entry__lead"><?= $t('pay_where') ?></p><?php endif; ?>
</main></body></html>
