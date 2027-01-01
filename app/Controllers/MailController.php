<?php

declare(strict_types=1);

namespace QualitySystem\Controllers;

require_once dirname(__DIR__, 2) . '/security.php';

use PDO;
use QualitySystem\Domain\Mail\MailRules;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\DocumentValidationException;
use QualitySystem\Services\MailAlertService;
use QualitySystem\Services\MailSettingsService;
use QualitySystem\Support\Translator;
use RuntimeException;

final class MailController
{
    public function __construct(private readonly PDO $pdo, private readonly string $root) {}

    public function dispatch(string $path, string $method): void
    {
        header('Cache-Control: no-store');
        $tr = Translator::fromRequest();
        if ($path === '/email-alerts') $this->choice($tr, $method);
        else $this->settings($tr, $path, $method);
    }

    /** What the signed-in person wants to receive. */
    private function choice(Translator $tr, string $method): void
    {
        if (!PermissionMatrix::allows((string)($_SESSION['role'] ?? ''), 'daily_work', 'view')) { http_response_code(403); exit('Forbidden'); }
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $service = new MailAlertService($this->pdo, $this->root);
        $problems = [];
        if ($method === 'POST') {
            try {
                $service->prefer($userId, $_POST);
                header('Location: /email-alerts?saved=1', true, 303);
                return;
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $choice = $service->preference($userId);
        $settings = MailSettingsService::row($this->pdo);
        $find = $this->pdo->prepare('SELECT email FROM users WHERE id = ?');
        $find->execute([$userId]);
        $address = (string)$find->fetchColumn();
        $homePath = '/email-alerts';
        $pageTitle = $tr->get('mail_alerts');
        require $this->root . '/templates/mail/choice.php';
    }

    private function settings(Translator $tr, string $path, string $method): void
    {
        try {
            $service = new MailSettingsService($this->pdo, (string)($_SESSION['role'] ?? ''), (int)($_SESSION['user_id'] ?? 0), (string)($_SESSION['full_name'] ?? ''));
        } catch (RuntimeException) {
            http_response_code(403);
            exit('Forbidden');
        }
        if (!in_array($path, ['/email-settings', '/email-settings/test'], true)) { http_response_code(404); exit('Not found.'); }
        $testing = $path === '/email-settings/test';
        if ($testing && $method !== 'POST') { http_response_code(405); header('Allow: POST'); exit; }
        $problems = [];
        $tested = null;
        if ($method === 'POST') {
            try {
                if ($testing) {
                    $tested = $service->test($tr);
                } else {
                    $service->save($_POST);
                    header('Location: /email-settings?saved=1', true, 303);
                    return;
                }
            } catch (DocumentValidationException $error) {
                http_response_code(422);
                $problems = $error->problems;
            }
        }
        $settings = $service->view();
        // Typed values come back after a mistake, but never a password.
        if ($problems && !$testing) $settings = MailRules::read($_POST, false)[0] + $settings;
        $recent = $service->recent();
        $homePath = '/email-settings';
        $pageTitle = $tr->get('mail_settings');
        require $this->root . '/templates/mail/settings.php';
    }
}
