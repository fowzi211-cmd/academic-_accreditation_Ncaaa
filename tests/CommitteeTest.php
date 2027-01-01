<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Committee\CommitteeRules;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\CommitteePapers;
use QualitySystem\Support\Translator;

final class CommitteeTest extends TestCase
{
    /** @param list<string> $states */
    private static function attendance(array $states, array $roles = []): array
    {
        $rows = [];
        foreach ($states as $i => $state) $rows[] = ['id' => $i + 1, 'attendance_status' => $state, 'member_role' => $roles[$i] ?? 'Member', 'user_id' => $i + 10, 'member_name' => "M$i", 'signed_at' => null];
        return $rows;
    }

    private static function votes(string $letters, ?string $chair = null): array
    {
        $votes = array_map(static fn(string $l): array => ['vote' => ['F' => 'For', 'A' => 'Against', 'X' => 'Abstain'][$l], 'member_role' => 'Member'], $letters === '' ? [] : str_split($letters));
        if ($chair !== null) $votes[] = ['vote' => $chair, 'member_role' => 'Chair'];
        return $votes;
    }

    public function testQuorumNeedsMoreThanTheShareAndCountsOnlinePresence(): void
    {
        self::assertSame(['members' => 6, 'required' => 4, 'present' => 3, 'met' => false], CommitteeRules::quorum(self::attendance(['Present', 'Present', 'Online', 'Excused', 'Absent', 'Invited']), 50));
        self::assertTrue(CommitteeRules::quorum(self::attendance(['Present', 'Present', 'Online', 'Online', 'Absent', 'Absent']), 50)['met']);
        self::assertFalse(CommitteeRules::quorum([], 50)['met']);
    }

    #[DataProvider('ballots')]
    public function testVoteResult(string $letters, ?string $chair, int $present, string $rule, bool $adopted, bool $casting): void
    {
        $result = CommitteeRules::result(self::votes($letters, $chair), $present, $rule);
        self::assertSame([$adopted, $casting], [$result['adopted'], $result['casting']]);
        self::assertSame($present, $result['For'] + $result['Against'] + $result['Abstain'] + $result['silent']);
    }

    public static function ballots(): array
    {
        return [
            'majority of those present' => ['FFF', null, 5, 'present', true, false],
            'silence counts as not agreeing' => ['FF', null, 5, 'present', false, false],
            'of votes cast only' => ['FFAXX', null, 5, 'cast', true, false],
            'tie without the chair fails' => ['FFAA', null, 4, 'present', false, false],
            'tie, chair in favour' => ['FAA', 'For', 4, 'present', true, true],
            'tie, chair against' => ['FFA', 'Against', 4, 'present', false, true],
            'tie, chair abstains' => ['FFA', 'Abstain', 4, 'present', false, false],
            'nobody in favour' => ['XX', 'Abstain', 3, 'cast', false, false],
        ];
    }

    public function testApproverIsThePresentChairThenTheDeputy(): void
    {
        $roles = ['Chair', 'Deputy', 'Secretary'];
        self::assertSame(1, CommitteeRules::approver(self::attendance(['Present', 'Present', 'Present'], $roles))['id']);
        self::assertSame(2, CommitteeRules::approver(self::attendance(['Absent', 'Online', 'Present'], $roles))['id']);
        self::assertNull(CommitteeRules::approver(self::attendance(['Absent', 'Excused', 'Present'], $roles)));
        $paper = self::attendance(['Present', 'Absent'], $roles);
        $paper[0]['user_id'] = null;
        self::assertNull(CommitteeRules::approver($paper));
    }

    public function testAnyChangeGivesAnotherFingerprint(): void
    {
        $meeting = ['id' => 1, 'meeting_title' => 'T', 'meeting_date' => '2026-12-01'];
        $people = self::attendance(['Present']);
        $agenda = [['item_no' => 1, 'title' => 'A', 'status' => 'Discussed', 'decision_summary' => 'x']];
        $items = [['id' => 1, 'item_kind' => 'Decision', 'recommendation_text' => 'r', 'vote_state' => 'Adopted', 'votes_for' => 1]];
        $base = CommitteeRules::fingerprint($meeting, $people, $agenda, $items);
        self::assertSame($base, CommitteeRules::fingerprint($meeting + ['status' => 'Closed'], $people, $agenda, $items));
        self::assertNotSame($base, CommitteeRules::fingerprint(['guests' => 'G'] + $meeting, $people, $agenda, $items));
        self::assertNotSame($base, CommitteeRules::fingerprint($meeting, self::attendance(['Online']), $agenda, $items));
        self::assertNotSame($base, CommitteeRules::fingerprint($meeting, $people, [['decision_summary' => 'y'] + $agenda[0]], $items));
        self::assertNotSame($base, CommitteeRules::fingerprint($meeting, $people, $agenda, [['votes_for' => 2] + $items[0]]));
    }

