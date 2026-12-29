<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';
require_once dirname(__DIR__, 2) . '/storage.php';

use PDO;
use QualitySystem\Domain\GovernedDocument\DocumentTemplates;
use QualitySystem\Domain\GovernedDocument\DocumentWorkflow;
use QualitySystem\Domain\GovernedDocument\VersionDiff;
use QualitySystem\Repositories\GovernedDocumentRepository;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\GovernedDocumentService;
use QualitySystem\Services\GovernedDocumentWordExport;
use QualitySystem\Support\Translator;
use RuntimeException;

final class GovernedDocumentController
{
    private readonly GovernedDocumentRepository $repo;
    private readonly GovernedDocumentService $service;
    private readonly Translator $t;
    private readonly string $role;
    private readonly int $userId;

    public function __construct(PDO $pdo, private readonly string $root)
    {
        $this->role = (string)($_SESSION['role'] ?? '');
        $this->userId = (int)($_SESSION['user_id'] ?? 0);
        $this->t = Translator::fromRequest();
        $this->repo = new GovernedDocumentRepository($pdo);
        $this->service = new GovernedDocumentService($pdo, $this->repo, $this->role, $this->userId, (string)($_SESSION['full_name'] ?? ''));
    }

    public function dispatch(string $path, string $method): void
    {
        if (!$this->can('view')) $this->abort(403, 'error_forbidden');
        $post = $method === 'POST';
        try {
            if ($path === '/documents') { $this->index(); return; }
            if ($path === '/documents/create') {
                if (!$this->can('create')) $this->abort(403, 'error_forbidden');
                $post ? $this->store() : $this->createForm();
                return;
            }
            if (!preg_match('#^/documents/([1-9]\d{0,9})(?:/(edit|versions|workflow|status|delete|compare|export|file))?$#D', $path, $match)) $this->abort(404, 'error_not_found');
            $id = (int)$match[1];
            $action = $match[2] ?? '';
            if (in_array($action, ['versions', 'workflow', 'status', 'delete'], true) && !$post) {
                header('Allow: POST');
                $this->abort(405, 'error_forbidden');
            }
            match ($action) {
                '' => $this->show($id),
                'edit' => $post ? $this->update($id) : $this->editForm($id),
                'compare' => $this->compare($id),
                'export' => $this->export($id),
                'file' => $this->file($id),
                'versions' => $this->change($id, fn() => $this->service->startVersion($id, $_POST), "/documents/$id/edit"),
                'workflow' => $this->change($id, fn() => $this->service->transition($id, (string)($_POST['action'] ?? ''), $_POST), "/documents/$id"),
                'status' => $this->change($id, fn() => $this->service->setRetired($id, ($_POST['status'] ?? '') === 'Retired', (string)($_POST['note'] ?? '')), "/documents/$id"),
                'delete' => $this->change($id, fn() => $this->service->delete($id), '/documents'),
            };
        } catch (DocumentValidationException $error) {
            throw $error;
        } catch (RuntimeException $error) {
            $code = (int)$error->getCode();
            if (!in_array($code, [403, 404, 422], true)) throw $error;
            $this->abort($code, match ($code) { 403 => 'error_forbidden', 404 => 'error_not_found', default => 'error_stale_action' });
        }
    }

    private function index(): void
    {
        $filters = [];
        foreach (['type', 'state', 'q'] as $key) $filters[$key] = is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
        $counts = [];
        foreach (['published', 'open', 'overdue', 'due'] as $state) $counts[$state] = count($this->repo->all($this->role, $this->userId, ['state' => $state]));
        $this->render('index', ['rows' => $this->repo->all($this->role, $this->userId, $filters), 'filters' => $filters, 'counts' => $counts, 'canCreate' => $this->can('create'), 'seesDrafts' => $this->can('drafts')]);
    }

