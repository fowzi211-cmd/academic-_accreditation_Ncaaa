<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\AcademicYear\AcademicYearRules;
use QualitySystem\Domain\DailyWork\DailyWork;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Repositories\AnnualCycleRepository;
use QualitySystem\Repositories\DailyWorkRepository;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Security\PermissionMatrix;

/** Collects what one person has to do now. Everything is read live, so finished work disappears by itself. */
final class DailyWorkService
{
    private const CACHE_SECONDS = 120;

    private readonly DailyWorkRepository $repo;
    private readonly RequirementRepository $requirements;
    private ?array $boards = null;
    private ?array $improvements = null;
    private ?CommitteeService $committees = null;

    public function __construct(private readonly PDO $pdo, private readonly string $role, private readonly int $userId, private readonly string $language)
    {
        $this->repo = new DailyWorkRepository($pdo);
        $this->requirements = new RequirementRepository($pdo);
    }

    /** @return array{sections:array<string,list<array>>, later:int, urgent:int} */
    public function mine(): array
    {
        $work = $this->collect();
        $_SESSION['daily_work'] = ['user' => $this->userId, 'at' => time(), 'urgent' => $work['urgent']];
        return $work;
    }

    /** The same work without touching the session, for messages sent while nobody is signed in. */
    public function collect(?string $today = null): array
    {
        return DailyWork::arrange([...$this->requirementItems(), ...$this->taskItems(), ...$this->documentItems(), ...$this->manualItems(), ...$this->activityItems(), ...$this->improvementItems(), ...$this->committees()->waiting()], $today ?? date('Y-m-d'));
    }

    /** Number for the menu, kept briefly so that opening pages stays fast. */
    public function urgentCount(): int
    {
        $saved = $_SESSION['daily_work'] ?? null;
        if (is_array($saved) && $saved['user'] === $this->userId && time() - $saved['at'] < self::CACHE_SECONDS) return $saved['urgent'];
        return $this->mine()['urgent'];
    }

    /**
     * For planners: open work per person in their programs, most overdue first.
     * @return array{people:list<array>, unassigned:list<array>, unready:list<string>}
     */
    public function team(?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $people = $unassigned = $unready = [];
        $add = static function (int $id, ?string $name, ?string $section, bool $awaiting) use (&$people): void {
            $people[$id] ??= ['id' => $id, 'name' => (string)$name, 'late' => 0, 'soon' => 0, 'awaiting' => 0];
            if ($awaiting) $people[$id]['awaiting']++;
            elseif ($section === 'late') $people[$id]['late']++;
            elseif ($section !== null) $people[$id]['soon']++;
        };
        foreach ($this->boards() as $board) {
            if ($board['rows'] === []) {
                $unready[] = $board['name'];
                continue;
            }
            $missing = 0;
            foreach ($board['rows'] as $row) {
                if (in_array($row['state'], RequirementRules::CLOSED, true)) continue;
                if ($row['owner_name'] === null) $missing++;
                else $add($row['owner_id'], $row['owner_name'], DailyWork::section($row['due'], $today), $row['state'] === 'awaiting');
            }
            if ($missing) $unassigned[] = ['kind' => 'requirements', 'count' => $missing, 'name' => $board['name'], 'link' => '/requirements' . $board['query'] . '&state=unassigned'];
        }
        $free = 0;
        foreach ($this->repo->teamTasks($this->role, $this->userId) as $task) {
            if ($task['assigned_user_id'] === null) $free++;
            else $add((int)$task['assigned_user_id'], $task['full_name'], DailyWork::section($task['due_date'], $today), false);
        }
        if ($free) $unassigned[] = ['kind' => 'tasks', 'count' => $free, 'name' => '', 'link' => '/tasks'];
        $free = 0;
        foreach ($this->improvements() as $action) {
            if ($action['owner_name'] === null) $free++;
            else $add((int)$action['owner_user_id'], $action['owner_name'], DailyWork::section($action['due_date'], $today), $action['state'] === 'Done');
        }
        if ($free) $unassigned[] = ['kind' => 'improvements', 'count' => $free, 'name' => '', 'link' => '/annual-cycle'];
        $free = 0;
        foreach ($this->committees()->followed() as $item) {
            if ($item['owner_name'] === null) $free++;
            else $add((int)$item['responsible_user_id'], $item['owner_name'], DailyWork::section($item['target_date'], $today), $item['state'] === 'Done');
        }
        if ($free) $unassigned[] = ['kind' => 'recommendations', 'count' => $free, 'name' => '', 'link' => '/committees/items?state=unassigned'];
        // Older versions of a program may stay without a year; only report it when no program is ready.
        if (count($unready) < count($this->boards())) $unready = [];
        $people = array_values(array_filter($people, static fn(array $p): bool => $p['late'] + $p['soon'] + $p['awaiting'] > 0));
        usort($people, static fn(array $a, array $b): int => [$b['late'], $b['soon'], $a['name']] <=> [$a['late'], $a['soon'], $b['name']]);
        return ['people' => $people, 'unassigned' => $unassigned, 'unready' => $unready];
    }