    public function testMinutesWaitForQuorumAgendaAndVotes(): void
    {
        $problems = CommitteeRules::missing(['present' => 1, 'required' => 2, 'met' => false], [['status' => 'Planned'], ['status' => 'Deferred']], [['vote_state' => 'Open'], ['vote_state' => 'None'], ['vote_state' => 'Adopted']]);
        self::assertSame([['error_quorum', ['present' => 1, 'required' => 2]], ['error_agenda_open', ['count' => 1]], ['error_votes_open', ['count' => 2]]], $problems);
        self::assertSame('Rejected', CommitteeRules::afterApproval('Not adopted', 'Decision'));
        self::assertSame('Authority', CommitteeRules::afterApproval('Adopted', 'Recommendation'));
        self::assertSame('Open', CommitteeRules::afterApproval('Adopted', 'Decision'));
    }

    public function testInputIsChecked(): void
    {
        [, $problems] = CommitteeRules::readCommittee(['committee_name' => 'C', 'committee_kind' => 'quality', 'program_specification_id' => '9', 'quorum_percent' => '40'], [7], false);
        self::assertSame([['error_committee_program'], ['error_quorum_percent']], $problems);
        self::assertContains(['error_committee_program'], CommitteeRules::readCommittee(['committee_name' => 'C', 'committee_kind' => 'quality'], [7], false)[1]);
        [, $agenda, $problems] = CommitteeRules::readMeeting(['meeting_title' => 'M', 'meeting_date' => '2026-02-30', 'meeting_time' => '25:00', 'agenda' => " a \r\n\r\nb"]);
        self::assertSame(['a', 'b'], $agenda);
        self::assertSame([['error_date'], ['error_time']], $problems);
        self::assertSame([['error_owner_and_date'], ['error_authority']], CommitteeRules::readItem(['item_kind' => 'Recommendation', 'recommendation_text' => 'x', 'responsible_user_id' => '3'], [3], [])[1]);
        self::assertSame([], CommitteeRules::readItem(['item_kind' => 'Decision', 'recommendation_text' => 'x'], [3], [])[1]);
    }

    public function testProofPointsToTheCatalogue(): void
    {
        $known = array_column(RequirementCatalogue::requirements(), 'catalogue_key');
        foreach (CommitteeRules::PROOF as $kind => $papers) {
            self::assertContains($kind, CommitteeRules::KINDS);
            foreach ($papers as $key) self::assertContains($key, $known);
        }
    }

    public function testEveryCodeHasText(): void
    {
        $states = ['None', 'Open', 'Adopted', 'Not adopted'];
        $keys = ['kind' => CommitteeRules::KINDS, 'role' => CommitteeRules::ROLES, 'mode' => CommitteeRules::MODES, 'attend' => [...CommitteeRules::ATTENDANCE, 'Invited'], 'vote' => CommitteeRules::VOTES, 'voterule' => CommitteeRules::VOTE_RULES, 'votestate' => $states, 'itemkind' => CommitteeRules::KINDS_OF_ITEM, 'agenda' => [...CommitteeRules::AGENDA_STATES, 'Planned'],
            'itemstate' => ['Draft', 'Authority', 'Open', 'Done', ...CommitteeRules::SETTLED], 'meetstate' => ['Scheduled', 'Held', 'Minutes Review', 'Closed', 'Cancelled'], 'itemlog' => ['created', 'authority', 'rejected', 'assigned', 'progress', 'done', 'returned', 'verified', 'cancelled'],
            'todo' => ['committee_meeting', 'committee_minutes', 'committee_minutes_returned', 'committee_vote', 'committee_sign', 'committee_approve', 'committee_authority', 'committee_verify', 'committee_renew', 'recommendation', 'recommendation_returned'], 'unassigned' => ['recommendations']];
        $files = [...(array)glob(dirname(__DIR__) . '/templates/committees/*.php'), ...array_map(static fn(string $f): string => dirname(__DIR__) . "/app/$f.php", ['Services/CommitteeService', 'Services/CommitteePapers', 'Controllers/CommitteeController', 'Domain/Committee/CommitteeRules'])];
        $used = [];
        foreach ($files as $file) {
            preg_match_all("/(?:\\\$t|->get)\('([a-z_]+[a-z])'|'(error_[a-z_]+)'/", (string)file_get_contents($file), $found);
            $used = [...$used, ...array_filter([...$found[1], ...$found[2]])];
        }
        self::assertGreaterThan(150, count(array_unique($used)));
        foreach (['ar', 'en'] as $language) {
            $tr = new Translator($language);
            foreach ($keys as $prefix => $codes) foreach ($codes as $code) self::assertNotSame("{$prefix}_$code", $tr->get("{$prefix}_$code"), $language);
            foreach (array_unique($used) as $key) self::assertNotSame($key, $tr->get($key), $language);
        }
    }

