<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use DateTimeImmutable;
use PDO;
use QualitySystem\Domain\Mail\MailRules;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Support\AppLogger;
use QualitySystem\Support\MailMessage;
use QualitySystem\Support\Translator;
use Throwable;

/** Writes to each person about the work that waits for them: the same list as "Today's work". */
final class MailAlertService
{
    private const SECTIONS = ['late', 'week', 'waiting'];
    private const SHOWN = 15;
    private const RETRY_AFTER = 1800;
    private const RUN_SECONDS = 100;
    private const KEEP_DAYS = 180;

    public function __construct(private readonly PDO $pdo, private readonly string $root) {}

    /** @return array{rhythm:string, language:string} */
    public function preference(int $userId): array
    {
        $find = $this->pdo->prepare('SELECT rhythm, language FROM mail_preferences WHERE user_id = ?');
        $find->execute([$userId]);
        return $find->fetch(PDO::FETCH_ASSOC) ?: ['rhythm' => 'days', 'language' => MailSettingsService::row($this->pdo)['language']];
    }

    public function prefer(int $userId, array $input): void
    {
        $rhythm = $input['rhythm'] ?? null;
        $language = $input['language'] ?? null;
        if (!in_array($rhythm, MailRules::RHYTHMS, true) || !in_array($language, Translator::LANGUAGES, true)) throw new DocumentValidationException([['error_mail_choice']]);
        $this->pdo->prepare('INSERT INTO mail_preferences (user_id, rhythm, language, updated_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE rhythm = VALUES(rhythm), language = VALUES(language), updated_at = VALUES(updated_at)')->execute([$userId, $rhythm, $language, date('Y-m-d H:i:s')]);
    }

