<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\Activity\ActivityRules;
use QualitySystem\Domain\Committee\CommitteeRules;
use QualitySystem\Repositories\CommitteeRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Security\RecordScope;
use QualitySystem\Support\UploadedDocument;
use RuntimeException;
use Throwable;

/** Formation, meetings, votes, signed minutes and the follow-up of every decision. */
final class CommitteeService
{
    private const PASSWORD_TRIES = 5;
    private const PASSWORD_WAIT = 900;

    private readonly CommitteeRepository $repo;
    private readonly RequirementRepository $requirements;
    private ?array $roles = null;
    private ?array $programs = null;
    /** @var list<string> files stored during the current change, removed again if it fails */
    private array $made = [];

    public function __construct(private readonly PDO $pdo, private readonly string $role, private readonly int $userId, private readonly string $userName)
    {
        $this->repo = new CommitteeRepository($pdo);
        $this->requirements = new RequirementRepository($pdo);
    }

    public function can(string $permission): bool
    {
        return PermissionMatrix::allows($this->role, 'committees', $permission);
    }

    public function programs(): array
    {
        return $this->programs ??= $this->requirements->programs($this->role, $this->userId);
    }

    /** Only the global roles keep committees that serve no single program. */
    public function mayShare(): bool
    {
        return RecordScope::isGlobal($this->role);
    }

    /** Committees in reach. may_plan: formation, members and duties. may_run: meetings, minutes and follow-up. */
    public function committees(): array
    {
        return array_values(array_filter(array_map(fn(array $row): array => $this->withRights($row, (int)$row['id']), $this->repo->committees()), static fn(array $row): bool => $row['may_see']));
    }

    public function committee(int $id): array
    {
        foreach ($this->committees() as $committee) if ((int)$committee['id'] === $id) return $committee;
        throw new RuntimeException('No such committee.', 404);
    }

    public function meeting(int $id): array
    {
        $meeting = $this->repo->meeting($id);
        if ($meeting === null) throw new RuntimeException('No such meeting.', 404);
        $meeting = $this->withRights($meeting, (int)$meeting['committee_id']);
        // Someone who attended keeps access to that meeting after leaving the committee.
        if (!$meeting['may_see'] && $this->ownRow($this->repo->attendance($id)) === null) throw new RuntimeException('No such meeting.', 404);
        return $meeting;
    }

    public function item(int $id): array
    {
        $item = $this->repo->item($id);
        if ($item === null) throw new RuntimeException('No such decision.', 404);
        $item = $this->withRights($item, (int)$item['committee_id']);
        if (!$item['may_see'] && !$this->isOwner($item) || ($item['state'] === 'Draft' && !$item['may_see'])) throw new RuntimeException('No such decision.', 404);
        return $item;
    }

    public function isOwner(array $item): bool
    {
        return $item['responsible_user_id'] !== null && (int)$item['responsible_user_id'] === $this->userId;
    }

    /** Somebody other than the one who carried it out. */
    public function mayVerify(array $item): bool
    {
        return $item['state'] === 'Done' && !$this->isOwner($item) && ($item['may_run'] || ($item['may_see'] && $this->can('verify')));
    }

    /** @return array<int,array> people with an account, by id */
    public function users(): array
    {
        return array_column($this->requirements->users(), null, 'id');
    }

    public function saveCommittee(?int $id, array $input): int
    {
        $this->require($this->can('plan'));
        if ($id !== null) $this->require($this->committee($id)['may_plan']);
        [$values, $problems] = CommitteeRules::readCommittee($input, array_map('intval', array_column($this->programs(), 'id')), $this->mayShare());
        $this->check($problems);
        if ($id === null) $id = $this->repo->insert('committees', $values + ['status' => 'Active']);
        else $this->repo->update('committees', $id, $values);
        $this->audit('saved', 'committee', $id);
        return $id;
    }

    public function saveMember(array $committee, array $input): void
    {
        $this->require($committee['may_plan']);
        $text = CommitteeRules::text($input);
        $id = (int)$committee['id'];
        $user = $text('user_id') !== '' ? (int)$text('user_id') : null;
        $name = $user !== null ? (string)($this->users()[$user]['full_name'] ?? '') : $text('member_name');
        $role = $text('member_role');
        $problems = [];
        if ($name === '' || mb_strlen($name) > 255) $problems[] = ['error_member'];
        if (!in_array($role, CommitteeRules::ROLES, true)) $problems[] = ['error_member_role'];
        if (mb_strlen($text('member_position')) > 255) $problems[] = ['error_long_text'];
        $this->check($problems);
        $this->transaction(function () use ($id, $user, $name, $role, $text): void {
            $known = null;
            foreach ($this->repo->members($id) as $member) {
                if ($user !== null ? (int)$member['user_id'] === $user : ($member['user_id'] === null && $member['member_name'] === $name)) $known = (int)$member['id'];
                elseif ($role !== 'Member' && $member['member_role'] === $role && $member['status'] === 'Active') throw new DocumentValidationException([['error_role_taken', ['name' => $member['member_name']]]]);
            }
            $values = ['member_name' => $name, 'member_role' => $role, 'member_position' => $text('member_position') !== '' ? $text('member_position') : null, 'status' => 'Active', 'end_date' => null];
            if ($known !== null) $this->repo->update('committee_members', $known, $values);
            else $this->repo->insert('committee_members', $values + ['committee_id' => $id, 'user_id' => $user, 'start_date' => date('Y-m-d')]);
            $this->inviteMembers($id);
        });
        $this->audit('member_saved', 'committee', $id);
    }

    public function endMember(array $committee, int $member): void
    {
        $this->require($committee['may_plan']);
        $this->transaction(function () use ($committee, $member): void {
            $found = array_filter($this->repo->members((int)$committee['id'], true), static fn(array $row): bool => (int)$row['id'] === $member);
            if (!$found) throw new RuntimeException('No such member.', 404);
            $this->repo->update('committee_members', $member, ['status' => 'Ended', 'end_date' => date('Y-m-d')]);
            $this->inviteMembers((int)$committee['id']);
        });
        $this->audit('member_ended', 'committee', (int)$committee['id'], ['member' => $member]);
    }

