<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Domain\Payment\PaymentRules;
use QualitySystem\Security\AuditLogger;
use QualitySystem\Support\SecretBox;
use RuntimeException;

/** Stores how the payment provider will be reached. It does not charge anyone. */
final class PaymentSettingsService
{
    private const PASSWORD_TRIES = 5;
    private const PASSWORD_WAIT = 900;

    public function __construct(private readonly PDO $pdo, private readonly string $role, private readonly int $userId, private readonly string $userName)
    {
        if ($role !== 'Admin') throw new RuntimeException('Forbidden', 403);
    }

    /** Settings for the page. Secret keys are only reported as stored or not. */
    public function view(): array
    {
        $row = $this->row();
        $keys = [];
        foreach (PaymentRules::MODES as $mode) foreach (PaymentRules::KEYS as $key) $keys["{$mode}_$key"] = ($row["{$mode}_$key"] ?? null) !== null;
        return ['is_enabled' => (int)($row['is_enabled'] ?? 0), 'provider' => $row['provider'] ?? '', 'provider_name' => $row['provider_name'] ?? '', 'mode' => $row['mode'] ?? 'test', 'currency' => $row['currency'] ?? 'SAR', 'public_address' => $row['public_address'] ?? '', 'updated_by_name' => $row['updated_by_name'] ?? '', 'updated_at' => $row['updated_at'] ?? null, 'stored' => $keys];
    }

    public function save(array $input): void
    {
        $before = $this->view();
        $provider = is_string($input['provider'] ?? null) ? trim($input['provider']) : '';
        $name = $provider === 'other' && is_string($input['provider_name'] ?? null) ? trim($input['provider_name']) : '';
        // Keys belong to one provider, so another provider starts without any.
        $moved = $provider !== $before['provider'] || $name !== $before['provider_name'];
        $kept = [];
        foreach ($before['stored'] as $key => $stored) $kept[$key] = $stored && !$moved && empty($input['remove'][$key]);
        [$values, $typed, $problems] = PaymentRules::read($input, $kept);
        if ($problems) throw new DocumentValidationException($problems);
        $box = SecretBox::forPurpose('payment-settings');
        if ($typed && $box === null) throw new DocumentValidationException([['error_payment_no_key']]);
        $this->confirmPassword(is_string($input['password'] ?? null) ? $input['password'] : '');

        $row = $this->row();
        foreach ($kept as $key => $keep) {
            $values[$key] = $keep ? $row[$key] : null;
            if (isset($typed[$key])) $values[$key] = str_ends_with($key, 'public_key') ? $typed[$key] : $box->close($typed[$key], $key);
        }
        $values += ['updated_by_name' => $this->userName, 'updated_at' => date('Y-m-d H:i:s')];
        $columns = array_keys($values);
        $this->pdo->prepare('INSERT INTO payment_settings (id, ' . implode(', ', $columns) . ') VALUES (1, :' . implode(', :', $columns) . ') ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn(string $c): string => "$c = VALUES($c)", $columns)))->execute($values);
        AuditLogger::record($this->pdo, 'payment_settings_saved', 'allowed', 'Payment', ['provider' => $values['provider'], 'mode' => $values['mode'], 'enabled' => $values['is_enabled'], 'keys_changed' => array_keys($typed)], 'payment_settings', 1);
    }

    private function row(): array
    {
        return $this->pdo->query('SELECT * FROM payment_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function confirmPassword(string $password): void
    {
        $tries = array_filter((array)($_SESSION['payment_tries'] ?? []), static fn(mixed $at): bool => is_int($at) && $at > time() - self::PASSWORD_WAIT);
        if (count($tries) >= self::PASSWORD_TRIES) throw new DocumentValidationException([['error_password_wait']]);
        $hash = $this->pdo->prepare("SELECT password_hash FROM users WHERE id = ? AND status = 'Active'");
        $hash->execute([$this->userId]);
        if ($password === '' || !password_verify($password, (string)$hash->fetchColumn())) {
            $_SESSION['payment_tries'] = [...$tries, time()];
            AuditLogger::record($this->pdo, 'payment_settings_refused', 'denied', 'Payment');
            throw new DocumentValidationException([['error_password']]);
        }
        unset($_SESSION['payment_tries']);
    }
}
