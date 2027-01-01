<?php

declare(strict_types=1);

namespace QualitySystem\Repositories;

use PDO;

final class CommitteeRepository
{
    private const ITEM = "SELECT r.*, c.committee_name, c.program_specification_id, m.meeting_title, m.meeting_no, m.meeting_date, m.status meeting_status, u.full_name owner_name, g.title agenda_title,
            (SELECT COUNT(*) FROM committee_votes v WHERE v.recommendation_id = r.id AND v.vote = 'For') votes_for, (SELECT COUNT(*) FROM committee_votes v WHERE v.recommendation_id = r.id AND v.vote = 'Against') votes_against, (SELECT COUNT(*) FROM committee_votes v WHERE v.recommendation_id = r.id AND v.vote = 'Abstain') votes_abstain
        FROM committee_recommendations r JOIN committees c ON c.id = r.committee_id LEFT JOIN committee_meetings m ON m.id = r.meeting_id LEFT JOIN users u ON u.id = r.responsible_user_id LEFT JOIN committee_meeting_agenda_items g ON g.id = r.agenda_item_id";
    private const MEETING = 'SELECT m.*, c.committee_name, c.committee_kind, c.program_specification_id, c.quorum_percent, c.vote_rule, c.status committee_status FROM committee_meetings m JOIN committees c ON c.id = m.committee_id';

    public function __construct(private readonly PDO $pdo) {}