    public function saveDuties(array $committee, array $input): void
    {
        $this->require($committee['may_plan']);
        $texts = is_array($input['duty'] ?? null) ? $input['duty'] : [];
        $criteria = is_array($input['substandard_id'] ?? null) ? $input['substandard_id'] : [];
        $known = array_map('intval', array_column($this->requirements->criteria(), 'id'));
        $duties = [];
        foreach ($texts as $i => $duty) {
            $duty = is_string($duty) ? trim($duty) : '';
            if ($duty === '') continue;
            $criterion = is_string($criteria[$i] ?? null) && $criteria[$i] !== '' ? (int)$criteria[$i] : null;
            if (mb_strlen($duty) > 1000) $this->check([['error_long_text']]);
            if ($criterion !== null && !in_array($criterion, $known, true)) $this->check([['error_criterion']]);
            $duties[] = ['duty' => $duty, 'substandard_id' => $criterion];
        }
        if (count($duties) > 40) $this->check([['error_long_text']]);
        $this->transaction(function () use ($committee, $duties): void {
            $this->repo->delete('committee_duties', 'committee_id', (int)$committee['id']);
            foreach ($duties as $i => $duty) $this->repo->insert('committee_duties', $duty + ['committee_id' => (int)$committee['id'], 'sort_order' => $i + 1]);
        });
        $this->audit('duties_saved', 'committee', (int)$committee['id'], ['count' => count($duties)]);
    }

    /** Keeps the formation decision. Its file also becomes proof where the catalogue asks for it. */
    public function addFormation(array $committee, array $input, array $file): void
    {
        $this->require($committee['may_plan']);
        $text = CommitteeRules::text($input);
        $problems = [];
        if ($text('reference') === '' || mb_strlen($text('reference')) > 255) $problems[] = ['error_formation_reference'];
        if (!CommitteeRules::isDate($text('decision_date')) || $text('decision_date') > date('Y-m-d')) $problems[] = ['error_formation_date'];
        if ($text('ends_on') !== '' && (!CommitteeRules::isDate($text('ends_on')) || $text('ends_on') <= $text('decision_date'))) $problems[] = ['error_formation_end'];
        $cycle = null;
        foreach ($this->cycles($committee) as $year) if ($year['label'] === $text('academic_year')) $cycle = $year;
        if ($text('academic_year') !== '' && $cycle === null) $problems[] = ['error_formation_year'];
        $this->check($problems);
        $this->guarded(function () use ($committee, $text, $file, $cycle): void {
            $stored = $this->upload($file);
            $save = fn(?int $evidence): int => $this->repo->insert('committee_formations', ['committee_id' => (int)$committee['id'], 'academic_year' => $cycle['label'] ?? null, 'reference' => $text('reference'), 'decision_date' => $text('decision_date'), 'ends_on' => $text('ends_on') !== '' ? $text('ends_on') : null, 'file_name' => $stored['name'] ?? null, 'file_path' => $stored['key'] ?? null, 'evidence_item_id' => $evidence, 'recorded_by_name' => $this->userName]);
            $this->proven($committee, $cycle, $stored !== null ? 'formation' : null, $text('reference') . ' · ' . $committee['committee_name'], fn(): array => [[$stored['name'], $stored['key']]], $save);
        });
        $this->audit('formed', 'committee', (int)$committee['id']);
    }

    public function setArchived(array $committee, bool $archived): void
    {
        $this->require($committee['may_plan']);
        $this->repo->update('committees', (int)$committee['id'], ['status' => $archived ? 'Archived' : 'Active']);
        $this->audit($archived ? 'archived' : 'restored', 'committee', (int)$committee['id']);
    }

    /** Only a committee that never met can be removed. */
    public function deleteCommittee(array $committee): void
    {
        $this->require($committee['may_plan']);
        $id = (int)$committee['id'];
        $files = [];
        $this->transaction(function () use ($id, &$files): void {
            if ($this->repo->meetings($id) || $this->repo->register([$id])) throw new DocumentValidationException([['error_committee_used']]);
            $files = array_filter(array_column($this->repo->formations($id), 'file_path'));
            $this->repo->delete('committee_members', 'committee_id', $id);
            $this->repo->delete('committees', 'id', $id);
        });
        foreach ($files as $file) UploadedDocument::remove($file);
        $this->audit('deleted', 'committee', $id);
    }

    public function schedule(array $committee, array $input): int
    {
        $this->require($committee['may_run'] && $committee['status'] === 'Active');
        [$values, $agenda, $problems] = CommitteeRules::readMeeting($input);
        if (!$this->repo->members((int)$committee['id'], true)) $problems[] = ['error_no_members'];
        $this->check($problems);
        $id = 0;
        $this->transaction(function () use ($committee, $values, $agenda, &$id): void {
            $id = $this->repo->insert('committee_meetings', $values + ['committee_id' => (int)$committee['id'], 'meeting_no' => $this->repo->nextNumber((int)$committee['id']), 'agenda' => implode("\n", $agenda), 'status' => 'Scheduled']);
            $this->setAgenda($id, $agenda);
            $this->inviteMembers((int)$committee['id']);
        });
        $this->audit('scheduled', 'committee_meeting', $id);
        return $id;
    }

    public function changeMeeting(int $id, array $input): void
    {
        [$values, $agenda, $problems] = CommitteeRules::readMeeting($input);
        $this->check($problems);
        $this->onMeeting($id, ['Scheduled'], 'changed', function () use ($id, $values, $agenda): void {
            $this->repo->update('committee_meetings', $id, $values + ['agenda' => implode("\n", $agenda)]);
            $this->setAgenda($id, $agenda);
        });
    }

