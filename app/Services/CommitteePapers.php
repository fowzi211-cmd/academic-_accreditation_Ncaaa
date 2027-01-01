<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use QualitySystem\Domain\Committee\CommitteeRules;
use QualitySystem\Support\Translator;
use QualitySystem\Support\WordDocument;

/** Word papers of a committee: its charter, the minutes of a meeting, and the register of decisions. */
final class CommitteePapers
{
    public function __construct(private readonly Translator $t, private readonly array $institution) {}

    public function charter(array $committee, array $members, array $duties, ?array $formation): string
    {
        $word = $this->word($this->t->get('charter') . ': ' . $committee['committee_name'], $committee);
        $word->table([
            [$this->t->get('formation_reference'), $formation['reference'] ?? '—'],
            [$this->t->get('decision_date'), $formation['decision_date'] ?? '—'],
            [$this->t->get('formation_end'), $formation['ends_on'] ?? '—'],
            [$this->t->get('quorum_percent'), $this->t->get('quorum_rule', ['percent' => $committee['quorum_percent']])],
            [$this->t->get('vote_rule'), $this->t->get('voterule_' . $committee['vote_rule'])],
        ], true);
        if ($committee['mandate']) {
            $word->heading($this->t->get('mandate'));
            $word->paragraph($committee['mandate']);
        }
        $word->heading($this->t->get('members'));
        $rows = [[$this->t->get('name'), $this->t->get('member_role'), $this->t->get('member_position')]];
        foreach ($members as $member) $rows[] = [$member['member_name'], $this->t->get('role_' . $member['member_role']), $member['member_position'] ?? '—'];
        $word->table($rows);
        $word->heading($this->t->get('duties'));
        if ($duties) $word->items(array_map(static fn(array $duty): string => $duty['duty'] . ($duty['substandard_code'] !== null ? ' (' . $duty['substandard_code'] . ')' : ''), $duties), true);
        else $word->paragraph('—');
        return $word->bytes();
    }

    /** @param array<int,array<int,array>> $votes */
    public function minutes(array $meeting, array $attendance, array $agenda, array $items, array $votes): string
    {
        $t = fn(string $key, array $values = []): string => $this->t->get($key, $values);
        $quorum = CommitteeRules::quorum($attendance, (int)$meeting['quorum_percent']);
        $word = $this->word($t('minutes_of', ['number' => $meeting['meeting_no'] ?? $meeting['id'], 'committee' => $meeting['committee_name']]), $meeting);
        $word->table([
            [$t('meeting'), $meeting['meeting_title']],
            [$t('date'), trim($meeting['meeting_date'] . ' ' . substr((string)$meeting['meeting_time'], 0, 5))],
            [$t('place'), $t('mode_' . $meeting['meeting_mode']) . ($meeting['location'] !== null ? ' · ' . $meeting['location'] : '')],
            [$t('quorum'), $t('quorum_line', ['present' => $quorum['present'], 'members' => $quorum['members'], 'required' => $quorum['required']]) . ' · ' . $t($quorum['met'] ? 'quorum_met' : 'quorum_not_met')],
            [$t('guests'), $meeting['guests'] ?? '—'],
            [$t('minutes_state'), $meeting['status'] === 'Closed' ? $t('approved_line', ['name' => (string)$meeting['approved_by_name'], 'date' => substr((string)$meeting['approved_at'], 0, 16)]) : $t('minutes_not_approved')],
        ], true);
        $word->heading($t('agenda_and_discussion'));
        foreach ($agenda as $row) {
            $word->paragraph($row['item_no'] . '. ' . $row['title'] . ($row['status'] !== 'Discussed' ? ' (' . $t('agenda_' . $row['status']) . ')' : ''), null, true);
            if ($row['decision_summary'] !== null) $word->paragraph($row['decision_summary']);
        }
        if ($meeting['minutes_summary'] !== null) $word->paragraph($meeting['minutes_summary']);
        $word->heading($t('decisions'));
        if (!$items) $word->paragraph($t('no_decisions'));
        else {
            $table = [[$t('decision'), $t('vote_result'), $t('owner'), $t('due_date')]];
            foreach ($items as $i => $item) {
                $result = CommitteeRules::result(array_values($votes[(int)$item['id']] ?? []), $quorum['present'], $meeting['vote_rule']);
                $line = $t('itemkind_' . $item['item_kind']) . ' ' . ($i + 1) . ': ' . $item['recommendation_text'] . ($item['authority_name'] !== null ? "\n" . $t('raised_to') . ': ' . $item['authority_name'] : '');
                $table[] = [$line, $t('votestate_' . $item['vote_state']) . "\n" . $t('vote_counts', $result) . ($result['casting'] && $item['vote_state'] !== 'None' ? "\n" . $t('casting_vote') : ''), $item['owner_name'] ?? '—', $item['target_date'] ?? '—'];
            }
            $word->table($table);
        }
        $word->heading($t('attendance_and_signatures'));
        $table = [[$t('name'), $t('member_role'), $t('member_attendance'), $t('signature')]];
        foreach ($attendance as $row) $table[] = [$row['member_name'], $row['member_role'] !== null ? $t('role_' . $row['member_role']) : '—', $t('attend_' . $row['attendance_status']), $row['signed_at'] !== null ? $t('signed_line', ['date' => substr($row['signed_at'], 0, 16)]) : '—'];
        $word->table($table);
        $word->paragraph($t('signature_note') . ($meeting['minutes_sha256'] !== null ? ' ' . $t('fingerprint') . ' ' . substr($meeting['minutes_sha256'], 0, 16) : ''), 'Small');
        return $word->bytes();
    }

    public function register(array $committee, array $items, ?string $year): string
    {
        $word = $this->word($this->t->get('decision_register') . ($year !== null ? ' ' . $year : '') . ': ' . $committee['committee_name'], $committee);
        $table = [[$this->t->get('meeting'), $this->t->get('decision'), $this->t->get('owner'), $this->t->get('due_date'), $this->t->get('state')]];
        foreach ($items as $item) $table[] = [trim(($item['meeting_no'] ?? '') . ' · ' . ($item['meeting_date'] ?? ''), ' ·'), $item['recommendation_text'], $item['owner_name'] ?? '—', $item['target_date'] ?? '—', $this->t->get('itemstate_' . $item['state'])];
        count($items) ? $word->table($table) : $word->paragraph($this->t->get('no_decisions'));
        return $word->bytes();
    }

    private function word(string $title, array $committee): WordDocument
    {
        $word = new WordDocument($this->t->direction() === 'rtl', $title, $title, $this->t->get('page'));
        $word->paragraph(implode("\n", array_filter([$this->institution['institution_name'] ?? '', $this->institution['college_name'] ?? '', $this->institution['department_name'] ?? ''])), 'Small');
        $word->paragraph($title, 'Title');
        return $word;
    }
}