    public function testWhoMayPlan(): void
    {
        foreach (['Admin', 'Quality Coordinator', 'Program Leader'] as $role) self::assertTrue(PermissionMatrix::allows($role, 'committees', 'plan'));
        foreach (['Faculty', 'Reviewer'] as $role) self::assertFalse(PermissionMatrix::allows($role, 'committees', 'plan'));
        self::assertTrue(PermissionMatrix::allows('Faculty', 'committees', 'view'));
        self::assertFalse(PermissionMatrix::allows('Faculty', 'committees', 'view_all'));
    }

    public function testMinutesShowQuorumVotesAndSignatures(): void
    {
        $meeting = ['id' => 4, 'meeting_no' => 2, 'committee_name' => 'Board <1>', 'meeting_title' => 'M', 'meeting_date' => '2026-12-01', 'meeting_time' => null, 'meeting_mode' => 'Online', 'location' => null, 'quorum_percent' => 50, 'vote_rule' => 'present', 'guests' => null, 'status' => 'Closed', 'approved_by_name' => 'M0', 'approved_at' => '2026-12-02 10:00:00', 'minutes_summary' => null, 'minutes_sha256' => str_repeat('a', 64)];
        $people = self::attendance(['Present', 'Online', 'Absent'], ['Chair']);
        $people[0]['signed_at'] = '2026-12-02 10:00:00';
        $items = [['id' => 1, 'item_kind' => 'Decision', 'recommendation_text' => 'Do it', 'authority_name' => null, 'vote_state' => 'Adopted', 'owner_name' => 'M1', 'target_date' => '2027-01-01']];
        $bytes = (new CommitteePapers(new Translator('en'), ['institution_name' => 'U']))->minutes($meeting, $people, [['item_no' => 1, 'title' => 'A', 'status' => 'Discussed', 'decision_summary' => 'Talked']], $items, [1 => [1 => ['vote' => 'For', 'member_role' => 'Chair'], 2 => ['vote' => 'For', 'member_role' => 'Member']]]);
        $file = (string)tempnam(sys_get_temp_dir(), 'cmt');
        file_put_contents($file, $bytes);
        $zip = new ZipArchive();
        $zip->open($file);
        $text = strip_tags((string)$zip->getFromName('word/document.xml'));
        $zip->close();
        unlink($file);
        self::assertDoesNotMatchRegularExpression('/\{[a-zA-Z]+\}/', $text);
        foreach (['Board &lt;1&gt;', '2 of 3 present, 2 required', 'Quorum met', 'For 2', 'Signed electronically 2026-12-02 10:00', 'Approved by M0', 'aaaaaaaaaaaaaaaa'] as $expected) self::assertStringContainsString($expected, $text);
    }

    public function testEveryFormCarriesTheToken(): void
    {
        foreach ((array)glob(dirname(__DIR__) . '/templates/committees/*.php') as $file) {
            preg_match_all('/<form method="post".{0,220}/s', (string)file_get_contents($file), $forms);
            foreach ($forms[0] as $form) self::assertStringContainsString('csrfField()', $form, basename($file));
        }
    }
}
