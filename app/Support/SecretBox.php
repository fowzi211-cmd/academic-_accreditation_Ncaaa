<?php

declare(strict_types=1);

namespace QualitySystem\Support;

/**
 * Keeps keys of outside services unreadable in the database and its backups.
 * The encryption key comes from the private configuration, which is not part of a database backup.
 */
final class SecretBox
{
    private const CIPHER = 'aes-256-gcm';

    private function __construct(private readonly string $key) {}

    /** Null when the installation has no private key yet. */
    public static function forPurpose(string $purpose): ?self
    {
        $master = (string)(getenv('APP_AUDIT_KEY') ?: (DatabaseConfig::file('application')['audit_key'] ?? ''));
        return $master === '' || !function_exists('openssl_encrypt') ? null : new self(hash_hkdf('sha256', $master, 32, $purpose));
    }

    public static function withKey(string $master, string $purpose): self
    {
        return new self(hash_hkdf('sha256', $master, 32, $purpose));
    }

    public function close(string $plain, string $name): string
    {
        $nonce = random_bytes(12);
        $sealed = openssl_encrypt($plain, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $name);
        if ($sealed === false) throw new \RuntimeException('Encryption failed.');
        return 'v1:' . base64_encode($nonce . $tag . $sealed);
    }

    /** Null when the text was changed, belongs to another field or was made with another key. */
    public function open(string $sealed, string $name): ?string
    {
        $raw = str_starts_with($sealed, 'v1:') ? base64_decode(substr($sealed, 3), true) : false;
        if ($raw === false || strlen($raw) < 29) return null;
        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $name);
        return $plain === false ? null : $plain;
    }
}
