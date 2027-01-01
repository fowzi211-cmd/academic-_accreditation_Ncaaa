<?php declare(strict_types=1);
use QualitySystem\Domain\Committee\CommitteeRules;
$pageTitle = $tr->get($meeting !== null ? 'edit_meeting' : 'schedule_meeting');
require dirname(__DIR__) . '/governed_documents/_head.php';
$typed = static fn(string $key): string => $h(is_scalar($input[$key] ?? null) ? $input[$key] : '');
?>
<h1><?= $h($pageTitle) ?></h1><p><bdi><?= $h($committee['committee_name']) ?></bdi> · <?= $t('invited_count', ['count' => count($members)]) ?></p>
<?php if ($deferred): ?><p class="doc-note"><?= $t('deferred_added', ['count' => $deferred]) ?></p><?php endif; ?>
<form method="post" class="doc-section"><?= csrfField() ?><div class="doc-grid">
<label class="is-wide"><?= $t('title') ?> *<input name="meeting_title" required maxlength="255" value="<?= $typed('meeting_title') ?>"></label>
<label><?= $t('date') ?> *<input type="date" name="meeting_date" required value="<?= $typed('meeting_date') ?>"></label>
<label><?= $t('time') ?><input type="time" name="meeting_time" value="<?= substr($typed('meeting_time'), 0, 5) ?>"></label>
<label><?= $t('meeting_mode') ?><select name="meeting_mode"><?php foreach (CommitteeRules::MODES as $mode): ?><option value="<?= $mode ?>"<?= $typed('meeting_mode') === $mode ? ' selected' : '' ?>><?= $t("mode_$mode") ?></option><?php endforeach; ?></select></label>
<label><?= $t('place_or_link') ?><input name="location" maxlength="255" value="<?= $typed('location') ?>"></label>
<label class="is-wide"><?= $t('agenda') ?> *<textarea name="agenda" rows="8" required><?= $typed('agenda') ?></textarea><small><?= $t('agenda_hint') ?></small></label></div>
<p class="doc-actions"><button class="btn"><?= $t('save') ?></button><a class="btn btn-secondary" href="<?= $meeting !== null ? '/committees/meetings/' . (int)$meeting['id'] : '/committees/' . (int)$committee['id'] ?>"><?= $t('cancel') ?></a></p></form>
</main></body></html>
