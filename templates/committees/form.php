<?php declare(strict_types=1);
use QualitySystem\Domain\Committee\CommitteeRules;
$pageTitle = $tr->get($committee !== null ? 'edit_committee' : 'new_committee');
require dirname(__DIR__) . '/governed_documents/_head.php';
$typed = static fn(string $key): string => (string)(is_scalar($input[$key] ?? null) ? $input[$key] : '');
?>
<h1><?= $h($pageTitle) ?></h1>
<form method="post" class="doc-section"><?= csrfField() ?><div class="doc-grid">
<label class="is-wide"><?= $t('committee_name') ?> *<input name="committee_name" required maxlength="255" value="<?= $h($typed('committee_name')) ?>"></label>
<label><?= $t('type') ?> *<select name="committee_kind" required><option value=""><?= $t('select') ?></option><?php foreach (CommitteeRules::KINDS as $kind): ?><option value="<?= $kind ?>"<?= $typed('committee_kind') === $kind ? ' selected' : '' ?>><?= $t("kind_$kind") ?></option><?php endforeach; ?></select></label>
<label><?= $t('program') ?><?= $mayShare ? '' : ' *' ?><select name="program_specification_id"<?= $mayShare ? '' : ' required' ?>><?php if ($mayShare): ?><option value=""><?= $t('all_programs') ?></option><?php endif; ?><?php foreach ($programs as $item): ?><option value="<?= (int)$item['id'] ?>"<?= $typed('program_specification_id') === (string)$item['id'] ? ' selected' : '' ?>><?= $h($item['program_name'] . ' ' . $item['program_code']) ?></option><?php endforeach; ?></select><small><?= $t('committee_program_hint') ?></small></label>
<label><?= $t('quorum_percent') ?> *<input type="number" name="quorum_percent" required min="50" max="99" inputmode="numeric" value="<?= $h($typed('quorum_percent')) ?>"><small><?= $t('quorum_percent_hint') ?></small></label>
<label><?= $t('vote_rule') ?> *<select name="vote_rule" required><?php foreach (CommitteeRules::VOTE_RULES as $rule): ?><option value="<?= $rule ?>"<?= $typed('vote_rule') === $rule ? ' selected' : '' ?>><?= $t("voterule_$rule") ?></option><?php endforeach; ?></select><small><?= $t('vote_rule_hint') ?></small></label>
<label class="is-wide"><?= $t('mandate') ?><textarea name="mandate" rows="4" maxlength="5000"><?= $h($typed('mandate')) ?></textarea></label></div>
<p class="doc-actions"><button class="btn"><?= $t('save') ?></button><a class="btn btn-secondary" href="/committees<?= $committee !== null ? '/' . (int)$committee['id'] : '' ?>"><?= $t('cancel') ?></a></p></form>
</main></body></html>