    private function createForm(): void
    {
        $key = is_string($_GET['template'] ?? null) ? $_GET['template'] : '';
        $language = ($_GET['language'] ?? $this->t->language) === 'en' ? 'en' : 'ar';
        $template = DocumentTemplates::find($key, $language);
        if ($template === null) {
            $this->render('templates', ['templates' => DocumentTemplates::all($this->t->language), 'language' => $language]);
            return;
        }
        $this->form(['doc_type' => $template['type'], 'language' => $language, 'title' => $template['default_title'], 'review_cycle_months' => $template['review_months'], 'owner_user_id' => $this->userId], $template['sections']);
    }

    private function store(): void
    {
        try {
            $id = $this->service->create($_POST, $_FILES['document_file'] ?? []);
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $this->form($_POST, $this->postedSections(), null, $error->problems);
            return;
        }
        $this->redirect("/documents/$id");
    }

    private function editForm(int $id): void
    {
        [$document, $draft] = $this->draft($id);
        $this->form(array_merge($document, $draft, ['id' => $id]), $this->repo->sections((int)$draft['id']), $draft);
    }

    private function update(int $id): void
    {
        [$document, $draft] = $this->draft($id);
        try {
            $this->service->updateDraft($id, $_POST, $_FILES['document_file'] ?? []);
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $this->form(array_merge($document, $draft, $_POST, ['id' => $id, 'doc_type' => $document['doc_type'], 'language' => $document['language']]), $this->postedSections(), $draft, $error->problems);
            return;
        }
        $this->redirect("/documents/$id");
    }

    /** @return array{0:array,1:array} */
    private function draft(int $id): array
    {
        $document = $this->document($id);
        if (!GovernedDocumentService::canChange($this->role, $document)) $this->abort(403, 'error_forbidden');
        $draft = $document['open_id'] !== null ? $this->repo->version($id, (int)$document['open_id']) : null;
        if ($draft === null || $draft['status'] !== 'Draft') $this->abort(409, 'error_not_draft');
        return [$document, $draft];
    }

    private function form(array $values, array $sections, ?array $draft = null, array $problems = []): void
    {
        $this->render('form', ['values' => $values, 'sections' => $sections ?: [['heading' => '', 'body' => '', 'guidance' => '']], 'draft' => $draft, 'problems' => $problems, 'programs' => $this->repo->programs($this->role, $this->userId), 'owners' => $this->repo->owners(), 'canBeGeneral' => \QualitySystem\Security\RecordScope::isGlobal($this->role)]);
    }

    private function show(int $id, array $problems = []): void
    {
        $document = $this->document($id);
        $version = $this->selectedVersion($document);
        $versions = $this->can('drafts') ? $this->repo->versions($id) : [$version];
        $sections = $this->repo->sections((int)$version['id']);
        $isOpen = (int)$version['id'] === (int)($document['open_id'] ?? 0);
        $this->render('view', [
            'document' => $document, 'version' => $version, 'versions' => $versions, 'sections' => $sections, 'problems' => $problems,
            'decisions' => $this->repo->decisions($id), 'events' => $this->can('drafts') ? $this->repo->events($id) : [],
            'intact' => $version['content_sha256'] === null ? null : hash_equals((string)$version['content_sha256'], DocumentWorkflow::contentHash($version['title'], $sections, $version['file_sha256'])),
            'isOpen' => $isOpen, 'canChange' => GovernedDocumentService::canChange($this->role, $document) && $document['status'] === 'Active',
            'canReview' => $this->can('review') && $document['status'] === 'Active', 'canApprove' => $this->can('approve'), 'canDelete' => $this->can('delete'),
            'ownWork' => in_array($this->userId, [(int)$version['submitted_by_user_id'], (int)$version['prepared_by_user_id']], true),
            'meetings' => $isOpen && $version['status'] === 'Ready for Committee' && $this->can('approve') ? $this->repo->meetings() : [], 'input' => $problems ? $_POST : [],
        ]);
    }

    private function change(int $id, callable $work, string $target): void
    {
        try {
            $work();
        } catch (DocumentValidationException $error) {
            http_response_code(422);
            $this->show($id, $error->problems);
            return;
        }
        $this->redirect($target);
    }