    /** Whether planners still have to add an academic year. Programs are taken together, since older versions stay without new years. */
    public function yearGap(?string $today = null): ?string
    {
        return $this->boards() === [] ? null : AcademicYearRules::gap(array_merge(...array_column($this->boards(), 'years')), $today ?? date('Y-m-d'));
    }

    /** Current-year requirements of each program in reach. Programs without a year come back empty. */
    private function boards(): array
    {
        if ($this->boards !== null) return $this->boards;
        $this->boards = [];
        foreach ($this->requirements->programs($this->role, $this->userId) as $program) {
            $id = (int)$program['id'];
            $years = $this->requirements->cycles($id);
            $cycle = DailyWork::currentCycle($years, date('Y-m-d'));
            $this->boards[] = ['years' => $years, 'name' => trim($program['program_name'] . ' ' . $program['program_code'] . ' ' . $program['specification_version']), 'query' => $cycle !== null ? "?program=$id&cycle=" . (int)$cycle['id'] : "?program=$id", 'rows' => $cycle !== null ? $this->requirements->board($id, $cycle) : []];
        }
        return $this->boards;
    }

    private function requirementItems(): array
    {
        $items = [];
        $reviews = PermissionMatrix::allows($this->role, 'requirements', 'review');
        foreach ($this->boards() as $board) {
            foreach ($board['rows'] as $row) {
                $title = RequirementGapReport::title($row, $this->language);
                $link = '/requirements/' . (int)$row['id'] . $board['query'];
                if ($row['state'] === 'awaiting') {
                    // Someone else has to check it, so the owner has nothing to do meanwhile.
                    $own = RequirementService::isOwnProof($this->userId, $row);
                    if ($reviews && !$own) $items[] = self::item('requirement_review', $title, $row['substandard_code'], $link, null, true);
                } elseif ($row['owner_id'] === $this->userId && !in_array($row['state'], RequirementRules::CLOSED, true)) {
                    $items[] = self::item($row['state'] === 'returned' ? 'requirement_returned' : 'requirement', $title, $row['substandard_code'], $link, $row['due'], $row['state'] === 'returned');
                }
            }
        }
        return $items;
    }

    private function taskItems(): array
    {
        $items = [];
        $edit = PermissionMatrix::allows($this->role, 'tasks', 'update');
        foreach ($this->repo->myTasks($this->userId) as $task) $items[] = self::item('task', $task['task_title'], '', $edit ? '/tasks/' . (int)$task['id'] . '/edit' : '/my_tasks.php', $task['due_date'], false);
        return $items;
    }