    public function cancelMeeting(int $id, string $reason): void
    {
        $reason = $this->note($reason);
        $this->onMeeting($id, ['Scheduled', 'Held'], 'cancelled', function () use ($id, $reason): void {
            if ($this->repo->items($id)) throw new DocumentValidationException([['error_meeting_items']]);
            $this->repo->update('committee_meetings', $id, ['status' => 'Cancelled', 'cancel_reason' => $reason]);
        });
    }

    /** Who came. This settles the quorum, so it is closed once voting has begun. */
    public function saveAttendance(int $id, array $input): void
    {
        $given = is_array($input['attendance'] ?? null) ? $input['attendance'] : [];
        $guests = CommitteeRules::text($input)('guests');
        if (mb_strlen($guests) > 1000) $this->check([['error_long_text']]);
        $this->onMeeting($id, ['Scheduled', 'Held'], 'attendance', function (array $meeting) use ($id, $given, $guests): void {
            if ($meeting['meeting_date'] > date('Y-m-d')) throw new DocumentValidationException([['error_meeting_future']]);
            if (array_filter($this->repo->items($id), static fn(array $item): bool => $item['vote_state'] !== 'None')) throw new DocumentValidationException([['error_attendance_closed']]);
            $rows = $this->repo->attendance($id);
            foreach ($rows as &$row) {
                $row['attendance_status'] = $given[$row['id']] ?? null;
                if (!in_array($row['attendance_status'], CommitteeRules::ATTENDANCE, true)) throw new DocumentValidationException([['error_attendance', ['name' => $row['member_name']]]]);
                $this->repo->update('committee_meeting_attendance', (int)$row['id'], ['attendance_status' => $row['attendance_status']]);
            }
            unset($row);
            $quorum = CommitteeRules::quorum($rows, (int)$meeting['quorum_percent']);
            $this->repo->update('committee_meetings', $id, ['status' => 'Held', 'guests' => $guests !== '' ? $guests : null, 'required_quorum_count' => $quorum['required'], 'quorum_met' => (int)$quorum['met']]);
        });
    }

    public function saveMinutes(int $id, array $input): void
    {
        $text = CommitteeRules::text($input);
        $states = is_array($input['agenda_state'] ?? null) ? $input['agenda_state'] : [];
        $notes = is_array($input['discussion'] ?? null) ? $input['discussion'] : [];
        $this->onMeeting($id, ['Held'], 'minutes', function () use ($id, $text, $states, $notes): void {
            $problems = [];
            foreach ($this->repo->agenda($id) as $row) {
                $state = is_string($states[$row['id']] ?? null) ? $states[$row['id']] : '';
                $note = is_string($notes[$row['id']] ?? null) ? trim($notes[$row['id']]) : '';
                if (!in_array($state, [...CommitteeRules::AGENDA_STATES, 'Planned'], true)) $problems[] = ['error_agenda'];
                if (mb_strlen($note) > 10000 || ($state === 'Discussed' && $note === '')) $problems[] = ['error_discussion', ['number' => $row['item_no']]];
                if (!$problems) $this->repo->update('committee_meeting_agenda_items', (int)$row['id'], ['status' => $state, 'decision_summary' => $note !== '' ? $note : null]);
            }
            if (mb_strlen($text('minutes_summary')) > 10000) $problems[] = ['error_long_text'];
            $this->check($problems);
            $this->repo->update('committee_meetings', $id, ['minutes_summary' => $text('minutes_summary') !== '' ? $text('minutes_summary') : null]);
        });
    }

    public function saveItem(int $id, array $input): void
    {
        $item = CommitteeRules::text($input)('item_id');
        $this->onMeeting($id, ['Held'], 'item_saved', function (array $meeting) use ($id, $input, $item): void {
            [$values, $problems] = CommitteeRules::readItem($input, array_keys($this->users()), array_map('intval', array_column($this->repo->agenda($id), 'id')));
            $this->check($problems);
            if ($item === '') $this->repo->insert('committee_recommendations', $values + ['meeting_id' => $id, 'committee_id' => (int)$meeting['committee_id'], 'state' => 'Draft', 'status' => 'Draft']);
            else $this->repo->update('committee_recommendations', $this->itemOf($id, (int)$item, ['None']), $values);
        });
    }

    public function deleteItem(int $id, int $item): void
    {
        $this->onMeeting($id, ['Held'], 'item_deleted', fn() => $this->repo->delete('committee_recommendations', 'id', $this->itemOf($id, $item, ['None'])));
    }

    public function openVote(int $id, int $item): void
    {
        $this->onMeeting($id, ['Held'], 'vote_opened', function (array $meeting) use ($id, $item): void {
            $this->quorumOf($meeting);
            $this->repo->update('committee_recommendations', $this->itemOf($id, $item, ['None']), ['vote_state' => 'Open']);
        });
    }

    /** A member votes from the own account and may change the vote until it closes. */
    public function vote(int $id, int $item, string $vote): void
    {
        if (!in_array($vote, CommitteeRules::VOTES, true)) $this->check([['error_vote']]);
        $this->transaction(function () use ($id, $item, $vote): void {
            $this->lock($id, ['Held']);
            $this->itemOf($id, $item, ['Open']);
            $row = $this->ownRow(CommitteeRules::present($this->repo->attendance($id)));
            $this->require($row !== null);
            $this->saveVote($id, $item, (int)$row['id'], $vote, true);
        });
        $this->audit('voted', 'committee_recommendation', $item);
    }

    /** A show of hands entered by an officer. Votes that members gave themselves stay as they are. */
    public function recordVotes(int $id, int $item, array $input): void
    {
        $given = is_array($input['votes'] ?? null) ? $input['votes'] : [];
        $this->onMeeting($id, ['Held'], 'votes_recorded', function () use ($id, $item, $given): void {
            $this->itemOf($id, $item, ['Open']);
            foreach (CommitteeRules::present($this->repo->attendance($id)) as $row) {
                $vote = $given[$row['id']] ?? '';
                if ($vote === '') continue;
                if (!in_array($vote, CommitteeRules::VOTES, true)) throw new DocumentValidationException([['error_vote']]);
                $this->saveVote($id, $item, (int)$row['id'], $vote, false);
            }
        });
    }

