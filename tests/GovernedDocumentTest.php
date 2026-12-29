<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\GovernedDocument\DocumentTemplates;
use QualitySystem\Domain\GovernedDocument\DocumentText;
use QualitySystem\Domain\GovernedDocument\DocumentWorkflow;
use QualitySystem\Domain\GovernedDocument\VersionDiff;
use QualitySystem\Security\PermissionMatrix;
use QualitySystem\Services\GovernedDocumentService;
use QualitySystem\Support\WordDocument;

final class GovernedDocumentTest extends TestCase
{
    public function testAVersionCannotSkipReviewOrCommittee(): void
    {
        self::assertSame('In Review', DocumentWorkflow::next('submit', 'Draft'));
        self::assertSame('Ready for Committee', DocumentWorkflow::next('endorse', 'In Review'));
        self::assertSame('Approved', DocumentWorkflow::next('approve', 'Ready for Committee'));
        self::assertSame('Published', DocumentWorkflow::next('publish', 'Approved'));
        foreach ([['approve', 'Draft'], ['approve', 'In Review'], ['publish', 'Draft'], ['publish', 'Ready for Committee'], ['return', 'Approved'], ['submit', 'Published'], ['unknown', 'Draft']] as [$action, $status]) {
            self::assertNull(DocumentWorkflow::next($action, $status), "$action from $status");
        }
    }

    public function testQuorumNeedsMoreThanTheCommitteePercentage(): void
    {
        self::assertSame(5, DocumentWorkflow::requiredAttendance(8, 50));
        self::assertSame(4, DocumentWorkflow::requiredAttendance(7, 50));
        self::assertSame(6, DocumentWorkflow::requiredAttendance(6, 100));
        self::assertSame(1, DocumentWorkflow::requiredAttendance(0, 50));
    }

    public function testVersionNumbersAndReviewDates(): void
    {
        self::assertSame([2, 0], DocumentWorkflow::nextVersion(1, 3, 'Major'));
        self::assertSame([1, 4], DocumentWorkflow::nextVersion(1, 3, 'Minor'));
        self::assertSame('2027-02-28', DocumentWorkflow::reviewDate('2027-01-31', 1));
        self::assertSame('2028-12-15', DocumentWorkflow::reviewDate('2026-12-15', 24));
    }

    public function testContentHashChangesWithAnyApprovedPart(): void
    {
        $sections = [['heading' => 'أ', 'body' => 'ب']];
        $hash = DocumentWorkflow::contentHash('عنوان', $sections, null);
        self::assertSame($hash, DocumentWorkflow::contentHash('عنوان', $sections, null));
        self::assertNotSame($hash, DocumentWorkflow::contentHash('عنوان 2', $sections, null));
        self::assertNotSame($hash, DocumentWorkflow::contentHash('عنوان', [['heading' => 'أ', 'body' => 'ج']], null));
        self::assertNotSame($hash, DocumentWorkflow::contentHash('عنوان', $sections, 'file'));
    }

    public function testTextIsEscapedAndStructured(): void
    {
        $html = DocumentText::html("<script>x</script>\n- أول\n- ثان\n\n١. خطوة\n| البند | المسؤول |\n|---|---|\n| أ | ب |");
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('<ul><li>أول</li><li>ثان</li></ul>', $html);
        self::assertStringContainsString('<ol><li>خطوة</li></ol>', $html);
        self::assertStringContainsString('<tr><th>البند</th><th>المسؤول</th></tr><tr><td>أ</td><td>ب</td></tr>', $html);
    }

    public function testComparisonFindsAddedRemovedAndChangedSections(): void
    {
        $old = [['heading' => 'Purpose', 'body' => "a\nb\nc"], ['heading' => 'Old', 'body' => 'x'], ['heading' => 'Same', 'body' => 'y']];
        $new = [['heading' => ' purpose', 'body' => "a\nB\nc"], ['heading' => 'Same', 'body' => 'y'], ['heading' => 'New', 'body' => 'z']];
        self::assertSame(['changed', 'same', 'added', 'removed'], array_column(VersionDiff::sections($old, $new), 'status'));
        self::assertSame([['=', 'a'], ['-', 'b'], ['+', 'B'], ['=', 'c']], VersionDiff::lines("a\nb\nc", "a\nB\nc"));
    }

