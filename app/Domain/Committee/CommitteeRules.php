<?php

declare(strict_types=1);

namespace QualitySystem\Domain\Committee;

use DateTimeImmutable;
use QualitySystem\Domain\GovernedDocument\DocumentWorkflow;

/** Quorum, voting, signatures and the life of a decision. No database access. */
final class CommitteeRules
{
    public const KINDS = ['quality', 'advisory', 'curriculum', 'assessment', 'advising', 'activities', 'council', 'other'];
    /** Requirements of the suggested catalogue that a committee's own papers prove. */
    public const PROOF = ['advisory' => ['formation' => '1-1-6.1', 'minutes' => '1-1-6.2'], 'quality' => ['formation' => '1-2-1.2']];
    public const ROLES = ['Chair', 'Deputy', 'Secretary', 'Member'];
    public const OFFICERS = ['Chair', 'Deputy', 'Secretary'];
    public const MODES = ['In Person', 'Online', 'Hybrid'];
    public const ATTENDANCE = ['Present', 'Online', 'Excused', 'Absent'];
    public const PRESENT = ['Present', 'Online'];
    public const VOTES = ['For', 'Against', 'Abstain'];
    public const VOTE_RULES = ['present', 'cast'];
    public const KINDS_OF_ITEM = ['Decision', 'Recommendation'];
    public const AGENDA_STATES = ['Discussed', 'Deferred', 'Cancelled'];
    public const SETTLED = ['Verified', 'Rejected', 'Cancelled'];
    /** Days after a meeting in which its minutes are expected. */
    public const MINUTES_DAYS = 7;

    /** @param list<array{attendance_status:string}> $attendance @return array{members:int, required:int, present:int, met:bool} */
    public static function quorum(array $attendance, int $percent): array
    {
        $required = DocumentWorkflow::requiredAttendance(count($attendance), $percent);
        $present = count(self::present($attendance));
        return ['members' => count($attendance), 'required' => $required, 'present' => $present, 'met' => $present >= $required];
    }

    /** @return list<array> */
    public static function present(array $attendance): array
    {
        return array_values(array_filter($attendance, static fn(array $row): bool => in_array($row['attendance_status'], self::PRESENT, true)));
    }

    /**
     * @param list<array{vote:string, member_role:?string}> $votes votes of members who are present
     * @return array{For:int, Against:int, Abstain:int, silent:int, adopted:bool, casting:bool} casting: the chair's side decided a tie
     */
    public static function result(array $votes, int $present, string $rule): array
    {
        $count = array_fill_keys(self::VOTES, 0);
        $chair = null;
        foreach ($votes as $vote) {
            $count[$vote['vote']]++;
            if ($vote['member_role'] === 'Chair') $chair = $vote['vote'];
        }
        [$for, $needed] = [$count['For'], $rule === 'cast' ? $count['Against'] : $present - $count['For']];
        $casting = $for > 0 && $for === $needed && $chair !== null && $chair !== 'Abstain';
        return $count + ['silent' => $present - array_sum($count), 'adopted' => $for > $needed || ($casting && $chair === 'For'), 'casting' => $casting];
    }

    /** Who approves the minutes from an own account: the chair who attended, otherwise the deputy. Null when neither has an account. */
    public static function approver(array $attendance): ?array
    {
        $present = self::present($attendance);
        foreach (['Chair', 'Deputy'] as $role) foreach ($present as $row) if ($row['member_role'] === $role && $row['user_id'] !== null) return $row;
        return null;
    }

    /** What the signatures stand for. Any later change gives another fingerprint. */
    public static function fingerprint(array $meeting, array $attendance, array $agenda, array $items): string
    {
        $pick = static fn(array $rows, array $keys): array => array_map(static fn(array $row): array => array_map(static fn(string $key): string => (string)($row[$key] ?? ''), $keys), array_values($rows));
        return hash('sha256', (string)json_encode([
            $pick([$meeting], ['id', 'meeting_no', 'meeting_title', 'meeting_date', 'meeting_time', 'location', 'meeting_mode', 'guests', 'minutes_summary', 'required_quorum_count']),
            $pick($attendance, ['id', 'member_name', 'member_role', 'attendance_status']),
            $pick($agenda, ['item_no', 'title', 'status', 'decision_summary']),
            $pick($items, ['id', 'item_kind', 'recommendation_text', 'agenda_item_id', 'authority_name', 'responsible_user_id', 'target_date', 'vote_state', 'votes_for', 'votes_against', 'votes_abstain']),
        ], JSON_UNESCAPED_UNICODE));
    }

    /** The state of an item once the minutes are approved. */
    public static function afterApproval(string $voteState, string $kind): string
    {
        if ($voteState !== 'Adopted') return 'Rejected';
        return $kind === 'Recommendation' ? 'Authority' : 'Open';
    }

    /** @return list<array{0:string,1?:array}> what still keeps the minutes from being sent for signature */
    public static function missing(array $quorum, array $agenda, array $items): array
    {
        $problems = [];
        if (!$quorum['met']) $problems[] = ['error_quorum', ['present' => $quorum['present'], 'required' => $quorum['required']]];
        $open = count(array_filter($agenda, static fn(array $row): bool => $row['status'] === 'Planned'));
        if ($open) $problems[] = ['error_agenda_open', ['count' => $open]];
        $votes = count(array_filter($items, static fn(array $row): bool => !in_array($row['vote_state'], ['Adopted', 'Not adopted'], true)));
        if ($votes) $problems[] = ['error_votes_open', ['count' => $votes]];
        return $problems;
    }