    /**
     * Called every few minutes by the scheduled task. Writes at most once a day to each person.
     * @return array{state:string, sent:int, failed:int}
     */
    public function run(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $result = ['state' => 'done', 'sent' => 0, 'failed' => 0];
        $lock = 'mail-alerts-' . substr(sha1((string)$this->pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 20);
        if ((int)$this->pdo->query("SELECT GET_LOCK('$lock', 0)")->fetchColumn() !== 1) return ['state' => 'busy'] + $result;
        try {
            return $this->work($now, $result);
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('$lock')")->fetchColumn();
        }
    }

    private function work(DateTimeImmutable $now, array $result): array
    {
        $stamp = $now->format('Y-m-d H:i:s');
        $this->pdo->prepare('UPDATE mail_settings SET checked_at = ? WHERE id = 1')->execute([$stamp]);
        $settings = MailSettingsService::row($this->pdo);
        if (!(int)$settings['is_enabled']) return ['state' => 'off'] + $result;
        if (!MailRules::isTime($settings, $now)) return ['state' => 'not yet'] + $result;
        $pause = $now->modify('-' . self::RETRY_AFTER . ' seconds')->format('Y-m-d H:i:s');
        if ($settings['problem_at'] !== null && $settings['problem_at'] > $pause) return ['state' => 'paused'] + $result;
        $this->pdo->prepare('DELETE FROM mail_log WHERE mail_date < ?')->execute([$now->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d')]);

        $client = MailSettingsService::client($settings);
        if ($client === null) return $this->stop('error_mail_secret', $stamp, $result);
        $started = time();
        try {
            foreach ($this->people($now->format('Y-m-d'), $pause) as $person) {
                // Whoever is left gets the message on the next run.
                if (time() - $started > self::RUN_SECONDS) return ['state' => 'more'] + $result;
                if (!MailRules::wants($person['rhythm'] ?? 'days', $person['last_sent'], $now)) continue;
                $id = (int)$person['id'];
                try {
                    $message = MailRules::isAddress($person['email']) ? $this->message($person, $settings, $now) : null;
                } catch (Throwable $error) {
                    AppLogger::write('mail_content_failed', ['user' => $id, 'error' => $error->getMessage(), 'file' => basename($error->getFile()), 'line' => $error->getLine()]);
                    $this->note($id, $now, 'failed', 0, MailRules::MAX_TRIES, 'error_mail_content');
                    $result['failed']++;
                    continue;
                }
                if ($message === null) {
                    $this->note($id, $now, 'nothing', 0, 0, null);
                    continue;
                }
                $tries = (int)$person['tries'] + 1;
                // Noted before sending: after a crash the person is skipped rather than written to twice.
                $this->note($id, $now, 'sending', $message['count'], $tries, null);
                try {
                    $client->send($person['email'], $message['text']);
                } catch (MailException $error) {
                    $result['failed']++;
                    $key = $error->getMessage();
                    if (!$error->everyone || $error->maybeSent) $this->note($id, $now, 'failed', $message['count'], $error->maybeSent ? MailRules::MAX_TRIES : $tries, $error->maybeSent ? 'error_mail_unsure' : $key);
                    else $this->pdo->prepare('DELETE FROM mail_log WHERE user_id = ? AND mail_date = ?')->execute([$id, $now->format('Y-m-d')]);
                    if ($error->everyone) return $this->stop($key, $stamp, $result);
                    continue;
                }
                $this->note($id, $now, 'sent', $message['count'], $tries, null);
                $result['sent']++;
            }
        } finally {
            $client->close();
        }
        if ($settings['problem'] !== null && $result['sent'] > 0) $this->pdo->exec('UPDATE mail_settings SET problem = NULL, problem_at = NULL WHERE id = 1');
        return $result;
    }

    /** The server refused everything, so wait before trying again and tell the administrator on the settings page. */
    private function stop(string $key, string $stamp, array $result): array
    {
        $this->pdo->prepare('UPDATE mail_settings SET problem = ?, problem_at = ? WHERE id = 1')->execute([$key, $stamp]);
        return ['state' => $key] + $result;
    }

    /** Active people without a message today, and those whose message was refused a while ago. */
    private function people(string $today, string $pause): array
    {
        $find = $this->pdo->prepare("SELECT u.id, u.full_name, u.email, u.role, p.rhythm, p.language, COALESCE(l.tries, 0) AS tries,
                (SELECT MAX(s.mail_date) FROM mail_log s WHERE s.user_id = u.id AND s.status = 'sent') AS last_sent
            FROM users u LEFT JOIN mail_preferences p ON p.user_id = u.id LEFT JOIN mail_log l ON l.user_id = u.id AND l.mail_date = :today
            WHERE u.status = 'Active' AND (l.id IS NULL OR (l.status = 'failed' AND l.tries < :most AND l.tried_at <= :pause)) ORDER BY u.id");
        $find->execute(['today' => $today, 'most' => MailRules::MAX_TRIES, 'pause' => $pause]);
        return array_values(array_filter($find->fetchAll(PDO::FETCH_ASSOC), static fn(array $p): bool => PermissionMatrix::allows($p['role'], 'daily_work', 'view')));
    }

    private function note(int $userId, DateTimeImmutable $now, string $status, int $items, int $tries, ?string $problem): void
    {
        $this->pdo->prepare('INSERT INTO mail_log (user_id, mail_date, status, item_count, tries, problem, tried_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), item_count = VALUES(item_count), tries = VALUES(tries), problem = VALUES(problem), tried_at = VALUES(tried_at)')->execute([$userId, $now->format('Y-m-d'), $status, min($items, 65535), $tries, $problem, $now->format('Y-m-d H:i:s')]);
    }

    /** Null when nothing waits for this person. @return ?array{text:string, count:int} */
    private function message(array $person, array $settings, DateTimeImmutable $now): ?array
    {
        $tr = new Translator($person['language'] ?? $settings['language']);
        $today = $now->format('Y-m-d');
        $service = new DailyWorkService($this->pdo, $person['role'], (int)$person['id'], $tr->language);
        $work = $service->collect($today);
        $sections = array_filter(array_intersect_key($work['sections'], array_flip(self::SECTIONS)));
        $late = $free = 0;
        if (PermissionMatrix::allows($person['role'], 'daily_work', 'team')) {
            $team = $service->team($today);
            // The reader's own late work is already listed above.
            foreach ($team['people'] as $member) if ($member['id'] !== (int)$person['id']) $late += $member['late'];
            $free = array_sum(array_column($team['unassigned'], 'count'));
        }
        if ($sections === [] && $late === 0 && $free === 0) return null;
        $shown = self::SHOWN;
        $base = $settings['platform_address'];
        ob_start();
        try {
            require $this->root . '/templates/mail/digest.php';
            $html = (string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $subject = $work['urgent'] > 0 ? $tr->get('mail_subject', ['count' => $work['urgent']]) : $tr->get('mail_subject_team');
        return ['text' => MailMessage::build($settings['from_address'], $settings['from_name'], $person['email'], $subject, $this->plain($tr, $person, $sections, $late, $free, $base), $html), 'count' => $work['urgent']];
    }

    private function plain(Translator $tr, array $person, array $sections, int $late, int $free, string $base): string
    {
        $lines = [$tr->get('mail_hello', ['name' => $person['full_name']]), ''];
        foreach ($sections as $key => $items) {
            $lines[] = $tr->get("daily_$key") . ' (' . count($items) . ')';
            foreach (array_slice($items, 0, self::SHOWN) as $item) {
                // Isolates keep an English title from disturbing the order of an Arabic line, and the reverse.
                $lines[] = "- \u{2068}{$item['title']}\u{2069} · " . $tr->get('todo_' . $item['kind']) . ($item['due'] !== null ? " · \u{2066}{$item['due']}\u{2069}" : '');
                if ($base !== '' && $item['link'] !== null) $lines[] = '  ' . $base . $item['link'];
            }
            if (count($items) > self::SHOWN) $lines[] = $tr->get('mail_more', ['count' => count($items) - self::SHOWN]);
            $lines[] = '';
        }
        if ($late) $lines[] = $tr->get('mail_team_late', ['count' => $late]);
        if ($free) $lines[] = $tr->get('mail_team_free', ['count' => $free]);
        if ($late || $free) $lines[] = '';
        $lines[] = $base !== '' ? $tr->get('mail_open') . ': ' . $base . '/today' : $tr->get('mail_open_hint');
        $lines[] = $tr->get('mail_why') . ($base !== '' ? " $base/email-alerts" : '');
        return implode("\n", $lines) . "\n";
    }
}
