<?php

declare(strict_types=1);

namespace QualitySystem\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Backs up every stored document into one ZIP file.
 *
 * All folders of the storage directory are included unless listed in SKIPPED, so a new
 * module's folder is covered without a change here. When nothing has changed since the
 * newest archive, no copy is made: its modified time is set to now, meaning "still current".
 */
final class DocumentBackup
{
    public const PREFIX = 'quality_system_documents_backup_';
    public const MANIFEST = 'MANIFEST.json';
    private const SKIPPED = ['backups', 'logs', 'temp_exports'];
    /** Already compressed, so they are stored as they are. */
    private const COMPRESSED = ['docx', 'xlsx', 'pptx', 'pdf', 'zip', 'png', 'jpg', 'jpeg'];
    private const KEEP_NEWEST = 14;
    private const KEEP_MONTHS = 12;

    public function __construct(private string $storageRoot, private string $backupDirectory) {}

    /** @return array{file:string,created:bool,documents:int,bytes:int,removed:int} */
    public function run(): array
    {
        if (!is_dir($this->storageRoot)) throw new RuntimeException('The storage folder was not found: ' . $this->storageRoot);
        if (!is_dir($this->backupDirectory) && !mkdir($this->backupDirectory, 0750, true) && !is_dir($this->backupDirectory)) {
            throw new RuntimeException('Could not create the backup folder.');
        }
        $lock = fopen($this->backupDirectory . DIRECTORY_SEPARATOR . '.documents-backup.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another documents backup is running.');
        try {
            $documents = $this->documents();
            $archives = $this->archives();
            $result = ['documents' => count($documents), 'bytes' => array_sum(array_column($documents, 'size')), 'removed' => 0];
            if ($archives && $this->isIntact($archives[0]) && $this->contents($archives[0]) === $this->fingerprints($documents) && @touch($archives[0])) {
                return ['file' => $archives[0], 'created' => false] + $result;
            }
            $file = $this->create($documents);
            $result['removed'] = $this->removeOld();
            return ['file' => $file, 'created' => true] + $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return list<string> Archives, newest first. */
    public function archives(): array
    {
        $files = glob($this->backupDirectory . DIRECTORY_SEPARATOR . self::PREFIX . '*.zip') ?: [];
        rsort($files);
        return $files;
    }

    /** Whether the archive still matches the checksum saved with it. */
    public function isIntact(string $archive): bool
    {
        $saved = @file_get_contents($archive . '.sha256');
        return $saved !== false && hash_equals(strtolower(substr($saved, 0, 64)), (string)hash_file('sha256', $archive));
    }

    /** @return array<string,array{path:string,size:int,crc:int}> */
    private function documents(): array
    {
        $documents = [];
        foreach (new FilesystemIterator($this->storageRoot, FilesystemIterator::SKIP_DOTS) as $folder) {
            if (!$folder->isDir() || in_array(strtolower($folder->getFilename()), self::SKIPPED, true)) continue;
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder->getPathname(), FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile()) continue;
                $path = $file->getPathname();
                $crc = hash_file('crc32b', $path);
                if ($crc === false) throw new RuntimeException('Could not read ' . $path);
                $name = str_replace('\\', '/', substr($path, strlen(rtrim($this->storageRoot, '\\/')) + 1));
                $documents[$name] = ['path' => $path, 'size' => (int)$file->getSize(), 'crc' => (int)hexdec($crc)];
            }
        }
        ksort($documents, SORT_STRING);
        return $documents;
    }

    /** @param array<string,array{path:string,size:int,crc:int}> $documents */
    private function create(array $documents): string
    {
        $stamp = gmdate('Y-m-d_H-i-s') . '_UTC'; // One clock for the page and the nightly job, so names sort by age.
        $target = $this->backupDirectory . DIRECTORY_SEPARATOR . self::PREFIX . $stamp . '.zip';
        for ($i = 2; file_exists($target); $i++) $target = $this->backupDirectory . DIRECTORY_SEPARATOR . self::PREFIX . $stamp . "_$i.zip";
        $partial = $target . '.partial';
        try {
            $zip = new ZipArchive();
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create the backup file.');
            foreach ($documents as $name => $document) {
                if (!$zip->addFile($document['path'], $name, 0, 0, ZipArchive::FL_ENC_UTF_8)) throw new RuntimeException('Could not add ' . $name);
                if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::COMPRESSED, true)) $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
            $zip->addFromString(self::MANIFEST, (string)json_encode([
                'created_at' => date(DATE_ATOM),
                'documents' => count($documents),
                'bytes' => array_sum(array_column($documents, 'size')),
                'restore' => 'Extract every folder into the storage directory.',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            if (!$zip->close()) throw new RuntimeException('Could not write the backup file.');
            // Reads the finished file again, so an incomplete copy is never kept as a backup.
            if ($this->contents($partial, true) !== $this->fingerprints($documents)) throw new RuntimeException('The backup does not match the stored documents.');
            if (file_put_contents($target . '.sha256', hash_file('sha256', $partial) . '  ' . basename($target) . PHP_EOL) === false || !rename($partial, $target)) {
                throw new RuntimeException('Could not save the backup file.');
            }
            return $target;
        } catch (\Throwable $error) {
            unset($zip);
            @unlink($partial);
            if (!is_file($target)) @unlink($target . '.sha256');
            throw $error;
        }
    }

    /** @return array<string,array{int,int}>|null Name => size and checksum, or null when unreadable. */
    private function contents(string $archive, bool $readEverything = false): ?array
    {
        $zip = new ZipArchive();
        if ($zip->open($archive, $readEverything ? ZipArchive::CHECKCONS : 0) !== true) return null;
        $contents = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            if ($entry === false) return null;
            if ($entry['name'] === self::MANIFEST) continue;
            if ($readEverything) {
                $stream = $zip->getStream($entry['name']);
                if ($stream === false) return null;
                $hash = hash_init('crc32b');
                hash_update_stream($hash, $stream);
                fclose($stream);
                if ((int)hexdec(hash_final($hash)) !== $this->unsigned($entry['crc'])) return null;
            }
            $contents[$entry['name']] = [$entry['size'], $this->unsigned($entry['crc'])];
        }
        $zip->close();
        ksort($contents, SORT_STRING);
        return $contents;
    }

    private function fingerprints(array $documents): array
    {
        return array_map(static fn(array $document): array => [$document['size'], $document['crc']], $documents);
    }

    private function unsigned(int $crc): int
    {
        return $crc & 0xFFFFFFFF;
    }

    /** Keeps the newest 14 archives, and the newest of each month for the last 12 months that have one. */
    private function removeOld(): int
    {
        $archives = $this->archives();
        $keep = array_slice($archives, 0, self::KEEP_NEWEST);
        $months = [];
        foreach ($archives as $archive) {
            $months[substr(basename($archive), strlen(self::PREFIX), 7)] ??= $archive;
        }
        $keep = array_merge($keep, array_slice(array_values($months), 0, self::KEEP_MONTHS));
        $removed = 0;
        foreach (array_diff($archives, $keep) as $archive) {
            if (@unlink($archive)) {
                @unlink($archive . '.sha256');
                $removed++;
            }
        }
        return $removed;
    }
}
