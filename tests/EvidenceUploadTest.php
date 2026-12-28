<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;

final class EvidenceUploadTest extends TestCase
{
    public function testUploadedFileIsStoredWhereTheDownloadLooksForIt(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__) . '/upload_file.php');
        self::assertStringContainsString("ensureStorageDirectory('uploads') . DIRECTORY_SEPARATOR", $source);
        self::assertStringContainsString('$targetPath = $uploadDir . $newFileName;', $source);
        self::assertStringContainsString('$relativePath = "uploads/" . $newFileName;', $source);
    }

    public function testCourseSpecificationProfileUsesItsLoadedRecord(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__) . '/course_specification_profile.php');
        self::assertDoesNotMatchRegularExpression('/\$spec\b/', $source);
    }
}