    /** Everybody present agrees, so the item is adopted without counting hands. */
    public function adoptByConsensus(int $id, int $item): void
    {
        $this->onMeeting($id, ['Held'], 'consensus', function (array $meeting) use ($id, $item): void {
            $this->quorumOf($meeting);
            $this->itemOf($id, $item, ['None', 'Open']);
            $votes = $this->repo->votes($id)[$item] ?? [];
            if (array_filter($votes, static fn(array $vote): bool => $vote['vote'] !== 'For')) throw new DocumentValidationException([['error_consensus']]);
            foreach (CommitteeRules::present($this->repo->attendance($id)) as $row) if (!isset($votes[(int)$row['id']])) $this->saveVote($id, $item, (int)$row['id'], 'For', false);
            $this->repo->update('committee_recommendations', $item, ['vote_state' => 'Adopted']);
        });
    }

    public function closeVote(int $id, int $item): void
    {
        $this->onMeeting($id, ['Held'], 'vote_closed', function (array $meeting) use ($id, $item): void {
            $quorum = $this->quorumOf($meeting);
            $this->itemOf($id, $item, ['Open']);
            $votes = $this->repo->votes($id)[$item] ?? [];
            if (!$votes) throw new DocumentValidationException([['error_no_votes']]);
            $this->repo->update('committee_recommendations', $item, ['vote_state' => CommitteeRules::result(array_values($votes), $quorum['present'], $meeting['vote_rule'])['adopted'] ? 'Adopted' : 'Not adopted']);
        });
    }

    /** Starts the vote on one item again. The earlier votes are dropped, and the audit log keeps the fact. */
    public function resetVote(int $id, int $item): void
    {
        $this->onMeeting($id, ['Held'], 'vote_reset', function () use ($id, $item): void {
            $this->repo->update('committee_recommendations', $this->itemOf($id, $item, ['Open', 'Adopted', 'Not adopted']), ['vote_state' => 'None']);
            $this->repo->delete('committee_votes', 'recommendation_id', $item);
        });
    }

    public function submitMinutes(int $id): void
    {
        $this->onMeeting($id, ['Held'], 'minutes_submitted', function (array $meeting) use ($id): void {
            $rows = $this->repo->attendance($id);
            $this->check(CommitteeRules::missing(CommitteeRules::quorum($rows, (int)$meeting['quorum_percent']), $this->repo->agenda($id), $this->repo->items($id)));
            foreach ($rows as $row) $this->repo->update('committee_meeting_attendance', (int)$row['id'], ['signature_name' => null, 'signed_at' => null, 'signed_sha256' => null]);
            $this->repo->update('committee_meetings', $id, ['status' => 'Minutes Review', 'minutes_sha256' => $this->fingerprint($id), 'submitted_by_user_id' => $this->userId, 'submitted_at' => $this->requirements->now(), 'returned_note' => null]);
        });
    }

    /** A present member signs the minutes as they were sent, from the own account and with its password. */
    public function sign(int $id, string $password): void
    {
        $this->confirmPassword($password);
        $this->transaction(function () use ($id): void {
            $meeting = $this->lock($id, ['Minutes Review']);
            $row = $this->ownRow(CommitteeRules::present($this->repo->attendance($id)));
            $this->require($row !== null);
            if ($row['signed_at'] !== null) throw new DocumentValidationException([['error_signed']]);
            $this->putSignature($meeting, $row);
        });
        $this->audit('signed', 'committee_meeting', $id);
    }

    /** Sends the minutes back for changes. Any present member or officer may object; the signatures then lapse. */
    public function returnMinutes(int $id, string $note): void
    {
        $note = $this->note($note);
        $this->transaction(function () use ($id, $note): void {
            $meeting = $this->lock($id, ['Minutes Review']);
            $rows = $this->repo->attendance($id);
            $this->require($this->meeting($id)['may_run'] || $this->ownRow(CommitteeRules::present($rows)) !== null);
            foreach ($rows as $row) $this->repo->update('committee_meeting_attendance', (int)$row['id'], ['signature_name' => null, 'signed_at' => null, 'signed_sha256' => null]);
            $this->repo->update('committee_meetings', (int)$meeting['id'], ['status' => 'Held', 'minutes_sha256' => null, 'returned_note' => mb_substr($this->userName . ': ' . $note, 0, 1000)]);
        });
        $this->audit('minutes_returned', 'committee_meeting', $id);
    }

    /**
     * Closes the meeting: the chair signs with the own account, or an officer attaches the signed paper when the chair has none.
     * @param callable(array,array,array,array,array):string $word builds the minutes from meeting, attendance, agenda, items and votes
     */
    public function approveMinutes(int $id, string $password, array $file, callable $word): void
    {
        $approver = CommitteeRules::approver($this->repo->attendance($id));
        $meeting = $this->meeting($id);
        if ($approver !== null) {
            $this->require((int)$approver['user_id'] === $this->userId);
            $this->confirmPassword($password);
        } else $this->require($meeting['may_run']);
        $this->guarded(function () use ($id, $meeting, $approver, $file, $word): void {
            $signed = $this->upload($file);
            if ($approver === null && $signed === null) throw new DocumentValidationException([['error_signed_file']]);
            $cycle = ActivityRules::cycleOf($this->cycles($meeting), $meeting['meeting_date']);
            $papers = function () use ($id, $approver, $signed, $word): array {
                $now = $this->lock($id, ['Minutes Review']);
                if ($approver !== null) $this->putSignature($now, $approver);
                elseif (!hash_equals((string)$now['minutes_sha256'], $this->fingerprint($id))) throw new DocumentValidationException([['error_stale_action']]);
                $this->repo->update('committee_meetings', $id, ['status' => 'Closed', 'minutes_approved' => 1, 'approved_by_user_id' => $this->userId, 'approved_by_name' => $this->userName, 'approved_at' => $this->requirements->now(), 'signed_file_name' => $signed['name'] ?? null, 'signed_file_path' => $signed['key'] ?? null]);
                foreach ($this->repo->items($id) as $item) {
                    $this->repo->update('committee_recommendations', (int)$item['id'], ['state' => CommitteeRules::afterApproval($item['vote_state'], $item['item_kind'])]);
                    $this->log((int)$item['id'], 'created');
                }
                $bytes = $word($this->repo->meeting($id), $this->repo->attendance($id), $this->repo->agenda($id), $this->repo->items($id), $this->repo->votes($id));
                $this->made[] = $key = UploadedDocument::keep($bytes, 'docx', 'committees');
                $this->repo->update('committee_meetings', $id, ['minutes_file_path' => $key, 'minutes_file_sha256' => hash('sha256', $bytes)]);
                return array_merge([['minutes-' . $now['meeting_date'] . '.docx', $key]], $signed !== null ? [[$signed['name'], $signed['key']]] : []);
            };
            $this->proven($meeting, $cycle, 'minutes', $meeting['committee_name'] . ' · ' . $meeting['meeting_title'] . ' (' . $meeting['meeting_date'] . ')', $papers, function (?int $evidence) use ($id): void {
                if ($evidence !== null) $this->repo->update('committee_meetings', $id, ['evidence_item_id' => $evidence]);
            });
        });
        $this->audit('minutes_approved', 'committee_meeting', $id);
    }

