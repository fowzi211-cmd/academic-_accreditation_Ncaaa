<?php
/**
 * The formatted version of an alert. Mail programs ignore style sheets, so every style is inline.
 * @var \QualitySystem\Support\Translator $tr
 * @var array $person
 * @var array<string,list<array>> $sections
 * @var string $base
 * @var int $shown
 * @var int $late
 * @var int $free
 */
$h = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$t = static fn(string $key, array $values = []): string => $h($tr->get($key, $values));
$side = $tr->direction() === 'rtl' ? 'right' : 'left';
?><!doctype html>
<html lang="<?= $tr->language ?>" dir="<?= $tr->direction() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:16px;background:#f4f6f8;color:#243447;font:16px/1.7 Tahoma,Arial,sans-serif"><div dir="<?= $tr->direction() ?>" style="max-width:640px;margin:auto;padding:20px;background:#fff;border:1px solid #d7dce1;text-align:<?= $side ?>">
<p style="margin:0 0 16px"><?= $t('mail_hello', ['name' => $person['full_name']]) ?></p>
<?php foreach ($sections as $key => $items): ?>
<h2 style="margin:20px 0 8px;font-size:18px;color:<?= $key === 'late' ? '#a32020' : '#243447' ?>"><?= $t("daily_$key") ?> (<?= count($items) ?>)</h2>
<?php foreach (array_slice($items, 0, $shown) as $item): ?><p style="margin:0;padding:8px 0;border-top:1px solid #e6eaee"><?php if ($base !== '' && $item['link'] !== null): ?><a href="<?= $h($base . $item['link']) ?>" style="color:#1d5b8f"><bdi><?= $h($item['title']) ?></bdi></a><?php else: ?><bdi><?= $h($item['title']) ?></bdi><?php endif; ?><br><span style="font-size:14px;color:#5a6876"><?= $t('todo_' . $item['kind']) ?><?php if ($item['code'] !== ''): ?> · <bdi><?= $h($item['code']) ?></bdi><?php endif; ?><?php if ($item['due'] !== null): ?> · <bdi><?= $h($item['due']) ?></bdi><?php endif; ?></span></p>
<?php endforeach; ?>
<?php if (count($items) > $shown): ?><p style="margin:8px 0"><?= $t('mail_more', ['count' => count($items) - $shown]) ?></p><?php endif; ?>
<?php endforeach; ?>
<?php if ($late): ?><p style="margin:16px 0 0"><?= $t('mail_team_late', ['count' => $late]) ?></p><?php endif; ?>
<?php if ($free): ?><p style="margin:16px 0 0"><?= $t('mail_team_free', ['count' => $free]) ?></p><?php endif; ?>
<p style="margin:24px 0 0"><?php if ($base !== ''): ?><a href="<?= $h($base) ?>/today" style="display:inline-block;padding:10px 18px;background:#1d5b8f;color:#fff;text-decoration:none"><?= $t('mail_open') ?></a><?php else: ?><?= $t('mail_open_hint') ?><?php endif; ?></p>
<p style="margin:24px 0 0;font-size:13px;color:#5a6876"><?= $t('mail_why') ?></p>
</div></body></html>