    private function compare(int $id): void
    {
        if (!$this->can('drafts')) $this->abort(403, 'error_forbidden');
        $document = $this->document($id);
        $versions = $this->repo->versions($id);
        if (count($versions) < 2) $this->abort(404, 'error_nothing_to_compare');
        $new = $this->repo->version($id, (int)($_GET['to'] ?? $versions[0]['id'])) ?? $versions[0];
        $old = $this->repo->version($id, (int)($_GET['from'] ?? $versions[1]['id'])) ?? $versions[1];
        $this->render('compare', ['document' => $document, 'versions' => $versions, 'old' => $old, 'new' => $new, 'diff' => VersionDiff::sections($this->repo->sections((int)$old['id']), $this->repo->sections((int)$new['id']))]);
    }

    private function export(int $id): never
    {
        $document = $this->document($id);
        $version = $this->selectedVersion($document);
        $bytes = (new GovernedDocumentWordExport(new Translator($document['language'])))->build($document, $version, $this->repo->sections((int)$version['id']),
            array_reverse($this->repo->decisions($id)), array_reverse($this->can('drafts') ? $this->repo->versions($id) : [$version]), $this->repo->institution());
        $this->send($bytes, $document['doc_code'] . '-v' . GovernedDocumentService::label($version) . '.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    }

    private function file(int $id): never
    {
        $version = $this->selectedVersion($this->document($id));
        $path = $version['file_storage_key'] ? storagePath((string)$version['file_storage_key']) : '';
        if ($path === '' || !is_file($path) || !hash_equals((string)$version['file_sha256'], (string)hash_file('sha256', $path))) $this->abort(404, 'error_file_missing');
        $this->send((string)file_get_contents($path), (string)$version['file_original_name'], (string)$version['file_mime']);
    }

    private function send(string $bytes, string $name, string $mime): never
    {
        $name = safeDownloadName($name);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="document.' . strtolower(pathinfo($name, PATHINFO_EXTENSION)) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        exit;
    }

    private function document(int $id): array
    {
        return $this->repo->find($id, $this->role, $this->userId) ?? $this->abort(404, 'error_not_found');
    }

    /** The requested version, otherwise the open one, otherwise the published or newest one. */
    private function selectedVersion(array $document): array
    {
        $id = (int)$document['id'];
        if (!$this->can('drafts')) return $this->repo->version($id, (int)$document['published_id']) ?? $this->abort(404, 'error_not_found');
        $asked = $_GET['version'] ?? $_POST['version_id'] ?? null;
        if (is_string($asked) && $asked !== '') return $this->repo->version($id, (int)$asked) ?? $this->abort(404, 'error_not_found');
        return $this->repo->version($id, (int)($document['open_id'] ?? $document['published_id'] ?? 0)) ?? $this->repo->versions($id)[0];
    }

    private function postedSections(): array
    {
        $column = static fn(string $key): array => is_array($_POST[$key] ?? null) ? array_values($_POST[$key]) : [];
        $bodies = $column('section_body');
        $guides = $column('section_guidance');
        $sections = [];
        foreach ($column('section_heading') as $i => $heading) {
            $text = static fn(mixed $value): string => is_string($value) ? $value : '';
            $sections[] = ['heading' => $text($heading), 'body' => $text($bodies[$i] ?? ''), 'guidance' => $text($guides[$i] ?? '')];
        }
        return $sections;
    }

    private function can(string $permission): bool
    {
        return PermissionMatrix::allows($this->role, 'governed_documents', $permission);
    }

    private function redirect(string $target): never
    {
        header('Location: ' . $target, true, 303);
        exit;
    }

    private function render(string $template, array $data): void
    {
        $data['tr'] = $this->t;
        extract($data, EXTR_SKIP);
        require $this->root . '/templates/governed_documents/' . $template . '.php';
    }

    private function abort(int $status, string $message): never
    {
        http_response_code($status);
        $this->render('message', ['message' => $message]);
        exit;
    }
}