    /** Requirements this person may prove with the approved minutes. @return array<int,array> */
    public function proofChoices(array $meeting): array
    {
        if ($meeting['status'] !== 'Closed' || $meeting['program_specification_id'] === null) return [];
        $evidence = (int)$meeting['evidence_item_id'];
        $rows = array_filter($this->requirements->board((int)$meeting['program_specification_id'], ActivityRules::cycleOf($this->cycles($meeting), $meeting['meeting_date'])), fn(array $row): bool => $row['state'] !== 'not_applicable' && $row['kind'] !== 'check'
            && RequirementService::mayContribute($this->role, $this->userId, $row) && (!$evidence || !in_array($evidence, array_map('intval', array_column($row['links'], 'evidence_item_id')), true)));
        return $meeting['may_see'] ? array_column($rows, null, 'id') : [];
    }

    public function useAsProof(array $meeting, int $requirement): void
    {
        $row = $this->proofChoices($meeting)[$requirement] ?? null;
        if ($row === null) $this->check([['error_choose_requirement']]);
        $cycle = ActivityRules::cycleOf($this->cycles($meeting), $meeting['meeting_date']);
        $this->guarded(function () use ($meeting, $row, $cycle): void {
            $id = (int)$meeting['id'];
            $this->link($row, (int)$meeting['program_specification_id'], $cycle, function () use ($id, $row, $cycle): int {
                $now = $this->lock($id, ['Closed']);
                if ($now['evidence_item_id'] !== null) return (int)$now['evidence_item_id'];
                $files = array_merge([['minutes-' . $now['meeting_date'] . '.docx', (string)$now['minutes_file_path']]], $now['signed_file_path'] !== null ? [[$now['signed_file_name'], $now['signed_file_path']]] : []);
                $evidence = $this->evidence($row, $cycle, $now['committee_name'] . ' · ' . $now['meeting_title'] . ' (' . $now['meeting_date'] . ')', $files);
                $this->repo->update('committee_meetings', $id, ['evidence_item_id' => $evidence]);
                return $evidence;
            }, false);
        });
    }

    /** Keeps the register of one year as proof of what became of the decisions. */
    public function keepRegister(array $committee, array $cycle, callable $word): void
    {
        $this->require($committee['may_plan']);
        $row = $this->provenBy($committee, $cycle, 'minutes');
        if ($row === null) $this->check([['error_choose_requirement']]);
        $this->guarded(function () use ($committee, $cycle, $row, $word): void {
            $this->made[] = $key = UploadedDocument::keep($word(), 'docx', 'committees');
            $this->link($row, (int)$committee['program_specification_id'], $cycle, fn(): int => $this->evidence($row, $cycle, $committee['committee_name'] . ' · ' . $cycle['label'] . ' (' . date('Y-m-d') . ')', [['decisions-' . date('Y-m-d') . '.docx', $key]]), true);
            // The evidence has its own copy.
            UploadedDocument::remove($key);
        });
    }

    /** The requirement a committee's papers of one kind prove in a year, if the program has it. */
    public function provenBy(array $committee, ?array $cycle, string $paper): ?array
    {
        $key = CommitteeRules::PROOF[$committee['committee_kind']][$paper] ?? null;
        if ($key === null || $cycle === null || $committee['program_specification_id'] === null) return null;
        foreach ($this->requirements->board((int)$committee['program_specification_id'], $cycle) as $row) if ($row['catalogue_key'] === $key && $row['state'] !== 'not_applicable') return $row;
        return null;
    }

    public function cycles(array $committee): array
    {
        return $committee['program_specification_id'] !== null ? $this->requirements->cycles((int)$committee['program_specification_id']) : [];
    }

    /** The answer of the council or dean a recommendation was raised to. */
    public function recordAuthority(int $id, array $input, array $file): void
    {
        $text = CommitteeRules::text($input);
        $approved = $text('decision') === 'Approved';
        $problems = [];
        if (!$approved && $text('decision') !== 'Rejected') $problems[] = ['error_authority_decision'];
        if ($text('authority_reference') === '' || mb_strlen($text('authority_reference')) > 255) $problems[] = ['error_reference_required'];
        if (!CommitteeRules::isDate($text('authority_date')) || $text('authority_date') > date('Y-m-d')) $problems[] = ['error_date'];
        if (!$approved && $text('note') === '') $problems[] = ['error_note_required'];
        if (mb_strlen($text('note')) > 2000) $problems[] = ['error_long_text'];
        $this->check($problems);
        $this->onItem($id, ['Authority'], 'authority', fn(array $item): bool => $item['may_run'], $file, function (array $item, ?array $stored) use ($id, $text, $approved): void {
            if ($text('authority_date') < $item['meeting_date']) throw new DocumentValidationException([['error_authority_date']]);
            $this->repo->update('committee_recommendations', $id, ['state' => $approved ? 'Open' : 'Rejected', 'authority_reference' => $text('authority_reference'), 'authority_date' => $text('authority_date')]);
            $this->log($id, $approved ? 'authority' : 'rejected', $text('note'), $stored);
        });
    }