    public function testRolesFollowTheGovernanceCycle(): void
    {
        $allows = static fn(string $role, string $action): bool => PermissionMatrix::allows($role, 'governed_documents', $action);
        self::assertTrue($allows('Faculty', 'view'));
        self::assertFalse($allows('Faculty', 'drafts'));
        self::assertFalse($allows('Reviewer', 'update'));
        self::assertTrue($allows('Reviewer', 'review'));
        self::assertFalse($allows('Program Leader', 'approve'));
        self::assertFalse(GovernedDocumentService::canChange('Program Leader', ['program_specification_id' => null]));
        self::assertTrue(GovernedDocumentService::canChange('Program Leader', ['program_specification_id' => 5]));
    }

    public function testBothLanguagesHaveTheSameTextsAndEveryUsedKey(): void
    {
        $root = dirname(__DIR__);
        $ar = require $root . '/app/Lang/ar.php';
        $en = require $root . '/app/Lang/en.php';
        self::assertSame(array_keys($ar), array_keys($en));
        foreach ($ar as $key => $text) {
            preg_match_all('/\{\w+\}/', $text, $a);
            preg_match_all('/\{\w+\}/', $en[$key], $b);
            self::assertEqualsCanonicalizing($a[0], $b[0], $key);
        }
        $source = '';
        foreach (array_merge(glob($root . '/templates/governed_documents/*.php') ?: [], glob($root . '/app/Services/GovernedDocument*.php') ?: [], [$root . '/app/Controllers/GovernedDocumentController.php']) as $file) $source .= file_get_contents($file);
        preg_match_all('/(?:\$t|->get)\(\'([a-z_]+)\'[,)]/', $source, $direct);
        preg_match_all('/\'(error_[a-z_]+)\'/', $source, $errors);
        $used = array_unique(array_merge($direct[1], $errors[1]));
        self::assertGreaterThan(80, count($used));
        self::assertSame([], array_values(array_diff($used, array_keys($ar))));
    }

    public function testTemplatesAreBilingualAndNotTiedToOneInstitution(): void
    {
        $ar = DocumentTemplates::all('ar');
        $en = DocumentTemplates::all('en');
        self::assertGreaterThanOrEqual(10, count($ar));
        foreach ($ar as $key => $template) {
            self::assertContains($template['type'], DocumentWorkflow::TYPES);
            self::assertCount(count($template['sections']), $en[$key]['sections']);
        }
        self::assertDoesNotMatchRegularExpression('/أم القرى|Qura|Health Promotion/u', json_encode([$ar, $en], JSON_UNESCAPED_UNICODE));
    }

    public function testWordFileIsValidXmlAndRightToLeft(): void
    {
        $word = new WordDocument(true, 'سياسة & <اختبار>', 'رأس', 'صفحة');
        $word->heading('الغرض');
        $word->items(['أول', 'ثان'], true);
        $word->paragraph('القرار 8/1447 في Program Council');
        $word->table([['البند', 'المسؤول'], ['أ', "ب\x01"]]);
        $file = tempnam(sys_get_temp_dir(), 'w');
        file_put_contents($file, $word->bytes());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file));
        for ($i = 0; $i < $zip->numFiles; $i++) self::assertNotFalse(simplexml_load_string((string)$zip->getFromIndex($i)), (string)$zip->getNameIndex($i));
        $xml = (string)$zip->getFromName('word/document.xml');
        $zip->close();
        unlink($file);
        self::assertStringContainsString('<w:bidiVisual/>', $xml);
        self::assertStringContainsString('<w:rtl/>', $xml);
        self::assertStringContainsString('الغرض', $xml);
        self::assertStringContainsString('<w:r><w:t xml:space="preserve">8/1447</w:t></w:r>', $xml);
        self::assertStringContainsString('<w:r><w:t xml:space="preserve">Program Council</w:t></w:r>', $xml);
    }
}
