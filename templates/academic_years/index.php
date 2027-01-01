<?php declare(strict_types=1);
$pageTitle = $tr->get('academic_years');
require dirname(__DIR__) . '/governed_documents/_head.php';
$typed = static fn(string $key): string => $h(is_string($input[$key] ?? null) ? $input[$key] : '');
$field = '<input type="hidden" name="program" value="' . $program . '">';
$saved = $problems ? '' : ($_GET['saved'] ?? '');
$colour = ['current' => 'success', 'upcoming' => 'info', 'past' => 'muted'];
?>
<header class="doc-header"><div><h1><?= $t('academic_years') ?></h1><p><?= $t('academic_years_intro') ?></p></div></header>
<?php if (in_array($saved, ['added', 'changed', 'deleted'], true)): ?><p class="alert-success" role="status"><?= $t('year_' . $saved, ['count' => max(1, (int)($_GET['count'] ?? 1))]) ?><?php if ($saved !== 'deleted'): ?> <a href="/annual-cycle?program=<?= $program ?>"><?= $t('annual_cycle') ?></a> · <a href="/requirements/setup?program=<?= $program ?>"><?= $t('responsibilities') ?></a><?php endif; ?></p><?php endif; ?>
<?php if (count($programs) > 1): ?><form method="get" action="/academic-years" class="doc-filters"><label><?= $t('program') ?><select name="program" onchange="this.form.submit()"><?php foreach ($programs as $item): ?><option value="<?= (int)$item['id'] ?>"<?= (int)$item['id'] === $program ? ' selected' : '' ?>><?= $h($item['program_name'] . ' ' . $item['program_code']) ?></option><?php endforeach; ?></select></label><noscript><button class="btn"><?= $t('apply') ?></button></noscript></form><?php endif; ?>
<?php if (!$years): ?><p class="doc-empty"><?= $t('no_years') ?></p><?php else: ?>
<div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('cycle') ?></th><th><?= $t('starts_on') ?></th><th><?= $t('ends_on') ?></th><th><?= $t('state') ?></th><th><?= $t('year_options') ?></th></tr></thead><tbody>
<?php foreach ($years as $year): ?><tr><td><strong><bdi><?= $h($year['label']) ?></bdi></strong></td><td><bdi><?= $h($year['starts_on']) ?></bdi></td><td><bdi><?= $h($year['ends_on']) ?></bdi></td><td><span class="badge badge-<?= $colour[$year['state']] ?>"><?= $t('yearstate_' . $year['state']) ?></span></td>
<td><div class="doc-actions"><a class="btn btn-secondary" href="/academic-years/<?= (int)$year['id'] ?>/edit?program=<?= $program ?>#year-form"><?= $t('edit') ?></a><?php if ($year['used']): ?><small class="doc-hint"><?= $t('year_in_use') ?></small><?php else: ?><form method="post" action="/academic-years/<?= (int)$year['id'] ?>/delete" onsubmit="return confirm(this.dataset.ask)" data-ask="<?= $t('year_delete_ask', ['year' => $year['label']]) ?>"><?= csrfField() . $field ?><button class="btn btn-secondary"><?= $t('year_delete') ?></button></form><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<section class="doc-section" id="year-form"><h2><?= $t($edited !== null ? 'year_edit' : 'year_add') ?></h2><p><?= $t('year_hint') ?></p>
<form method="post" action="/academic-years<?= $edited !== null ? '/' . (int)$edited['id'] . '/edit' : '' ?>"><?= csrfField() . $field ?>
<div class="doc-grid"><label><?= $t('cycle_label') ?> *<input name="label" required maxlength="20" placeholder="2026-2027" value="<?= $typed('label') ?>"<?= $edited !== null && $edited['used'] ? ' readonly' : '' ?>></label><label><?= $t('starts_on') ?> *<input type="date" name="starts_on" required value="<?= $typed('starts_on') ?>"></label><label><?= $t('ends_on') ?> *<input type="date" name="ends_on" required value="<?= $typed('ends_on') ?>"></label></div>
<?php if ($edited !== null && $edited['used']): ?><p class="doc-hint"><?= $t('error_year_rename') ?></p><?php endif; ?>
<?php if ($edited === null && count($programs) > 1): ?><p><label class="doc-inline"><input type="checkbox" name="all_programs" value="1"<?= !empty($input['all_programs']) ? ' checked' : '' ?>> <?= $t('year_all_programs') ?></label></p><?php endif; ?>
<div class="doc-actions"><button class="btn"><?= $t('save') ?></button><?php if ($edited !== null): ?><a class="btn btn-secondary" href="/academic-years?program=<?= $program ?>"><?= $t('cancel') ?></a><?php endif; ?></div></form></section>
</main></body></html>
