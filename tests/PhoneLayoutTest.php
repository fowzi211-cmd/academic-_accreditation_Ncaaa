<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;

final class PhoneLayoutTest extends TestCase
{
    public function testMenuBringsThePhoneLayoutOnlyToNarrowScreens(): void
    {
        $menu = (string)file_get_contents(dirname(__DIR__) . '/nav.php');
        self::assertMatchesRegularExpression('~<meta name="viewport" content="width=device-width~', $menu);
        self::assertMatchesRegularExpression('~href="/assets/phone\.css\?v=\d+" media="screen and \(max-width:760px\)"~', $menu);
        self::assertStringContainsString('src="/assets/phone.js?v=', $menu);
        // Pages with their own layout are left alone.
        foreach (explode("\n", (string)file_get_contents(dirname(__DIR__) . '/assets/phone.css')) as $line) {
            if (str_contains($line, '{')) self::assertMatchesRegularExpression('~^(\[dir=rtl\] )?body:not\(\.documents\)|^\.app-nav~', $line);
        }
    }
}
