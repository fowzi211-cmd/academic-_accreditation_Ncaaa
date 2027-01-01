<form method="get" class="doc-filters">
<label><?= $t('program') ?><select name="program" onchange="this.form.submit()"><?php foreach ($programs as $item): ?><option value="<?= (int)$item['id'] ?>"<?= (int)$item['id'] === $program ? ' selected' : '' ?>><?= $h($item['program_name'] . ' ' . $item['program_code']) ?></option><?php endforeach; ?></select></label>
<?php if ($cycles): ?><label><?= $t('cycle') ?><select name="cycle" onchange="this.form.submit()"><?php foreach ($cycles as $item): ?><option value="<?= (int)$item['id'] ?>"<?= (int)$item['id'] === (int)$cycle['id'] ? ' selected' : '' ?>><?= $h($item['label']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<?php if (!empty($canPlan)): ?><a href="/academic-years?program=<?= (int)$program ?>"><?= $t('manage_years') ?></a><?php endif; ?>
<noscript><button class="btn"><?= $t('apply') ?></button></noscript></form>
