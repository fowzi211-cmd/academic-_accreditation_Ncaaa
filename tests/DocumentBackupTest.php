<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use QualitySystem\Support\DocumentBackup;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final class DocumentBackupTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qs-backup-' . bin2hex(random_bytes(6));
        foreach (['uploads/course', 'program_manuals', 'new_module', 'logs', 'temp_exports'] as $folder) mkdir($this->root . '/' . $folder, 0777, true);
        file_put_contents($this->root . '/uploads/course/توصيف المقرر.docx', random_bytes(5000));
        file_put_contents($this->root . '/program_manuals/manual.txt', str_repeat('text ', 500));
        file_put_contents($this->root . '/new_module/a.pdf', 'pdf');
        file_put_contents($this->root . '/logs/x.log', 'log');
        file_put_contents($this->root . '/temp_exports/t.docx', 'temp');
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        rmdir($this->root);
    }

    public function testEveryDocumentComesBackUnchanged(): void
    {
        $result = $this->backup()->run();
        self::assertTrue($result['created']);
        self::assertSame(3, $result['documents']);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($result['file']));
        foreach (['uploads/course/توصيف المقرر.docx', 'program_manuals/manual.txt', 'new_module/a.pdf'] as $name) {
            self::assertSame(file_get_contents($this->root . '/' . $name), $zip->getFromName($name), $name);
        }
        self::assertSame(4, $zip->numFiles, 'Three documents and the manifest, without logs, exports or older backups.');
        $zip->close();
        self::assertTrue($this->backup()->isIntact($result['file']));
    }

    public function testAnUnchangedStoreKeepsTheArchiveAndConfirmsIt(): void
    {
        $file = $this->backup()->run()['file'];
        touch($file, time() - 10 * 86400);
        $again = $this->backup()->run();
        clearstatcache();
        self::assertFalse($again['created']);
        self::assertSame($file, $again['file']);
        self::assertGreaterThan(time() - 60, filemtime($file));
    }

    public function testChangedDeletedOrDamagedContentMakesANewArchive(): void
    {
        $first = $this->backup()->run()['file'];
        file_put_contents($this->root . '/new_module/a.pdf', 'PDF');
        $second = $this->backup()->run();
        self::assertTrue($second['created'], 'Same size, other content');
        unlink($this->root . '/new_module/a.pdf');
        $third = $this->backup()->run();
        self::assertTrue($third['created']);
        self::assertFileExists($first, 'The archive that still has the deleted document stays.');
        file_put_contents($third['file'], 'x', FILE_APPEND);
        self::assertTrue($this->backup()->run()['created'], 'A damaged archive is not trusted');
        self::assertCount(4, $this->backup()->archives());
    }

    public function testOldArchivesAreThinnedAndOtherBackupsStay(): void
    {
        mkdir($this->root . '/backups');
        $name = fn(string $stamp): string => $this->root . '/backups/' . DocumentBackup::PREFIX . $stamp . '_02-00-00.zip';
        foreach (['2020-01-05', '2020-01-20', '2020-02-10'] as $day) file_put_contents($name($day), 'old');
        for ($day = 1; $day <= 20; $day++) file_put_contents($name(sprintf('2020-03-%02d', $day)), 'old');
        file_put_contents($this->root . '/backups/quality_system-20200101-020000.sql', 'sql');
        file_put_contents($this->root . '/backups/quality_system_files_backup_2020-01-01_02-00-00.zip', 'zip');
        self::assertGreaterThan(0, $this->backup()->run()['removed']);
        self::assertFileDoesNotExist($name('2020-01-05'));
        self::assertFileExists($name('2020-01-20'));
        self::assertFileExists($name('2020-02-10'));
        self::assertFileDoesNotExist($name('2020-03-07'));
        self::assertFileExists($name('2020-03-08'));
        self::assertFileExists($this->root . '/backups/quality_system-20200101-020000.sql');
        self::assertFileExists($this->root . '/backups/quality_system_files_backup_2020-01-01_02-00-00.zip');
    }

    public function testAMissingStoreFailsInsteadOfReportingSuccess(): void
    {
        $this->expectException(RuntimeException::class);
        (new DocumentBackup($this->root . '/missing', $this->root . '/backups'))->run();
    }

    public function testBackupPagesFindTheNewestFileByTime(): void
    {
        $old = $this->root . '/quality_system_database_backup_2026-05-24.sql';
        $new = $this->root . '/quality_system-20261229.sql';
        file_put_contents($old, 'a');
        file_put_contents($new, 'b');
        touch($old, time() - 86400);
        $files = [$old, $new];
        sortNewestFirst($files);
        self::assertSame([$new, $old], $files);
    }

    private function backup(): DocumentBackup
    {
        return new DocumentBackup($this->root, $this->root . DIRECTORY_SEPARATOR . 'backups');
    }
}
