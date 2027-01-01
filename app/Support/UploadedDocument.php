<?php

declare(strict_types=1);

namespace QualitySystem\Support;

use RuntimeException;

require_once dirname(__DIR__, 2) . '/storage.php';

/** Checks an uploaded file and moves it into protected storage under a random name. */
final class UploadedDocument
{
    public const MAX_BYTES = 20 * 1024 * 1024;

    /**
     * @return array{name:string, key:string, sha256:string, mime:string, size:int}|null null when no file was chosen
     * @throws RuntimeException when the file is not acceptable
     */
    public static function store(array $file, string $folder, array $extensions): ?array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) return null;
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name']) || (int)$file['size'] < 1 || (int)$file['size'] > self::MAX_BYTES) throw new RuntimeException('The file was not accepted.');
        $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $mime = validateUploadedDocument((string)$file['tmp_name'], $extension, $extensions);
        $name = bin2hex(random_bytes(24)) . '.' . $extension;
        $target = ensureStorageDirectory($folder) . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file((string)$file['tmp_name'], $target)) throw new RuntimeException('The file could not be stored.');
        return ['name' => safeDownloadName((string)$file['name']), 'key' => $folder . '/' . $name, 'sha256' => (string)hash_file('sha256', $target), 'mime' => $mime, 'size' => (int)filesize($target)];
    }

    /** Makes an independent copy of a stored file and returns its key. */
    public static function copy(string $key, string $folder): string
    {
        $name = bin2hex(random_bytes(24)) . '.' . pathinfo($key, PATHINFO_EXTENSION);
        if (!copy(storagePath($key), ensureStorageDirectory($folder) . DIRECTORY_SEPARATOR . $name)) throw new RuntimeException('The file could not be copied.');
        return $folder . '/' . $name;
    }

    /** Keeps a document the platform produced and returns its key. */
    public static function keep(string $bytes, string $extension, string $folder): string
    {
        $name = bin2hex(random_bytes(24)) . '.' . $extension;
        if (file_put_contents(ensureStorageDirectory($folder) . DIRECTORY_SEPARATOR . $name, $bytes) !== strlen($bytes)) throw new RuntimeException('The file could not be stored.');
        return $folder . '/' . $name;
    }

    public static function remove(string $key): void
    {
        $path = storagePath($key);
        if (is_file($path)) unlink($path);
    }
}