    public function assign(int $id, array $input): void
    {
        $values = CommitteeRules::assignment($input);
        $problems = CommitteeRules::assignmentProblems($values, array_keys($this->users()));
        if (!$problems && $values['responsible_user_id'] === null) $problems[] = ['error_item_owner'];
        $this->check($problems);
        $this->onItem($id, ['Authority', 'Open'], 'assigned', fn(array $item): bool => $item['may_run'], [], function () use ($id, $values): void {
            $this->repo->update('committee_recommendations', $id, $values);
            $this->log($id, 'assigned', $this->users()[$values['responsible_user_id']]['full_name'] . ' · ' . $values['target_date']);
        });
    }

    public function progress(int $id, string $note, array $file, bool $finished): void
    {
        $note = $this->note($note, 2000);
        $this->onItem($id, ['Open'], $finished ? 'finished' : 'progress', $this->isOwner(...), $file, function (array $item, ?array $stored) use ($id, $note, $finished): void {
            if ($finished && $stored === null && !array_filter(array_column($this->repo->updates($id), 'file_path'))) throw new DocumentValidationException([['error_item_file']]);
            if ($finished) $this->repo->update('committee_recommendations', $id, ['state' => 'Done']);
            $this->log($id, $finished ? 'done' : 'progress', $note, $stored);
        });
    }

    public function verify(int $id, bool $accepted, string $note): void
    {
        $note = $this->note($note, 2000);
        $this->onItem($id, ['Done'], $accepted ? 'verified' : 'returned', $this->mayVerify(...), [], function () use ($id, $accepted, $note): void {
            $this->repo->update('committee_recommendations', $id, ['state' => $accepted ? 'Verified' : 'Open']);
            $this->log($id, $accepted ? 'verified' : 'returned', $note);
        });
    }

    public function cancelItem(int $id, string $note): void
    {
        $note = $this->note($note, 2000);
        $this->onItem($id, ['Authority', 'Open', 'Done'], 'item_cancelled', fn(array $item): bool => $item['may_run'], [], function () use ($id, $note): void {
            $this->repo->update('committee_recommendations', $id, ['state' => 'Cancelled']);
            $this->log($id, 'cancelled', $note);
        });
    }

