<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';
require_once dirname(__DIR__, 2) . '/storage.php';

use PDO;
use QualitySystem\Domain\Committee\CommitteeRules;
use QualitySystem\Domain\DailyWork\DailyWork;
use QualitySystem\Repositories\CommitteeRepository;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Repositories\RequirementRepository;
use QualitySystem\Services\CommitteePapers;
use QualitySystem\Services\CommitteeService;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Support\Translator;
use RuntimeException;

final class CommitteeController
{
    private const HOME = '/committees';

    private readonly CommitteeRepository $repo;
    private readonly RequirementRepository $requirements;
    private readonly CommitteeService $service;
    private readonly CommitteePapers $papers;
    private readonly Translator $t;

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
        $this->t = Translator::fromRequest();
        $this->repo = new CommitteeRepository($pdo);
        $this->requirements = new RequirementRepository($pdo);
        $this->service = new CommitteeService($pdo, (string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['full_name'] ?? ''));
        $this->papers = new CommitteePapers($this->t, $this->requirements->institution());
    }

    public function dispatch(string $path, string $method): void
    {
        if (!$this->service->can('view')) $this->abort(403, 'error_forbidden');
        $post = $method === 'POST';
        $number = '([1-9]\d{0,9})';
        try {
            if ($path === self::HOME) { $this->render('index', ['committees' => $this->service->committees(), 'canPlan' => $this->service->can('plan')]); return; }
            if ($path === self::HOME . '/new') { $this->committeeForm(null, $post); return; }
            if ($path === self::HOME . '/items') { $this->items(); return; }
            if (preg_match("#^/committees/items/$number(?:/([a-z]+))?(?:/$number)?$#D", $path, $match)) { $this->item((int)$match[1], $match[2] ?? '', (int)($match[3] ?? 0), $post); return; }
            if (preg_match("#^/committees/meetings/$number(?:/([a-z-]+))?$#D", $path, $match)) { $this->meeting((int)$match[1], $match[2] ?? '', $post); return; }
            if (preg_match("#^/committees/$number(?:/([a-z-]+))?(?:/$number)?$#D", $path, $match)) { $this->committee((int)$match[1], $match[2] ?? '', (int)($match[3] ?? 0), $post); return; }
            $this->abort(404, 'error_visit_missing');
        } catch (RuntimeException $error) {
            $code = (int)$error->getCode();
            if ($error instanceof DocumentValidationException || !in_array($code, [403, 404], true)) throw $error;
            $this->abort($code, $code === 403 ? 'error_forbidden' : 'error_committee_missing');
        }
    }

    private function committee(int $id, string $action, int $child, bool $post): void
    {
        $committee = $this->service->committee($id);
        $home = self::HOME . "/$id";
        if (!$post) {
            match (true) {
                $action === '' => $this->showCommittee($committee),
                $action === 'edit' => $this->committeeForm($committee, false),
                $action === 'schedule' => $this->meetingForm($committee, null),
                $action === 'charter' => $this->sendWord('committee-charter', $this->papers->charter($committee, $this->repo->members($id, true), $this->repo->duties($id), $this->repo->formations($id)[0] ?? null)),
                $action === 'register' => $this->sendWord('committee-decisions', $this->registerWord($committee, $this->year($committee, $_GET))),
                $action === 'formation' && $child > 0 => $this->sendFormation($id, $child),
                default => $this->abort(404, 'error_visit_missing'),
            };
            return;
        }
        if ($action === 'edit') { $this->committeeForm($committee, true); return; }
        if ($action === 'schedule') { $this->meetingForm($committee, null, true); return; }
        $work = match ($action) {
            'members' => fn() => $this->service->saveMember($committee, $_POST),
            'end-member' => fn() => $this->service->endMember($committee, (int)$this->posted('member_id')),
            'duties' => fn() => $this->service->saveDuties($committee, $_POST),
            'formation' => fn() => $this->service->addFormation($committee, $_POST, $this->file()),
            'archive' => fn() => $this->service->setArchived($committee, $committee['status'] === 'Active'),
            'delete' => fn() => $this->service->deleteCommittee($committee),
            'register' => fn() => $this->service->keepRegister($committee, $this->year($committee, $_POST) ?? $this->abort(422, 'error_no_cycle'), fn(): string => $this->registerWord($committee, $this->year($committee, $_POST))),
            default => $this->abort(404, 'error_visit_missing'),
        };
        $this->attempt($work, $action === 'delete' ? self::HOME : $home . '?saved=' . $action, fn(array $problems) => $this->showCommittee($this->service->committee($id), $problems, $action));
    }

    private function showCommittee(array $committee, array $problems = [], string $failed = ''): void
    {
        $id = (int)$committee['id'];
        $cycles = $this->service->cycles($committee);
        $cycle = DailyWork::currentCycle($cycles, date('Y-m-d'));
        $register = $this->service->register($id);
        $this->render('show', ['committee' => $committee, 'members' => $this->repo->members($id), 'duties' => $this->repo->duties($id), 'formations' => $this->repo->formations($id), 'meetings' => $this->repo->meetings($id), 'items' => array_filter($register, static fn(array $item): bool => !in_array($item['state'], CommitteeRules::SETTLED, true)), 'settled' => count(array_filter($register, static fn(array $item): bool => in_array($item['state'], CommitteeRules::SETTLED, true))),
            'cycles' => $cycles, 'cycle' => $cycle, 'users' => $committee['may_plan'] ? $this->service->users() : [], 'criteria' => $committee['may_plan'] ? $this->requirements->criteria() : [], 'proves' => $committee['may_plan'] ? $this->service->provenBy($committee, $cycle, 'minutes') : null, 'problems' => $problems, 'failed' => $failed, 'input' => $problems ? $_POST : []]);
    }

    private function committeeForm(?array $committee, bool $post): void
    {
        if (!($committee['may_plan'] ?? $this->service->can('plan'))) $this->abort(403, 'error_forbidden');
        $problems = [];
        if ($post) {
            try {
                $this->redirect(self::HOME . '/' . $this->service->saveCommittee($committee !== null ? (int)$committee['id'] : null, $_POST));
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $this->render('form', ['committee' => $committee, 'programs' => $this->service->programs(), 'mayShare' => $this->service->mayShare(), 'input' => $post ? $_POST : ($committee ?? ['quorum_percent' => 50, 'vote_rule' => 'present']), 'problems' => $problems]);
    }

    private function meetingForm(array $committee, ?array $meeting, bool $post = false): void
    {
        if (!$committee['may_run'] || ($meeting !== null && $meeting['status'] !== 'Scheduled')) $this->abort(403, 'error_forbidden');
        $problems = [];
        if ($post) {
            try {
                if ($meeting === null) $id = $this->service->schedule($committee, $_POST);
                else $this->service->changeMeeting($id = (int)$meeting['id'], $_POST);
                $this->redirect(self::HOME . "/meetings/$id?saved=schedule");
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $input = $post ? $_POST : ($meeting ?? []);
        $deferred = 0;
        if (!$post && $meeting === null) {
            $topics = $this->repo->deferred((int)$committee['id']);
            $deferred = count($topics);
            if (array_filter($this->service->register((int)$committee['id']), static fn(array $item): bool => !in_array($item['state'], CommitteeRules::SETTLED, true))) array_unshift($topics, $this->t->get('agenda_follow_up'));
            $number = $this->repo->nextNumber((int)$committee['id']);
            $input = ['meeting_title' => $this->t->get('meeting_number', ['number' => $number]), 'agenda' => implode("\n", $topics)];
        }
        $this->render('meeting_form', ['committee' => $committee, 'meeting' => $meeting, 'input' => $input, 'deferred' => $deferred, 'members' => $this->repo->members((int)$committee['id'], true), 'problems' => $problems]);
    }

    private function meeting(int $id, string $action, bool $post): void
    {
        $meeting = $this->service->meeting($id);
        if (!$post) {
            match ($action) {
                '' => $this->showMeeting($meeting),
                'edit' => $this->meetingForm($this->service->committee((int)$meeting['committee_id']), $meeting),
                'minutes' => $this->sendMinutes($meeting),
                'signed' => $meeting['signed_file_path'] !== null ? $this->sendFile($meeting['signed_file_path'], $meeting['signed_file_name']) : $this->abort(404, 'error_visit_missing'),
                default => $this->abort(404, 'error_visit_missing'),
            };
            return;
        }
        if ($action === 'edit') { $this->meetingForm($this->service->committee((int)$meeting['committee_id']), $meeting, true); return; }
        $item = (int)$this->posted('item_id');
        $work = match ($action) {
            'cancel' => fn() => $this->service->cancelMeeting($id, $this->posted('note')),
            'attendance' => fn() => $this->service->saveAttendance($id, $_POST),
            'minutes' => fn() => $this->service->saveMinutes($id, $_POST),
            'item' => fn() => $this->service->saveItem($id, $_POST),
            'item-delete' => fn() => $this->service->deleteItem($id, $item),
            'vote-open' => fn() => $this->service->openVote($id, $item),
            'vote' => fn() => $this->service->vote($id, $item, $this->posted('vote')),
            'votes' => fn() => $this->service->recordVotes($id, $item, $_POST),
            'consensus' => fn() => $this->service->adoptByConsensus($id, $item),
            'vote-close' => fn() => $this->service->closeVote($id, $item),
            'vote-reset' => fn() => $this->service->resetVote($id, $item),
            'submit' => fn() => $this->service->submitMinutes($id),
            'sign' => fn() => $this->service->sign($id, $this->password()),
            'return' => fn() => $this->service->returnMinutes($id, $this->posted('note')),
            'approve' => fn() => $this->service->approveMinutes($id, $this->password(), $this->file(), fn(array ...$parts): string => $this->papers->minutes(...$parts)),
            'proof' => fn() => $this->service->useAsProof($meeting, (int)$this->posted('requirement_id')),
            default => $this->abort(404, 'error_visit_missing'),
        };
        $anchor = $item > 0 && !in_array($action, ['item', 'item-delete'], true) ? "#item-$item" : (['item' => '#decisions', 'item-delete' => '#decisions', 'minutes' => '#minutes'][$action] ?? '');
        $this->attempt($work, self::HOME . "/meetings/$id?saved=$action$anchor", fn(array $problems) => $this->showMeeting($this->service->meeting($id), $problems, $action));
    }

    private function showMeeting(array $meeting, array $problems = [], string $failed = ''): void
    {
        $id = (int)$meeting['id'];
        $attendance = $this->repo->attendance($id);
        $agenda = $this->repo->agenda($id);
        $items = $this->repo->items($id);
        $quorum = CommitteeRules::quorum($attendance, (int)$meeting['quorum_percent']);
        $input = $problems ? array_diff_key($_POST, ['password' => 1]) : [];
        $this->render('meeting', ['meeting' => $meeting, 'attendance' => $attendance, 'agenda' => $agenda, 'items' => $items, 'votes' => $this->repo->votes($id), 'quorum' => $quorum, 'missing' => CommitteeRules::missing($quorum, $agenda, $items), 'mine' => $this->service->ownRow($attendance), 'approver' => CommitteeRules::approver($attendance),
            'documents' => (new GovernedDocumentRepository($this->pdo))->decidedInMeeting($id, (string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0)), 'users' => $meeting['may_run'] ? $this->service->users() : [], 'choices' => $this->service->proofChoices($meeting), 'userId' => (int)($_SESSION['user_id'] ?? 0), 'problems' => $problems, 'failed' => $failed, 'input' => $input]);
    }

    /** The approved minutes are the kept file, checked against its fingerprint. Before approval they are a draft built now. */
    private function sendMinutes(array $meeting): never
    {
        if ($meeting['minutes_file_path'] !== null) {
            $path = storagePath($meeting['minutes_file_path']);
            if (!is_file($path) || !hash_equals((string)$meeting['minutes_file_sha256'], (string)hash_file('sha256', $path))) $this->abort(404, 'error_file_missing');
            $this->sendWord('minutes', (string)file_get_contents($path));
        }
        $id = (int)$meeting['id'];
        $this->sendWord('minutes', $this->papers->minutes($meeting, $this->repo->attendance($id), $this->repo->agenda($id), $this->repo->items($id), $this->repo->votes($id)));
    }

    private function items(): void
    {
        $filter = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
        $committee = is_string($_GET['committee'] ?? null) ? (int)$_GET['committee'] : 0;
        $user = (int)($_SESSION['user_id'] ?? 0);
        $today = date('Y-m-d');
        $tests = [
            'open' => static fn(array $i): bool => !in_array($i['state'], CommitteeRules::SETTLED, true),
            'mine' => static fn(array $i): bool => (int)$i['responsible_user_id'] === $user,
            'late' => static fn(array $i): bool => $i['state'] === 'Open' && $i['target_date'] !== null && $i['target_date'] < $today,
            'unassigned' => static fn(array $i): bool => $i['state'] === 'Open' && $i['owner_name'] === null,
            'authority' => static fn(array $i): bool => $i['state'] === 'Authority',
            'done' => static fn(array $i): bool => $i['state'] === 'Done',
        ];
        $all = array_values(array_filter($this->service->register(), static fn(array $i): bool => $committee === 0 || (int)$i['committee_id'] === $committee));
        $this->render('items', ['items' => isset($tests[$filter]) ? array_filter($all, $tests[$filter]) : $all, 'counts' => array_map(static fn(callable $test): int => count(array_filter($all, $test)), $tests), 'filter' => isset($tests[$filter]) ? $filter : '', 'committee' => $committee, 'committees' => $this->service->committees()]);
    }

    private function item(int $id, string $action, int $child, bool $post): void
    {
        $item = $this->service->item($id);
        if (!$post) {
            if ($action === 'files') {
                foreach ($this->repo->updates($id) as $row) if ((int)$row['id'] === $child && $row['file_path'] !== null) $this->sendFile($row['file_path'], $row['file_name']);
                $this->abort(404, 'error_file_missing');
            }
            if ($action !== '') $this->abort(404, 'error_visit_missing');
            $this->showItem($item);
            return;
        }
        $note = $this->posted('note');
        $work = match ($action) {
            'authority' => fn() => $this->service->recordAuthority($id, $_POST, $this->file()),
            'assign' => fn() => $this->service->assign($id, $_POST),
            'progress', 'finish' => fn() => $this->service->progress($id, $note, $this->file(), $action === 'finish'),
            'verify', 'return' => fn() => $this->service->verify($id, $action === 'verify', $note),
            'cancel' => fn() => $this->service->cancelItem($id, $note),
            default => $this->abort(404, 'error_visit_missing'),
        };
        $this->attempt($work, self::HOME . "/items/$id", fn(array $problems) => $this->showItem($this->service->item($id), $problems, $action));
    }

    private function showItem(array $item, array $problems = [], string $failed = ''): void
    {
        $this->render('item', ['item' => $item, 'updates' => $this->repo->updates((int)$item['id']), 'isOwner' => $this->service->isOwner($item), 'mayVerify' => $this->service->mayVerify($item), 'users' => $item['may_run'] ? $this->service->users() : [], 'problems' => $problems, 'failed' => $failed, 'input' => $problems ? $_POST : []]);
    }

    private function registerWord(array $committee, ?array $cycle): string
    {
        $items = array_filter($this->service->register((int)$committee['id']), static fn(array $item): bool => $cycle === null || ($item['meeting_date'] !== null && $item['meeting_date'] >= $cycle['starts_on'] && $item['meeting_date'] <= $cycle['ends_on']));
        return $this->papers->register($committee, $items, $cycle['label'] ?? null);
    }

    private function year(array $committee, array $asked): ?array
    {
        foreach ($this->service->cycles($committee) as $cycle) if (is_string($asked['cycle'] ?? null) && (int)$asked['cycle'] === (int)$cycle['id']) return $cycle;
        return null;
    }

    private function sendFormation(int $committee, int $id): never
    {
        foreach ($this->repo->formations($committee) as $row) if ((int)$row['id'] === $id && $row['file_path'] !== null) $this->sendFile($row['file_path'], $row['file_name']);
        $this->abort(404, 'error_file_missing');
    }

    private function attempt(callable $work, string $target, callable $again): void
    {
        try {
            $work();
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $again($error->problems);
            return;
        }
        // The menu number is kept briefly, and this change may have settled something.
        unset($_SESSION['daily_work']);
        $this->redirect($target);
    }

    private function posted(string $key): string
    {
        return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    }

    private function password(): string
    {
        return $this->posted('password');
    }

    private function file(): array
    {
        $file = $_FILES['file'] ?? [];
        return is_array($file['name'] ?? null) ? [] : $file;
    }

    private function sendFile(string $key, string $name): never
    {
        $path = storagePath($key);
        if (!is_file($path)) $this->abort(404, 'error_file_missing');
        header('Content-Type: ' . detectUploadedMime($path));
        header('Content-Length: ' . filesize($path));
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(safeDownloadName($name)));
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    private function sendWord(string $name, string $bytes): never
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $name . '-' . date('Y-m-d') . '.docx"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-store, max-age=0');
        echo $bytes;
        exit;
    }

    private function redirect(string $target): never
    {
        header('Location: ' . $target, true, 303);
        exit;
    }

    private function render(string $template, array $data): void
    {
        $data += ['tr' => $this->t, 'homePath' => self::HOME, 'saved' => is_string($_GET['saved'] ?? null)];
        extract($data, EXTR_SKIP);
        require $this->root . '/templates/committees/' . $template . '.php';
    }

    private function abort(int $status, string $message): never
    {
        http_response_code($status);
        $this->render('message', ['message' => $message]);
        exit;
    }
}
