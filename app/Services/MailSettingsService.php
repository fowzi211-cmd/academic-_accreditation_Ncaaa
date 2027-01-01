<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\Mail\MailRules;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Support\MailMessage;
use QualitySystem\Support\SecretBox;
use QualitySystem\Support\Translator;
use RuntimeException;

/** The mail server of the institution, entered by an administrator. */
final class MailSettingsService
{
    private const DEFAULTS = ['is_enabled' => 0, 'host' => '', 'port' => 587, 'security' => 'tls', 'username' => '', 'password' => null, 'from_address' => '', 'from_name' => '', 'language' => 'ar', 'send_days' => '0,1,2,3,4', 'send_hour' => 7, 'platform_address' => '', 'updated_by_name' => '', 'updated_at' => null, 'checked_at' => null, 'problem' => null, 'problem_at' => null];

    public function __construct(private readonly PDO $pdo, private readonly string $role, private readonly int $userId, private readonly string $userName)
    {
        if ($role !== 'Admin') throw new RuntimeException('Forbidden', 403);
    }

    /** The stored row, with its encrypted password. */
    public static function row(PDO $pdo): array
    {
        return ($pdo->query('SELECT * FROM mail_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: []) + self::DEFAULTS;
    }

    /** Null when the stored password can no longer be read, for example after the private key changed. */
    public static function client(array $row): ?SmtpClient
    {
        $password = $row['password'] === null ? '' : SecretBox::forPurpose('mail-settings')?->open($row['password'], 'password');
        return $password === null ? null : new SmtpClient($row['host'], (int)$row['port'], $row['security'], $row['username'], $password, $row['from_address']);
    }

    /** Settings for the page. The password is only reported as stored or not. */
    public function view(): array
    {
        $row = self::row($this->pdo);
        $row['stored'] = $row['password'] !== null;
        unset($row['password'], $row['id']);
        if ($row['updated_at'] === null) $row['from_name'] = (string)$this->pdo->query('SELECT institution_name FROM system_settings ORDER BY id LIMIT 1')->fetchColumn();
        return $row;
    }

    public function save(array $input): void
    {
        $before = self::row($this->pdo);
        [$values] = MailRules::read($input, false);
        // The password belongs to one account on one server and is never offered to another.
        $same = $values['host'] === $before['host'] && $values['port'] === (int)$before['port'] && $values['username'] === $before['username'];
        $kept = $before['password'] !== null && $same && $values['security'] !== 'none';
        [$values, $password, $problems] = MailRules::read($input, $kept);
        if ($problems) throw new DocumentValidationException($problems);
        $box = SecretBox::forPurpose('mail-settings');
        if ($password !== '' && $box === null) throw new DocumentValidationException([['error_payment_no_key']]);
        PasswordConfirmation::require($this->pdo, $this->userId, $input['password'] ?? null, 'mail_tries', 'mail_settings_refused', 'Mail');
        $values['password'] = $password !== '' ? $box->close($password, 'password') : ($kept ? $before['password'] : null);
        $values += ['updated_by_name' => $this->userName, 'updated_at' => date('Y-m-d H:i:s'), 'problem' => null, 'problem_at' => null];
        $columns = array_keys($values);
        $this->pdo->prepare('INSERT INTO mail_settings (id, ' . implode(', ', $columns) . ') VALUES (1, :' . implode(', :', $columns) . ') ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn(string $c): string => "$c = VALUES($c)", $columns)))->execute($values);
        AuditLogger::record($this->pdo, 'mail_settings_saved', 'allowed', 'Mail', ['host' => $values['host'], 'port' => $values['port'], 'security' => $values['security'], 'enabled' => $values['is_enabled'], 'account_changed' => $password !== ''], 'mail_settings', 1);
    }

    /** Sends one message to the administrator's own address, with the stored settings. */
    public function test(Translator $tr): string
    {
        $row = self::row($this->pdo);
        if ($row['host'] === '' || $row['from_address'] === '') throw new DocumentValidationException([['error_mail_incomplete']]);
        $find = $this->pdo->prepare('SELECT email FROM users WHERE id = ?');
        $find->execute([$this->userId]);
        $to = (string)$find->fetchColumn();
        if (!MailRules::isAddress($to)) throw new DocumentValidationException([['error_mail_recipient']]);
        $client = self::client($row) ?? throw new DocumentValidationException([['error_mail_secret']]);
        $text = $tr->get('mail_test_text');
        $html = '<!doctype html><html lang="' . $tr->language . '" dir="' . $tr->direction() . '"><body><p>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p></body></html>';
        try {
            $client->send($to, MailMessage::build($row['from_address'], $row['from_name'], $to, $tr->get('mail_test_subject'), $text, $html));
        } catch (MailException $error) {
            throw new DocumentValidationException([[$error->getMessage()]]);
        } finally {
            $client->close();
        }
        $this->pdo->exec('UPDATE mail_settings SET problem = NULL, problem_at = NULL WHERE id = 1');
        AuditLogger::record($this->pdo, 'mail_test_sent', 'allowed', 'Mail');
        return $to;
    }

    /** What was sent lately. Days on which somebody had nothing to do are left out. */
    public function recent(): array
    {
        return $this->pdo->query("SELECT l.mail_date, l.status, l.item_count, l.problem, l.tried_at, u.full_name FROM mail_log l JOIN users u ON u.id = l.user_id WHERE l.status <> 'nothing' ORDER BY l.tried_at DESC, l.id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    }
}