    /** Every committee with its program and figures. Who may see which is decided by the service. */
    public function committees(): array
    {
        return $this->rows("SELECT c.*, p.program_name, p.program_code, (SELECT COUNT(*) FROM committee_members x WHERE x.committee_id = c.id AND x.status = 'Active') member_count,
                (SELECT MAX(m.meeting_date) FROM committee_meetings m WHERE m.committee_id = c.id AND m.status IN ('Held', 'Minutes Review', 'Closed')) last_meeting,
                (SELECT COUNT(*) FROM committee_recommendations r WHERE r.committee_id = c.id AND r.state IN ('Authority', 'Open', 'Done')) open_items
            FROM committees c LEFT JOIN program_specifications p ON p.id = c.program_specification_id ORDER BY c.status = 'Active' DESC, c.committee_name, c.id");
    }

    /** @return array<int,string> committee => role of this person among its active members */
    public function memberships(int $user): array
    {
        return array_column($this->rows("SELECT committee_id, member_role FROM committee_members WHERE user_id = :user AND status = 'Active'", [':user' => $user]), 'member_role', 'committee_id');
    }

    /** Someone whose account was stopped counts as having none: they can no longer vote, sign or approve here. */
    public function members(int $committee, bool $active = false): array
    {
        return $this->rows('SELECT x.*, u.id user_id FROM committee_members x LEFT JOIN users u ON u.id = x.user_id AND u.status = \'Active\' WHERE x.committee_id = :id' . ($active ? " AND x.status = 'Active'" : '') . " ORDER BY x.status = 'Active' DESC, FIELD(x.member_role, 'Chair', 'Deputy', 'Secretary', 'Member'), x.member_name, x.id", [':id' => $committee]);
    }

    public function duties(int $committee): array
    {
        return $this->rows('SELECT d.*, b.substandard_code FROM committee_duties d LEFT JOIN substandards b ON b.id = d.substandard_id WHERE d.committee_id = :id ORDER BY d.sort_order, d.id', [':id' => $committee]);
    }

    public function formations(int $committee): array
    {
        return $this->rows('SELECT * FROM committee_formations WHERE committee_id = :id ORDER BY COALESCE(decision_date, created_at) DESC, id DESC', [':id' => $committee]);
    }

    /** Committees whose newest formation ends by a date. */
    public function ending(string $by): array
    {
        return $this->rows("SELECT c.id, c.committee_name, MAX(f.ends_on) ends_on FROM committees c JOIN committee_formations f ON f.committee_id = c.id WHERE c.status = 'Active' GROUP BY c.id, c.committee_name HAVING ends_on <= :by", [':by' => $by]);
    }

    public function meetings(int $committee): array
    {
        return $this->rows("SELECT m.*, (SELECT COUNT(*) FROM committee_meeting_attendance a WHERE a.meeting_id = m.id AND a.attendance_status IN ('Present', 'Online')) present_count, (SELECT COUNT(*) FROM committee_recommendations r WHERE r.meeting_id = m.id) item_count FROM committee_meetings m WHERE m.committee_id = :id ORDER BY m.meeting_date DESC, m.id DESC", [':id' => $committee]);
    }

    public function meeting(int $id): ?array
    {
        return $this->rows(self::MEETING . ' WHERE m.id = :id', [':id' => $id])[0] ?? null;
    }

    /** Locks the meeting until the end of the transaction, then reads it fresh. */
    public function lockMeeting(int $id): ?array
    {
        $this->rows('SELECT id FROM committee_meetings WHERE id = :id FOR UPDATE', [':id' => $id]);
        return $this->meeting($id);
    }

    /** Meetings that still need something from somebody. */
    public function unfinishedMeetings(): array
    {
        return $this->rows(self::MEETING . " WHERE m.status IN ('Scheduled', 'Held', 'Minutes Review') AND c.status = 'Active'", []);
    }

    public function attendance(int $meeting): array
    {
        return $this->rows("SELECT a.*, u.id user_id, x.member_position FROM committee_meeting_attendance a LEFT JOIN committee_members x ON x.id = a.member_id LEFT JOIN users u ON u.id = x.user_id AND u.status = 'Active' WHERE a.meeting_id = :id ORDER BY FIELD(a.member_role, 'Chair', 'Deputy', 'Secretary', 'Member'), a.member_name, a.id", [':id' => $meeting]);
    }

    public function agenda(int $meeting): array
    {
        return $this->rows('SELECT * FROM committee_meeting_agenda_items WHERE meeting_id = :id ORDER BY item_no', [':id' => $meeting]);
    }

    /** Topics put off in the last approved meeting, to be offered for the next one. */
    public function deferred(int $committee): array
    {
        return array_column($this->rows("SELECT g.title FROM committee_meeting_agenda_items g WHERE g.status = 'Deferred' AND g.meeting_id = (SELECT m.id FROM committee_meetings m WHERE m.committee_id = :id AND m.status = 'Closed' ORDER BY m.meeting_date DESC, m.id DESC LIMIT 1) ORDER BY g.item_no", [':id' => $committee]), 'title');
    }

    public function nextNumber(int $committee): int
    {
        return (int)$this->rows('SELECT COALESCE(MAX(meeting_no), 0) + 1 n FROM committee_meetings WHERE committee_id = :id', [':id' => $committee])[0]['n'];
    }

    public function items(int $meeting): array
    {
        return $this->rows(self::ITEM . ' WHERE r.meeting_id = :id ORDER BY r.id', [':id' => $meeting]);
    }

    /** Decisions whose minutes are approved, with the unfinished ones first. */
    public function register(array $committees, ?int $owner = null): array
    {
        $in = $committees ? implode(',', array_map('intval', $committees)) : '0';
        return $this->rows(self::ITEM . " WHERE r.state <> 'Draft' AND (r.committee_id IN ($in)" . ($owner !== null ? ' OR r.responsible_user_id = ' . $owner : '') . ") ORDER BY FIELD(r.state, 'Open', 'Done', 'Authority', 'Verified', 'Rejected', 'Cancelled'), COALESCE(r.target_date, '9999-12-31'), r.id DESC", []);
    }

    public function item(int $id, bool $lock = false): ?array
    {
        if ($lock) $this->rows('SELECT id FROM committee_recommendations WHERE id = :id FOR UPDATE', [':id' => $id]);
        return $this->rows(self::ITEM . ' WHERE r.id = :id', [':id' => $id])[0] ?? null;
    }

    public function updates(int $item): array
    {
        return $this->rows('SELECT * FROM committee_recommendation_updates WHERE recommendation_id = :id ORDER BY id DESC', [':id' => $item]);
    }

    /** @return array<int,array<int,array>> item => attendance row => vote */
    public function votes(int $meeting): array
    {
        $votes = [];
        foreach ($this->rows('SELECT v.*, a.member_role, a.member_name FROM committee_votes v JOIN committee_recommendations r ON r.id = v.recommendation_id JOIN committee_meeting_attendance a ON a.id = v.attendance_id WHERE r.meeting_id = :id ORDER BY v.id', [':id' => $meeting]) as $vote) $votes[(int)$vote['recommendation_id']][(int)$vote['attendance_id']] = $vote;
        return $votes;
    }

    public function passwordHash(int $user): string
    {
        return (string)($this->rows('SELECT password_hash FROM users WHERE id = :id', [':id' => $user])[0]['password_hash'] ?? '');
    }

    /** Table and column names come from the service, never from the request. */
    public function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $this->run("INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $values);
        return (int)$this->pdo->lastInsertId();
    }

    public function update(string $table, int $id, array $values): void
    {
        $set = implode(', ', array_map(static fn(string $column): string => "$column = :$column", array_keys($values)));
        $this->run("UPDATE $table SET $set WHERE id = :row_id", $values + ['row_id' => $id]);
    }

    public function delete(string $table, string $column, int $id): void
    {
        $this->run("DELETE FROM $table WHERE $column = :id", [':id' => $id]);
    }

    private function rows(string $sql, array $values = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function run(string $sql, array $values): void
    {
        $this->pdo->prepare($sql)->execute($values);
    }
}