    /** @return list<array{kind:string,title:string,code:string,link:string,due:?string,waiting:bool}> what waits for this person */
    public function waiting(): array
    {
        $today = date('Y-m-d');
        $list = [];
        $add = static function (string $kind, string $title, string $committee, string $link, ?string $due, bool $waiting) use (&$list): void {
            $list[] = ['kind' => $kind, 'title' => mb_strimwidth($title, 0, 160, '…'), 'code' => $committee, 'link' => $link, 'due' => $due, 'waiting' => $waiting];
        };
        $committees = array_column($this->committees(), null, 'id');
        foreach ($this->repo->unfinishedMeetings() as $meeting) {
            $rows = $this->repo->attendance((int)$meeting['id']);
            $mine = $this->ownRow($rows);
            $committee = $committees[(int)$meeting['committee_id']] ?? null;
            $runs = $committee !== null && $this->handles($committee);
            $link = '/committees/meetings/' . (int)$meeting['id'];
            $say = static fn(string $kind, ?string $due, bool $waiting) => $add($kind, $meeting['meeting_title'], $meeting['committee_name'], $link, $due, $waiting);
            $present = $mine !== null && in_array($mine['attendance_status'], CommitteeRules::PRESENT, true);
            if ($meeting['status'] === 'Scheduled' && $meeting['meeting_date'] >= $today) {
                if ($mine !== null) $say('committee_meeting', $meeting['meeting_date'], false);
            } elseif ($meeting['status'] !== 'Minutes Review') {
                if ($runs) $say($meeting['returned_note'] !== null ? 'committee_minutes_returned' : 'committee_minutes', (new \DateTimeImmutable($meeting['meeting_date']))->modify('+' . CommitteeRules::MINUTES_DAYS . ' days')->format('Y-m-d'), true);
                if ($present) {
                    $votes = $this->repo->votes((int)$meeting['id']);
                    foreach ($this->repo->items((int)$meeting['id']) as $item) if ($item['vote_state'] === 'Open' && !isset($votes[(int)$item['id']][(int)$mine['id']])) $add('committee_vote', $item['recommendation_text'], $meeting['committee_name'], $link . '#item-' . (int)$item['id'], null, true);
                }
            } else {
                $approver = CommitteeRules::approver($rows);
                if ($approver !== null ? (int)$approver['user_id'] === $this->userId : $runs) $say('committee_approve', null, true);
                elseif ($present && $mine['signed_at'] === null) $say('committee_sign', null, true);
            }
        }
        foreach ($this->openItems() as $item) {
            $link = '/committees/items/' . (int)$item['id'];
            $committee = $committees[(int)$item['committee_id']] ?? null;
            $runs = $committee !== null && $this->handles($committee);
            $say = static fn(string $kind, ?string $due, bool $waiting) => $add($kind, $item['recommendation_text'], $item['committee_name'], $link, $due, $waiting);
            if ($item['state'] === 'Open' && $this->isOwner($item)) $say($item['last_event'] === 'returned' ? 'recommendation_returned' : 'recommendation', $item['target_date'], $item['last_event'] === 'returned');
            if ($item['state'] === 'Authority' && $runs) $say('committee_authority', null, true);
            if ($item['state'] === 'Done' && $runs && !$this->isOwner($item)) $say('committee_verify', null, true);
        }
        foreach ($this->repo->ending((new \DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d')) as $row) if ($committees[(int)$row['id']]['may_plan'] ?? false) $add('committee_renew', $row['committee_name'], '', '/committees/' . (int)$row['id'] . '#formation', $row['ends_on'], false);
        return $list;
    }

    /** Decisions in progress of the committees this person plans, for the team overview. */
    public function followed(): array
    {
        $ids = array_map('intval', array_column(array_filter($this->committees(), static fn(array $row): bool => $row['may_plan']), 'id'));
        return array_values(array_filter($this->openItems(), static fn(array $item): bool => in_array((int)$item['committee_id'], $ids, true) && $item['state'] !== 'Authority'));
    }

    /** Decisions of every committee in reach, and those this person carries out. */
    public function register(?int $committee = null): array
    {
        if ($committee !== null) return $this->repo->register([$committee]);
        return $this->repo->register(array_column($this->committees(), 'id'), $this->userId);
    }

    public function fingerprint(int $meeting): string
    {
        return CommitteeRules::fingerprint($this->repo->meeting($meeting), $this->repo->attendance($meeting), $this->repo->agenda($meeting), $this->repo->items($meeting));
    }

    /** The attendance row of this person. */
    public function ownRow(array $attendance): ?array
    {
        foreach ($attendance as $row) if ($row['user_id'] !== null && (int)$row['user_id'] === $this->userId) return $row;
        return null;
    }

    private function openItems(): array
    {
        return array_filter($this->register(), static fn(array $item): bool => in_array($item['state'], ['Authority', 'Open', 'Done'], true));
    }

    /** The officers run a committee. Planners are only asked where no officer has an account. */
    private function handles(array $committee): bool
    {
        $officers = array_filter($this->repo->members((int)$committee['id'], true), static fn(array $row): bool => $row['user_id'] !== null && in_array($row['member_role'], CommitteeRules::OFFICERS, true));
        return $officers ? in_array($this->userId, array_map('intval', array_column($officers, 'user_id')), true) : $committee['may_plan'];
    }

    private function withRights(array $row, int $committee): array
    {
        $this->roles ??= $this->repo->memberships($this->userId);
        $own = $this->roles[$committee] ?? null;
        $program = $row['program_specification_id'] !== null ? (int)$row['program_specification_id'] : null;
        $reach = $this->mayShare() || ($program !== null && in_array($program, array_map('intval', array_column($this->programs(), 'id')), true));
        $row['may_plan'] = $reach && $this->can('plan');
        $row['may_run'] = $row['may_plan'] || in_array($own, CommitteeRules::OFFICERS, true);
        $row['may_see'] = $row['may_run'] || $own !== null || ($this->can('view_all') && ($reach || ($program === null && $this->programs() !== [])));
        $row['own_role'] = $own;
        return $row;
    }

    /** Keeps the list of invited members in step until the meeting is held. */
    private function inviteMembers(int $committee): void
    {
        $members = array_column($this->repo->members($committee, true), null, 'id');
        foreach ($this->repo->meetings($committee) as $meeting) {
            if ($meeting['status'] !== 'Scheduled') continue;
            $listed = [];
            foreach ($this->repo->attendance((int)$meeting['id']) as $row) {
                $member = $members[(int)$row['member_id']] ?? null;
                if ($member === null) { $this->repo->delete('committee_meeting_attendance', 'id', (int)$row['id']); continue; }
                $listed[(int)$row['member_id']] = true;
                $this->repo->update('committee_meeting_attendance', (int)$row['id'], ['member_name' => $member['member_name'], 'member_role' => $member['member_role']]);
            }
            foreach (array_diff_key($members, $listed) as $id => $member) $this->repo->insert('committee_meeting_attendance', ['meeting_id' => (int)$meeting['id'], 'member_id' => $id, 'staff_id' => $member['staff_id'], 'member_name' => $member['member_name'], 'member_role' => $member['member_role'], 'attendance_status' => 'Invited']);
        }
    }

    private function setAgenda(int $meeting, array $titles): void
    {
        $this->repo->delete('committee_meeting_agenda_items', 'meeting_id', $meeting);
        foreach ($titles as $i => $title) $this->repo->insert('committee_meeting_agenda_items', ['meeting_id' => $meeting, 'item_no' => $i + 1, 'title' => $title, 'status' => 'Planned']);
    }

    private function quorumOf(array $meeting): array
    {
        $quorum = CommitteeRules::quorum($this->repo->attendance((int)$meeting['id']), (int)$meeting['quorum_percent']);
        if (!$quorum['met']) throw new DocumentValidationException([['error_quorum', ['present' => $quorum['present'], 'required' => $quorum['required']]]]);
        return $quorum;
    }

    private function saveVote(int $meeting, int $item, int $row, string $vote, bool $own): void
    {
        $known = $this->repo->votes($meeting)[$item][$row] ?? null;
        if ($known !== null && $known['own'] && !$own) return;
        $values = ['vote' => $vote, 'own' => (int)$own, 'recorded_by_user_id' => $this->userId, 'recorded_by_name' => $this->userName, 'voted_at' => $this->requirements->now()];
        if ($known !== null) $this->repo->update('committee_votes', (int)$known['id'], $values);
        else $this->repo->insert('committee_votes', $values + ['recommendation_id' => $item, 'attendance_id' => $row]);
    }

    private function putSignature(array $meeting, array $row): void
    {
        if (!hash_equals((string)$meeting['minutes_sha256'], $this->fingerprint((int)$meeting['id']))) throw new DocumentValidationException([['error_stale_action']]);
        $this->repo->update('committee_meeting_attendance', (int)$row['id'], ['signature_name' => $row['member_name'], 'signed_at' => $this->requirements->now(), 'signed_sha256' => $meeting['minutes_sha256']]);
    }

    /** A signature needs the password again, so that an open browser is not enough. */
    private function confirmPassword(string $password): void
    {
        $tries = array_filter((array)($_SESSION['signature_tries'] ?? []), static fn(mixed $at): bool => is_int($at) && $at > time() - self::PASSWORD_WAIT);
        if (count($tries) >= self::PASSWORD_TRIES) throw new DocumentValidationException([['error_password_wait']]);
        if ($password === '' || !password_verify($password, $this->repo->passwordHash($this->userId))) {
            $_SESSION['signature_tries'] = [...$tries, time()];
            $this->audit('signature_refused', 'user', $this->userId);
            throw new DocumentValidationException([['error_password']]);
        }
        unset($_SESSION['signature_tries']);
    }

    private function itemOf(int $meeting, int $item, array $voteStates): int
    {
        foreach ($this->repo->items($meeting) as $row) {
            if ((int)$row['id'] !== $item) continue;
            if (!in_array($row['vote_state'], $voteStates, true)) throw new DocumentValidationException([['error_vote_state']]);
            return $item;
        }
        throw new RuntimeException('No such decision.', 404);
    }

    private function lock(int $id, array $states): array
    {
        $meeting = $this->repo->lockMeeting($id) ?? throw new RuntimeException('No such meeting.', 404);
        if (!in_array($meeting['status'], $states, true)) throw new DocumentValidationException([['error_meeting_state']]);
        return $meeting;
    }

    private function onMeeting(int $id, array $states, string $event, callable $work): void
    {
        $this->require($this->meeting($id)['may_run']);
        $this->transaction(fn() => $work($this->lock($id, $states)));
        $this->audit($event, 'committee_meeting', $id);
    }

    private function onItem(int $id, array $states, string $event, callable $allowed, array $file, callable $work): void
    {
        $this->require($allowed($this->item($id)) || $event === 'verified' || $event === 'returned');
        $this->guarded(function () use ($id, $states, $allowed, $file, $work): void {
            $stored = $this->upload($file);
            $this->transaction(function () use ($id, $states, $allowed, $stored, $work): void {
                $item = $this->repo->item($id, true) ?? throw new RuntimeException('No such decision.', 404);
                $item = $this->withRights($item, (int)$item['committee_id']);
                if (!in_array($item['state'], $states, true)) throw new DocumentValidationException([['error_item_state']]);
                $this->require($allowed($item));
                $work($item, $stored);
            });
        });
        $this->audit($event, 'committee_recommendation', $id);
    }

    private function log(int $item, string $kind, string $note = '', ?array $file = null): void
    {
        $this->repo->insert('committee_recommendation_updates', ['recommendation_id' => $item, 'kind' => $kind, 'note' => $note !== '' ? $note : null, 'file_name' => $file['name'] ?? null, 'file_path' => $file['key'] ?? null, 'user_id' => $this->userId, 'user_name' => $this->userName]);
        $this->repo->update('committee_recommendations', $item, ['last_event' => $kind]);
    }

    /** Runs the work in one transaction, together with the link to the requirement it proves when there is one. */
    private function proven(array $committee, ?array $cycle, ?string $paper, string $title, callable $files, callable $save): void
    {
        $row = $paper !== null ? $this->provenBy($committee, $cycle, $paper) : null;
        if ($row === null) {
            $this->transaction(static function () use ($paper, $files, $save): void {
                if ($paper !== null) $files();
                $save(null);
            });
            return;
        }
        $this->link($row, (int)$committee['program_specification_id'], $cycle, function () use ($row, $cycle, $title, $files, $save): int {
            $evidence = $this->evidence($row, $cycle, $title, $files());
            $save($evidence);
            return $evidence;
        }, true);
    }

    private function link(array $row, int $program, ?array $cycle, callable $evidence, bool $arranged): void
    {
        (new RequirementService($this->pdo, $this->requirements, $this->role, $this->userId, $this->userName))->linkMade($row, $program, $cycle, $evidence, 'committee_paper_linked', $arranged);
    }

    /** @param list<array{0:string,1:string}> $files name and stored file. The evidence gets copies, so neither record depends on the other. */
    private function evidence(array $row, ?array $cycle, string $title, array $files): int
    {
        $evidence = $this->requirements->insert('evidence_items', ['substandard_id' => (int)$row['substandard_id'], 'title' => mb_substr($title, 0, 255), 'standard_name' => $row['standard_code'], 'substandard_code' => $row['substandard_code'], 'evidence_type' => 'Document', 'responsible_person' => mb_substr($this->userName, 0, 150), 'status' => 'Uploaded', 'academic_year' => $cycle['label'] ?? null]);
        foreach ($files as [$name, $key]) {
            $this->made[] = $copy = UploadedDocument::copy($key, 'uploads');
            $this->requirements->insert('evidence_files', ['evidence_id' => $evidence, 'file_name' => $name, 'file_path' => $copy]);
        }
        return $evidence;
    }

    private function upload(array $file): ?array
    {
        try {
            $stored = UploadedDocument::store($file, 'committees', RequirementService::FILE_TYPES);
        } catch (RuntimeException) {
            throw new DocumentValidationException([['error_evidence_file']]);
        }
        if ($stored !== null) $this->made[] = $stored['key'];
        return $stored;
    }

    private function guarded(callable $work): void
    {
        $this->made = [];
        try {
            $work();
        } catch (Throwable $error) {
            foreach ($this->made as $key) UploadedDocument::remove($key);
            throw $error;
        }
    }

    private function note(string $note, int $length = 900): string
    {
        $note = trim($note);
        if ($note === '') $this->check([['error_note_required']]);
        if (mb_strlen($note) > $length) $this->check([['error_long_text']]);
        return $note;
    }

    private function check(array $problems): void
    {
        if ($problems) throw new DocumentValidationException($problems);
    }

    private function require(bool $allowed): void
    {
        if (!$allowed) throw new RuntimeException('Forbidden', 403);
    }

    private function audit(string $event, string $entity, int $id, array $metadata = []): void
    {
        AuditLogger::record($this->pdo, 'committee_' . $event, 'allowed', 'Committees', $metadata, $entity, $id);
    }

    private function transaction(callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