    private function documentItems(): array
    {
        $items = [];
        $may = fn(string $action): bool => PermissionMatrix::allows($this->role, 'governed_documents', $action);
        $authors = $may('review') ? $this->repo->versionAuthors() : [];
        foreach ((new GovernedDocumentRepository($this->pdo))->all($this->role, $this->userId) as $document) {
            if ($document['status'] !== 'Active') continue;
            $owner = (int)$document['owner_user_id'] === $this->userId;
            $kind = match ($document['open_status']) {
                'Draft' => $owner && GovernedDocumentService::canChange($this->role, $document) ? 'document_draft' : null,
                'In Review' => $may('review') && !in_array($this->userId, $authors[(int)$document['open_id']] ?? [], true) ? 'document_review' : null,
                'Ready for Committee' => $may('approve') ? 'document_approve' : null,
                'Approved' => $may('approve') ? 'document_publish' : null,
                default => null,
            };
            $link = '/documents/' . (int)$document['id'];
            if ($kind !== null) $items[] = self::item($kind, $document['open_title'], $document['doc_code'], $link, null, true);
            // Once a new version is being prepared, the review is already under way.
            if ($owner && $document['open_id'] === null && $document['next_review_date'] !== null) $items[] = self::item('document_due', $document['published_title'], $document['doc_code'], $link, $document['next_review_date'], false);
        }
        return $items;
    }

    private function manualItems(): array
    {
        if (!PermissionMatrix::allows($this->role, 'program_manuals', 'update')) return [];
        $items = [];
        $approve = PermissionMatrix::allows($this->role, 'program_manuals', 'approve');
        foreach ($this->repo->manuals($this->role, $this->userId) as $manual) {
            $link = '/program-manuals/' . (int)$manual['id'];
            if ($approve && $manual['reconciliation_status'] === 'Pending Approval' && (int)$manual['reconciliation_submitted_by'] !== $this->userId) $items[] = self::item('manual_approve', $manual['title'], '', $link, null, true);
            if ($manual['status'] === 'Approved' && $manual['next_review_date'] !== null) $items[] = self::item('manual_due', $manual['title'], '', $link, $manual['next_review_date'], false);
        }
        return $items;
    }

    private function activityItems(): array
    {
        $items = [];
        $waiting = (new ActivityService($this->pdo, $this->role, $this->userId, ''))->waiting();
        foreach (['decide' => 'activity_decide', 'returned' => 'activity_returned'] as $list => $kind) {
            foreach ($waiting[$list] as $activity) $items[] = self::item($kind, $activity['title'], (string)$activity['substandard_code'], '/activities/' . (int)$activity['id'], null, true);
        }
        return $items;
    }

    private function improvementItems(): array
    {
        $items = [];
        $service = new AnnualCycleService($this->pdo, $this->role, $this->userId, '');
        foreach ($this->improvements() as $action) {
            $link = '/annual-cycle/actions/' . (int)$action['id'];
            if ($action['state'] === 'Done') {
                if ($service->mayVerify($action)) $items[] = self::item('improvement_verify', $action['title'], (string)$action['substandard_code'], $link, null, true);
            } elseif ($service->isOwner($action)) {
                $returned = $action['last_event'] === 'returned';
                $items[] = self::item($returned ? 'improvement_returned' : 'improvement', $action['title'], (string)$action['substandard_code'], $link, $action['due_date'], $returned);
            }
        }
        return $items;
    }

    private function committees(): CommitteeService
    {
        return $this->committees ??= new CommitteeService($this->pdo, $this->role, $this->userId, '');
    }

    private function improvements(): array
    {
        return $this->improvements ??= (new AnnualCycleRepository($this->pdo))->unfinished(array_map('intval', array_column($this->requirements->programs($this->role, $this->userId), 'id')));
    }

    private static function item(string $kind, ?string $title, string $code, ?string $link, ?string $due, bool $waiting): array
    {
        return ['kind' => $kind, 'title' => (string)$title, 'code' => $code, 'link' => $link, 'due' => $due, 'waiting' => $waiting];
    }
}
