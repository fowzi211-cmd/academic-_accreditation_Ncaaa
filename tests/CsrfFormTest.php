<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;

final class CsrfFormTest extends TestCase
{
    public function testEveryPostFormSendsTheCsrfToken(): void
    {
        $root = dirname(__DIR__);
        $files = array_merge(glob($root . '/*.php') ?: [], glob($root . '/templates/*.php') ?: [], glob($root . '/templates/*/*.php') ?: []);
        $checked = 0;
        foreach ($files as $file) {
            // PHP blocks inside the tag may contain ">", so they are skipped as a unit.
            preg_match_all('~<form\b((?:<\?(?:php|=).*?\?>|[^>])*)>(.*?)</form>~is', (string)file_get_contents($file), $forms, PREG_SET_ORDER);
            foreach ($forms as $form) {
                if (!preg_match('/method\s*=\s*["\']?post/i', $form[1])) {
                    continue;
                }
                $checked++;
                self::assertMatchesRegularExpression('/csrf/i', $form[2], basename($file) . ' has a POST form without csrfField().');
            }
        }
        self::assertGreaterThan(100, $checked);
    }
}
