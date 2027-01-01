<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Requirement\RequirementRules;
use QualitySystem\Domain\VisitFile\VisitFileRules;
use QualitySystem\Services\VisitFilePackage;
use QualitySystem\Services\VisitFileService;
use QualitySystem\Support\Translator;
use ZipArchive;

final class VisitFileTest extends TestCase
{
    public function testOnlyCheckedProofGoesIn(): void
    {
        self::assertNull(VisitFileRules::fileProblem('Accepted', 1));
        self::assertSame('unreviewed', VisitFileRules::fileProblem(null, 1));
        self::assertSame('returned', VisitFileRules::fileProblem('Returned', 2));
        self::assertSame('nofile', VisitFileRules::fileProblem('Accepted', 0));
        self::assertNull(VisitFileRules::documentProblem(true, true, '2027-01-01', '2027-01-01'));
        self::assertSame('expired', VisitFileRules::documentProblem(true, true, '2026-12-31', '2027-01-01'));
        self::assertSame('unpublished', VisitFileRules::documentProblem(true, false, null, '2027-01-01'));
        self::assertSame('unpublished', VisitFileRules::documentProblem(false, true, null, '2027-01-01'));
    }

    public function testNamesAreSafeInAZip(): void
    {
        self::assertSame('تقرير المقرر.pdf', VisitFileRules::safeName('تقرير المقرر.PDF'));
        self::assertSame('etc_passwd', VisitFileRules::safeName('../../etc/passwd'));
        self::assertSame('a_b.docx', VisitFileRules::safeName('a<>:"|?*b.docx'));
        self::assertSame('file.pdf', VisitFileRules::safeName('...pdf'));
        self::assertSame('file', VisitFileRules::safeName(''));
        self::assertSame(84, mb_strlen(VisitFileRules::safeName(str_repeat('ب', 300) . '.pdf')));
    }

    public function testInternalStatesStayInside(): void
    {
        foreach (RequirementRules::STATES as $state) self::assertContains(VisitFileRules::outsideState($state), ['complete', 'pending', 'not_applicable']);
        self::assertSame('pending', VisitFileRules::outsideState('returned'));
    }

    public function testZipLinksToItsFilesAndHidesInternalNotes(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'src');
        file_put_contents($source, 'proof');
        $row = ['standard_code' => '1', 'standard_title' => 'Management', 'substandard_code' => '1-0-1', 'title_ar' => 'خطة <b>', 'title_en' => 'Plan <b>', 'state' => 'complete', 'check' => null, 'not_applicable_reason' => null, 'owner_name' => 'OWNER', 'review_note' => 'NOTE'];
        $rows = [
            $row + ['proof' => [['title' => 'a', 'link' => null, 'problem' => null, 'entry' => '1/1-0-1/01 - خطة #1.pdf', 'size' => 5, 'path' => $source], ['title' => 'SECRET', 'link' => null, 'problem' => 'unreviewed']]],
            ['state' => 'missing'] + $row + ['proof' => []],
        ];
        $file = (new VisitFilePackage(new Translator('en')))->zip(['program_name' => 'P', 'program_code' => '9'], ['label' => '2026-2027'], $rows, [], ['visit-index.docx' => 'x']);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($file, ZipArchive::RDONLY));
        self::assertSame(3, $zip->numFiles);
        self::assertSame('proof', $zip->getFromName('1/1-0-1/01 - خطة #1.pdf'));
        $html = (string)$zip->getFromName('index.html');
        $zip->close();
        unlink($file);
        unlink($source);
        preg_match_all('/href="([^"]+)"/', $html, $links);
        self::assertSame(['visit-index.docx', '1/1-0-1/01 - خطة #1.pdf'], array_map('rawurldecode', $links[1]));
        self::assertStringContainsString('Plan &lt;b&gt;', $html);
        foreach (['OWNER', 'NOTE', 'SECRET', 'Missing'] as $inside) self::assertStringNotContainsString($inside, $html);
    }

    public function testAFileUsedTwiceIsIncludedOnce(): void
    {
        $proof = ['title' => 'a', 'problem' => null, 'entry' => '1/a.pdf', 'size' => 1];
        self::assertCount(1, VisitFileService::included([['proof' => [$proof]], ['proof' => [$proof]]]));
    }
}
