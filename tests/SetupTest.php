<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Requirement\RequirementCatalogue;
use QualitySystem\Domain\Setup\SetupRules;
use QualitySystem\Services\SetupService;

final class SetupTest extends TestCase
{
    private const VALID = ['institution_name' => 'A', 'college_name' => 'B', 'department_name' => 'C', 'program_name' => 'D', 'program_code' => '', 'qualification_level' => 'Master', 'time_zone' => 'Asia/Riyadh', 'label' => '2026-2027', 'starts_on' => '2026-08-23', 'ends_on' => '2027-07-01', 'full_name' => 'E', 'email' => 'e@invalid.test'];

    public function testFormRules(): void
    {
        $secret = str_repeat('x', SetupRules::SHORTEST_PASSWORD);
        self::assertSame([], SetupRules::problems(self::VALID, $secret, $secret));
        foreach (['institution_name' => '', 'email' => 'e', 'time_zone' => 'x', 'label' => '', 'ends_on' => '2026-01-01', 'qualification_level' => 'x'] as $field => $value) {
            self::assertCount(1, SetupRules::problems([$field => $value] + self::VALID, $secret, $secret), $field);
        }
        self::assertCount(1, SetupRules::problems(self::VALID, 'short', 'short'));
        self::assertCount(1, SetupRules::problems(self::VALID, $secret, $secret . 'y'));
    }

    public function testSetupCodeComesFromThePrivateConfiguration(): void
    {
        $folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qs' . bin2hex(random_bytes(6));
        mkdir($folder);
        $previous = getenv('QUALITY_CONFIG_DIR');
        try {
            putenv('QUALITY_CONFIG_DIR=' . $folder);
            self::assertFalse(SetupService::codeMatches(''));
            file_put_contents("$folder/application.php", '<?php return ["setup_code_hash" => "' . hash('sha256', 'ab12cd34') . '"];');
            self::assertTrue(SetupService::codeMatches(' AB12-CD34 '));
            self::assertFalse(SetupService::codeMatches('ab12cd35'));
            self::assertFalse(SetupService::codeMatches(''));
        } finally {
            putenv($previous === false ? 'QUALITY_CONFIG_DIR' : 'QUALITY_CONFIG_DIR=' . $previous);
            @unlink("$folder/application.php");
            rmdir($folder);
        }
    }

    public function testBaselineIsCompleteAndCarriesNoRecords(): void
    {
        $root = dirname(__DIR__);
        $structure = require $root . '/database/baseline/structure.php';
        foreach ($structure['migrations'] as $name) self::assertFileExists("$root/database/migrations/$name.php");
        foreach ($structure['tables'] as $table => $sql) {
            self::assertStringContainsString("TABLE `$table` (", $sql);
            self::assertStringNotContainsString(' AUTO_INCREMENT=', $sql);
        }
        $codes = array_merge(...array_map(static fn(array $item): array => array_map('strval', array_keys($item['criteria'])), require $root . '/database/baseline/criteria.php'));
        self::assertCount(48, array_unique($codes));
        foreach (RequirementCatalogue::requirements() as $item) self::assertContains($item['criterion'], $codes);
    }

    public function testNoUniversityOrServerPathIsBuiltIn(): void
    {
        $root = dirname(__DIR__);
        foreach ([...glob("$root/*.php"), ...glob("$root/app/*/*.php"), ...glob("$root/app/*/*/*.php"), ...glob("$root/templates/*/*.php"), ...glob("$root/database/baseline/*.php")] as $file) {
            $source = (string)file_get_contents($file);
            self::assertDoesNotMatchRegularExpression('/Umm Al|Qura|أم القرى|Health Promotion|\bHPE\b/iu', $source, $file);
            self::assertDoesNotMatchRegularExpression('/[\'"][A-Z]:\\\\{1,2}quality_system_(config|storage)\\\\[^\'"]*\.php/i', $source, $file);
        }
    }

    public function testBothLanguagesHaveTheSameTexts(): void
    {
        $arabic = require dirname(__DIR__) . '/app/Lang/ar.php';
        $english = require dirname(__DIR__) . '/app/Lang/en.php';
        self::assertSame([], array_diff_key($arabic, $english));
        self::assertSame([], array_diff_key($english, $arabic));
        preg_match_all("/renderNavLink\('[^']+','(\w+)'\)|navText\('(\w+)'\)/", (string)file_get_contents(dirname(__DIR__) . '/nav.php'), $found);
        $keys = array_filter([...$found[1], ...$found[2]]);
        self::assertGreaterThan(40, count($keys));
        foreach ($keys as $key) self::assertArrayHasKey('nav_' . $key, $arabic);
    }
}