    /** @return array{0:array,1:list<array>} */
    public static function readCommittee(array $input, array $programs, bool $mayShare): array
    {
        $text = self::text($input);
        $values = ['committee_name' => $text('committee_name'), 'committee_kind' => $text('committee_kind'), 'program_specification_id' => $text('program_specification_id') !== '' ? (int)$text('program_specification_id') : null, 'quorum_percent' => (int)($text('quorum_percent') !== '' ? $text('quorum_percent') : 50), 'vote_rule' => $text('vote_rule') !== '' ? $text('vote_rule') : 'present', 'mandate' => $text('mandate') !== '' ? $text('mandate') : null];
        $problems = [];
        if ($values['committee_name'] === '' || mb_strlen($values['committee_name']) > 255) $problems[] = ['error_committee_name'];
        if (!in_array($values['committee_kind'], self::KINDS, true)) $problems[] = ['error_committee_kind'];
        if ($values['program_specification_id'] === null ? !$mayShare : !in_array($values['program_specification_id'], $programs, true)) $problems[] = ['error_committee_program'];
        if ($values['quorum_percent'] < 50 || $values['quorum_percent'] > 99) $problems[] = ['error_quorum_percent'];
        if (!in_array($values['vote_rule'], self::VOTE_RULES, true)) $problems[] = ['error_vote_rule'];
        if (mb_strlen((string)$values['mandate']) > 5000) $problems[] = ['error_long_text'];
        return [$values, $problems];
    }

    /** @return array{0:array,1:list<string>,2:list<array>} meeting, agenda titles, problems */
    public static function readMeeting(array $input): array
    {
        $text = self::text($input);
        $values = ['meeting_title' => $text('meeting_title'), 'meeting_date' => $text('meeting_date'), 'meeting_time' => $text('meeting_time') !== '' ? $text('meeting_time') : null, 'location' => $text('location') !== '' ? $text('location') : null, 'meeting_mode' => $text('meeting_mode') !== '' ? $text('meeting_mode') : 'In Person'];
        $agenda = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text('agenda')) ?: []), static fn(string $line): bool => $line !== ''));
        $problems = [];
        if ($values['meeting_title'] === '' || mb_strlen($values['meeting_title']) > 255) $problems[] = ['error_title'];
        if (!self::isDate($values['meeting_date'])) $problems[] = ['error_date'];
        if ($values['meeting_time'] !== null && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:\d\d)?$/D', $values['meeting_time'])) $problems[] = ['error_time'];
        if (mb_strlen((string)$values['location']) > 255) $problems[] = ['error_long_text'];
        if (!in_array($values['meeting_mode'], self::MODES, true)) $problems[] = ['error_meeting_mode'];
        if (!$agenda || count($agenda) > 50 || array_filter($agenda, static fn(string $line): bool => mb_strlen($line) > 255)) $problems[] = ['error_agenda'];
        return [$values, $agenda, $problems];
    }

    /** @param list<int> $users @param list<int> $agenda @return array{0:array,1:list<array>} */
    public static function readItem(array $input, array $users, array $agenda): array
    {
        $text = self::text($input);
        $values = ['item_kind' => $text('item_kind'), 'recommendation_text' => $text('recommendation_text'), 'agenda_item_id' => $text('agenda_item_id') !== '' ? (int)$text('agenda_item_id') : null, 'authority_name' => $text('authority_name') !== '' ? $text('authority_name') : null] + self::assignment($input);
        $problems = self::assignmentProblems($values, $users);
        if (!in_array($values['item_kind'], self::KINDS_OF_ITEM, true)) $problems[] = ['error_item_kind'];
        if ($values['recommendation_text'] === '' || mb_strlen($values['recommendation_text']) > 2000) $problems[] = ['error_item_text'];
        if ($values['agenda_item_id'] !== null && !in_array($values['agenda_item_id'], $agenda, true)) $problems[] = ['error_agenda'];
        if ($values['item_kind'] === 'Recommendation' && ($values['authority_name'] === null || mb_strlen($values['authority_name']) > 255)) $problems[] = ['error_authority'];
        if ($values['item_kind'] === 'Decision') $values['authority_name'] = null;
        return [$values, $problems];
    }

    /** @return array{responsible_user_id:?int, target_date:?string} */
    public static function assignment(array $input): array
    {
        $text = self::text($input);
        return ['responsible_user_id' => $text('responsible_user_id') !== '' ? (int)$text('responsible_user_id') : null, 'target_date' => $text('target_date') !== '' ? $text('target_date') : null];
    }

    /** @return list<array> */
    public static function assignmentProblems(array $values, array $users): array
    {
        $problems = [];
        if ($values['responsible_user_id'] !== null && !in_array($values['responsible_user_id'], $users, true)) $problems[] = ['error_item_owner'];
        if ($values['target_date'] !== null && !self::isDate($values['target_date'])) $problems[] = ['error_date'];
        if (($values['responsible_user_id'] === null) !== ($values['target_date'] === null)) $problems[] = ['error_owner_and_date'];
        return $problems;
    }

    public static function text(array $input): callable
    {
        return static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }

    public static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value && $value >= '2000-01-01' && $value < '2100-01-01';
    }
}
