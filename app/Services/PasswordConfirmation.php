<?php

declare(strict_types=1);

namespace QualitySystem\Services;

use PDO;
use QualitySystem\Security\AuditLogger;

/** Asks for the account password again before a sensitive setting changes. */
final class PasswordConfirmation
{
    private const TRIES = 5;
    private const WAIT = 900;

    /** @throws DocumentValidationException */
    public static function require(PDO $pdo, int $userId, mixed $password, string $sessionKey, string $event, string $module): void
    {
        $tries = array_filter((array)($_SESSION[$sessionKey] ?? []), static fn(mixed $at): bool => is_int($at) && $at > time() - self::WAIT);
        if (count($tries) >= self::TRIES) throw new DocumentValidationException([['error_password_wait']]);
        $hash = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? AND status = 'Active'");
        $hash->execute([$userId]);
        if (!is_string($password) || $password === '' || !password_verify($password, (string)$hash->fetchColumn())) {
            $_SESSION[$sessionKey] = [...$tries, time()];
            AuditLogger::record($pdo, $event, 'denied', $module);
            throw new DocumentValidationException([['error_password']]);
        }
        unset($_SESSION[$sessionKey]);
    }
}
