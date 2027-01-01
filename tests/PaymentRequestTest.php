<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Payment\PaymentRequestRules as Rules;
use QualitySystem\Domain\Payment\PaymentRules;

final class PaymentRequestTest extends TestCase
{
    public function testAmountsAreCountedInTheSmallestUnit(): void
    {
        foreach ([['1', 'SAR', 100], ['1500.5', 'SAR', 150050], ['0.29', 'SAR', null], ['1.005', 'SAR', null], ['1.005', 'KWD', 1005], ['٢٥٠٫٧٥', 'SAR', 25075], ['1,500', 'SAR', null], ['-5', 'SAR', null], ['1e3', 'SAR', null], ['', 'SAR', null], ['4.35', 'SAR', 435]] as [$typed, $currency, $minor]) self::assertSame($minor, Rules::minor($typed, $currency), "$typed $currency");
        self::assertSame('1,234,567.05 SAR', Rules::format(123456705, 'SAR'));
        self::assertSame('1.005 KWD', Rules::format(1005, 'KWD'));
        self::assertSame('100.00 SAR', Rules::format(10000, 'SAR'));
    }

    public function testPaidNeverGoesBackToUnpaid(): void
    {
        foreach (['initiated', 'failed', 'expired', 'canceled', 'on_hold'] as $late) self::assertSame('paid', Rules::next('paid', $late));
        self::assertSame('refunded', Rules::next('paid', 'refunded'));
        self::assertSame('refunded', Rules::next('refunded', 'initiated'));
        self::assertSame('paid', Rules::next('expired', 'paid'));
        self::assertSame('paid', Rules::next('failed', 'paid'));
    }

    public function testEveryStateAndProblemHasText(): void
    {
        $source = file_get_contents(dirname(__DIR__) . '/app/Services/MoyasarClient.php') . file_get_contents(dirname(__DIR__) . '/app/Services/PaymentRequestService.php');
        preg_match_all("/'(error_pay_\w+)'/", $source, $keys);
        foreach (['ar', 'en'] as $language) {
            $texts = require dirname(__DIR__) . "/app/Lang/$language.php";
            foreach ([...Rules::STATUSES, 'not_created'] as $status) { self::assertArrayHasKey("pay_$status", $texts); self::assertArrayHasKey("pay_say_$status", $texts); }
            foreach ($keys[1] as $key) self::assertArrayHasKey($key, $texts);
        }
    }

    public function testMoyasarKeysAndAddressAreChecked(): void
    {
        $problems = static fn(array $more): array => array_column(PaymentRules::read($more + ['provider' => 'moyasar', 'mode' => 'test', 'currency' => 'SAR'], [])[2], 0);
        self::assertSame(['error_payment_key_moyasar'], $problems(['test_secret_key' => 'abc']));
        self::assertSame([], $problems(['test_secret_key' => 'sk_test_abc', 'public_address' => 'https://quality.example.edu']));
        foreach (['https://localhost', 'http://quality.example.edu', 'x'] as $address) self::assertSame(['error_payment_address'], $problems(['public_address' => $address]));
    }
}
