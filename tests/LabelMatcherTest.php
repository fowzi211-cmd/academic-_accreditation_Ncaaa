<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Support\LabelMatcher;

final class LabelMatcherTest extends TestCase
{
    public function testArabicSpellingVariantsAreEqual(): void
    {
        self::assertSame(LabelMatcher::normalize('لجنة الإعتماد'), LabelMatcher::normalize('لَجنه  الاعتمـاد'));
        self::assertNotSame('', LabelMatcher::normalize('لجنة الجودة'));
    }

    public function testCodesIgnoreCasePunctuationAndDigitScript(): void
    {
        self::assertSame('cs401', LabelMatcher::normalize('CS-401'));
        self::assertSame('cs401', LabelMatcher::normalize('cs ٤٠١'));
    }

    public function testSimilarityComparesCharactersNotBytes(): void
    {
        $similarity = static fn(string $a, string $b): float => LabelMatcher::similarity(LabelMatcher::normalize($a), LabelMatcher::normalize($b));
        self::assertSame(100.0, $similarity('أحمد محمد', 'احمد محمد'));
        self::assertGreaterThanOrEqual(75, $similarity('مقدمة في البرمجة', 'مقدمة البرمجة'));
        self::assertLessThan(75, $similarity('لجنة الجودة', 'قسم الرياضيات'));
        self::assertSame(0.0, $similarity('ابت', 'سعد'));
        self::assertSame(0.0, $similarity('', ''));
    }

    public function testEnglishScoresAreUnchanged(): void
    {
        similar_text('introductiontoprogramming', 'programmingintroduction', $expected);
        self::assertSame($expected, LabelMatcher::similarity('introductiontoprogramming', 'programmingintroduction'));
    }
}
