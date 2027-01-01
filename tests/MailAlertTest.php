<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Mail\MailRules as Rules;
use QualitySystem\Support\MailMessage;

final class MailAlertTest extends TestCase
{
    private const GOOD = ['host' => 'smtp.example.edu', 'port' => '587', 'security' => 'tls', 'username' => 'quality', 'mail_password' => 'x y', 'from_address' => 'quality@example.edu', 'from_name' => 'الجودة', 'language' => 'ar', 'send_days' => ['4', '0', '0'], 'send_hour' => '7', 'is_enabled' => '1'];

    private function problems(array $more, bool $kept = false): array
    {
        return array_column(Rules::read($more + self::GOOD, $kept)[2], 0);
    }

    public function testSettingsAreChecked(): void
    {
        [$values, $password, $problems] = Rules::read(self::GOOD, false);
        self::assertSame([], $problems);
        self::assertSame(['0,4', 7, 587, 'x y'], [$values['send_days'], $values['send_hour'], $values['port'], $password]);
        foreach (['error_mail_host' => ['host' => 'https://smtp.example.edu'], 'error_mail_port' => ['port' => '70000'], 'error_mail_security' => ['security' => 'x'], 'error_mail_from' => ['from_address' => "a@b.edu\r\nBcc: c@d.edu"], 'error_mail_from_name' => ['from_name' => "a\r\nBcc: c@d.edu"], 'error_mail_language' => ['language' => 'fr'], 'error_mail_days' => ['send_days' => ['7', 'x', ['1']]], 'error_mail_hour' => ['send_hour' => '24'], 'error_mail_platform' => ['platform_address' => 'https://localhost/'], 'error_mail_pair' => ['mail_password' => ''], 'error_mail_open' => ['security' => 'none'], 'error_mail_incomplete' => ['from_address' => '']] as $problem => $change) self::assertSame([$problem], $this->problems($change), $problem);
        self::assertSame(['error_mail_pair'], $this->problems(['username' => '']));
        self::assertSame([], $this->problems(['mail_password' => ''], true));
        self::assertSame([], $this->problems(['security' => 'none', 'username' => '', 'mail_password' => '', 'host' => '10.0.0.5']));
        self::assertSame([], $this->problems(['platform_address' => 'https://quality.example.edu']));
    }

    public function testSendingDaysAndWeeks(): void
    {
        $settings = ['send_days' => '0,1,2,3,4', 'send_hour' => 7];
        // 2027-01-03 is a Sunday and 2027-01-01 a Friday.
        foreach (['2027-01-03 06:59' => false, '2027-01-03 07:00' => true, '2027-01-03 23:59' => true, '2027-01-01 09:00' => false] as $at => $due) self::assertSame($due, Rules::isTime($settings, new DateTimeImmutable($at)), $at);
        $wednesday = new DateTimeImmutable('2027-01-06 08:00');
        self::assertSame('2027-01-03', Rules::weekStart($wednesday));
        self::assertTrue(Rules::wants('week', '2027-01-02', $wednesday));
        self::assertFalse(Rules::wants('week', '2027-01-03', $wednesday));
        self::assertTrue(Rules::wants('week', null, $wednesday));
        self::assertTrue(Rules::wants('days', '2027-01-05', $wednesday));
        self::assertFalse(Rules::wants('off', null, $wednesday));
    }

    public function testHeadersCannotBeInjectedAndArabicSurvives(): void
    {
        $subject = str_repeat('منصة الجودة: أعمال ', 8);
        $message = MailMessage::build('quality@example.edu', "الجودة\r\nBcc: x@example.edu", 'a@example.edu', $subject, 'نص', '<p>نص</p>');
        [$head] = explode("\r\n\r\n", $message, 2);
        self::assertStringNotContainsString('Bcc:', $head);
        foreach (explode("\r\n", $head) as $line) self::assertLessThanOrEqual(90, strlen($line));
        self::assertSame(1, preg_match('/^Subject: ((?:.*\r\n )*.*)$/m', $head, $found));
        self::assertSame($subject, iconv_mime_decode(rtrim($found[1]), 0, 'UTF-8'));
        self::assertDoesNotMatchRegularExpression('/(?<!\r)\n/', $message);
    }

    public function testEveryProblemHasText(): void
    {
        $root = dirname(__DIR__) . '/app/';
        $source = implode('', array_map('file_get_contents', [$root . 'Domain/Mail/MailRules.php', $root . 'Services/SmtpClient.php', $root . 'Services/MailSettingsService.php', $root . 'Services/MailAlertService.php']));
        preg_match_all("/'((?:error_)?mail_\w+)'/", $source . file_get_contents(dirname(__DIR__) . '/templates/mail/digest.php'), $keys);
        foreach (['ar', 'en'] as $language) {
            $texts = require $root . "Lang/$language.php";
            foreach (array_diff($keys[1], ['mail_settings', 'mail_password', 'mail_tries', 'mail_settings_refused', 'mail_settings_saved', 'mail_test_sent', 'mail_content_failed', 'mail_refused', 'mail_server_failed', 'mail_']) as $key) self::assertArrayHasKey($key, $texts);
            foreach (Rules::RHYTHMS as $rhythm) self::assertArrayHasKey("mail_rhythm_$rhythm", $texts);
        }
    }
}
