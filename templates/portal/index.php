<?php declare(strict_types=1);
/** @var \QualitySystem\Support\Translator $tr @var list<array> $universities */
$h = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$t = static fn(string $key, array $values = []): string => $h($tr->get($key, $values));
$other = $tr->language === 'ar' ? 'en' : 'ar';
?><!doctype html>
<html lang="<?= $tr->language ?>" dir="<?= $tr->direction() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $t('portal_title') ?></title>
<link rel="stylesheet" href="/assets/entry.css?v=1"></head>
<body class="entry entry--list"><main>
<header class="entry__top"><p class="entry__brand"><?= $t('login_brand') ?></p><a href="/portal?lang=<?= $other ?>" lang="<?= $other ?>"><?= $other === 'ar' ? 'العربية' : 'English' ?></a></header>
<h1><?= $t('portal_title') ?></h1><p class="entry__lead"><?= $t('portal_intro') ?></p>
<?php if (count($universities) > 6): ?><label class="entry__search"><?= $t('portal_search') ?><input type="search" id="find" autocomplete="off"></label><?php endif; ?>
<ul class="entry__list" id="universities"><?php foreach ($universities as $university):
    $name = $tr->language === 'en' && $university['name_en'] !== '' ? $university['name_en'] : $university['name_ar']; ?>
<li data-names="<?= $h(mb_strtolower($university['name_ar'] . ' ' . $university['name_en'])) ?>"><a href="<?= $h($university['address']) ?>"><strong><?= $h($name) ?></strong><small dir="ltr"><?= $h(parse_url($university['address'], PHP_URL_HOST)) ?></small></a></li><?php endforeach; ?></ul>
<p id="none" class="entry__none" role="status" hidden><?= $t('portal_none') ?></p>
</main>
<?php if (count($universities) > 6): ?><script>
document.getElementById('find').addEventListener('input', function () {
    var words = this.value.toLowerCase().trim(), shown = 0;
    document.querySelectorAll('#universities li').forEach(function (item) { item.hidden = !item.dataset.names.includes(words); if (!item.hidden) shown++; });
    document.getElementById('none').hidden = shown > 0;
});
</script><?php endif; ?>
</body></html>
