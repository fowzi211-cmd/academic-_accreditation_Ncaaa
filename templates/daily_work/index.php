<?php declare(strict_types=1);
$pageTitle = $tr->get('daily_work');
require dirname(__DIR__) . '/governed_documents/_head.php';
$when = static function (?int $days) use ($t): string {
    if ($days === null) return '';
    return $days < 0 ? $t('days_late', ['days' => -$days]) : ($days === 0 ? $t('due_today') : $t('days_left', ['days' => $days]));
};
$empty = array_sum(array_map('count', $work['sections'])) === 0;
?>
<header class="doc-header"><div><h1><?= $t('daily_work') ?></h1><p><bdi><?= date('Y-m-d') ?></bdi> · <?= $t('daily_work_intro') ?></p></div><?php if ($form !== null): ?><div class="doc-actions"><a class="btn" href="#record"><?= $t('record_activity') ?></a></div><?php endif; ?></header>
<?php if ($saved) require dirname(__DIR__) . '/activities/_saved.php'; ?>
<?php if ($yearGap !== null): ?><p class="doc-note"><?= $t('yeargap_' . $yearGap) ?> <a class="btn" href="/academic-years"><?= $t('year_add') ?></a></p><?php endif; ?>
<nav class="doc-counts" aria-label="<?= $t('summary') ?>"><?php foreach ($work['sections'] as $key => $items): ?><a href="#<?= $key ?>" class="<?= $key === 'late' && $items ? 'is-late' : '' ?>"><strong><?= count($items) ?></strong><span><?= $t("daily_$key") ?></span></a><?php endforeach; ?></nav>
<?php if ($empty): ?><p class="doc-empty"><?= $t('daily_nothing') ?></p><?php endif; ?>
<?php foreach ($work['sections'] as $key => $items): if (!$items) continue; ?>
<section class="doc-section" id="<?= $key ?>"><h2><?= $t("daily_$key") ?></h2><ul class="req-links daily-list">
<?php foreach ($items as $item): ?><li><div><?php if ($item['link'] !== null): ?><a href="<?= $h($item['link']) ?>"><bdi><?= $h($item['title']) ?></bdi></a><?php else: ?><bdi><?= $h($item['title']) ?></bdi><?php endif; ?><small><?= $t('todo_' . $item['kind']) ?><?= $item['code'] !== '' ? ' · <bdi>' . $h($item['code']) . '</bdi>' : '' ?></small></div>
<?php if ($item['due'] !== null): ?><span class="daily-due<?= $key === 'late' ? ' is-late' : '' ?>"><?= $when($item['days']) ?><small><bdi><?= $h($item['due']) ?></bdi></small></span><?php endif; ?></li><?php endforeach; ?></ul></section>
<?php endforeach; ?>
<?php if ($work['later']): ?><p class="doc-hint"><?= $t('daily_later', ['count' => $work['later']]) ?></p><?php endif; ?>
<?php if ($form !== null) { $input = []; $from = 'today'; require dirname(__DIR__) . '/activities/_quick.php'; } ?>
<?php if ($team !== null): ?><section class="doc-section" id="team"><h2><?= $t('team') ?></h2>
<?php if ($team['unready'] && $yearGap !== 'missing'): ?><p class="doc-note"><?= $t('team_unready') ?> <a href="/requirements/setup"><?= $t('setup') ?></a></p><?php endif; ?>
<?php foreach ($team['unassigned'] as $gap): ?><p class="doc-note"><a href="<?= $h($gap['link']) ?>"><?= $t('unassigned_' . $gap['kind'], ['count' => $gap['count']]) ?></a><?= $gap['name'] !== '' ? ' · <bdi>' . $h($gap['name']) . '</bdi>' : '' ?></p><?php endforeach; ?>
<?php if ($team['people']): ?><div class="doc-scroll"><table class="doc-list"><thead><tr><th><?= $t('person') ?></th><th><?= $t('daily_late') ?></th><th><?= $t('within_month') ?></th><th><?= $t('reqstate_awaiting') ?></th></tr></thead><tbody>
<?php foreach ($team['people'] as $person): ?><tr><td><bdi><?= $h($person['name']) ?></bdi></td><td<?= $person['late'] ? ' class="is-late"' : '' ?>><?= $person['late'] ?></td><td><?= $person['soon'] ?></td><td><?= $person['awaiting'] ?></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><p><?= $t('team_clear') ?></p><?php endif; ?></section><?php endif; ?>
</main></body></html>
