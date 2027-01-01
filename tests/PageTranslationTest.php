<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Support\PageTranslation;

final class PageTranslationTest extends TestCase
{
    private function page(string $html): string
    {
        return (new PageTranslation(require dirname(__DIR__) . '/app/Lang/pages_ar.php'))->page($html);
    }

    public function testPageTurnsRightToLeftInArabic(): void
    {
        $page = $this->page("<!DOCTYPE html>\n<html>\n<head><title>Tasks</title></head><body><h1>\n  Evidence Items\n</h1></body></html>");
        self::assertStringContainsString('<html lang="ar" dir="rtl">', $page);
        self::assertStringNotContainsString('Evidence Items', $page);
        self::assertMatchesRegularExpression('/<h1>\n  \p{Arabic}[^<]*\n<\/h1>/u', $page);
    }

    public function testWhatTheFormSendsStaysTheSame(): void
    {
        $page = $this->page('<select name="status"><option>Pending</option><option selected>Completed</option><option value="Cancelled">Cancelled</option></select>');
        self::assertStringContainsString('<option value="Pending">', $page);
        self::assertStringContainsString('<option value="Completed" selected>', $page);
        self::assertStringContainsString('<option value="Cancelled">', $page);
        self::assertStringNotContainsString('>Pending<', $page);
    }

    public function testTypedTextIsNeverTranslated(): void
    {
        $fields = '<input type="text" name="title" value="Pending"><textarea name="notes">Pending</textarea><input type="submit" name="action" value="Delete">';
        self::assertSame($fields, $this->page($fields));
    }

    public function testScriptsCodeAndUnknownTextAreLeftAlone(): void
    {
        $html = '<script>var a = "Pending"; if (a < 1) {}</script><!-- Pending --><pre>Pending</pre><code>Pending</code><p>Something typed by a user</p>';
        self::assertSame($html, $this->page($html));
    }

    public function testHintsAndQuestionsAreTranslated(): void
    {
        $page = $this->page('<input name="a" placeholder="Optional"><form onsubmit="return confirm(\'Delete this row?\');"></form>');
        self::assertStringContainsString('placeholder="اختياري"', $page);
        self::assertStringContainsString("confirm('هل تريد حذف هذا الصف؟');", $page);
    }

    public function testNoQuestionBreaksTheScriptAroundIt(): void
    {
        foreach (require dirname(__DIR__) . '/app/Lang/pages_ar.php' as $english => $arabic) {
            if (str_ends_with($english, '?')) self::assertDoesNotMatchRegularExpression('/[\'"\\\\]/', $arabic, $english);
        }
    }

    public function testNumbersReturnToTheirPlaces(): void
    {
        $page = $this->page('<p>KPI count: 3. Expected at least 11 main KPIs.</p>');
        self::assertStringContainsString('عدد المؤشرات: 3. المتوقع 11', $page);
        self::assertStringContainsString('#5</h2>', $this->page('<h2>Course Reports #5</h2>'));
    }

    public function testEveryNumberHasAPlaceInArabic(): void
    {
        foreach (require dirname(__DIR__) . '/app/Lang/pages_ar.php' as $english => $arabic) {
            self::assertNotSame('', trim($arabic), $english);
            self::assertSame(substr_count($english, '#'), substr_count($arabic, '#'), $english);
        }
    }

    public function testStylesOfOldPagesAreMirrored(): void
    {
        $page = $this->page('<style>.a{margin-left:5px;text-align: right}</style><style data-logical>.b{left:0}</style>');
        self::assertStringContainsString('.a{margin-right:5px;text-align: left}', $page);
        self::assertStringContainsString('.b{left:0}', $page);
    }

    public function testStandardNames(): void
    {
        self::assertSame('المعيار 3 · الطلاب', RequirementCatalogue::standardName('Standard 3', 'Students', 'ar'));
        self::assertSame('Standard 3 · Students', RequirementCatalogue::standardName('Standard 3', 'Students', 'en'));
        self::assertSame('المعيار 6 · Own title', RequirementCatalogue::standardName('Standard 6', 'Own title', 'ar'));
    }
}
