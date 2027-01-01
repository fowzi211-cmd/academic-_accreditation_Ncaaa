<?php

declare(strict_types=1);

namespace QualitySystem\Tests;

use PHPUnit\Framework\TestCase;
use QualitySystem\Domain\Payment\PaymentRules;
use QualitySystem\Domain\Portal\PortalRules;
use QualitySystem\Support\SecretBox;

final class PortalAndPaymentTest extends TestCase
{
    private const VALID = ['provider' => 'moyasar', 'mode' => 'test', 'currency' => 'SAR'];

    public function testOnlyPlainSecureAddressesAreListed(): void
    {
        self::assertSame('https://quality.example.edu', PortalRules::address('https://Quality.example.edu/'));
        self::assertSame('https://example.edu:8443/quality', PortalRules::address('https://example.edu:8443/quality/'));
        foreach (['', 'example.edu', 'http://example.edu', 'javascript:alert(1)', 'https://user:x@example.edu', 'https://example.edu/?next=x', 'https://example.edu/#x'] as $address) self::assertNull(PortalRules::address($address), $address);
    }

    public function testKeysMustFitTheirPlace(): void
    {
        $problems = static fn(array $more, array $kept = []): array => array_column(PaymentRules::read($more + self::VALID, $kept)[2], 0);
        self::assertSame([], $problems([]));
        self::assertSame(['error_payment_key_test'], $problems(['test_secret_key' => 'sk_live_1']));
        self::assertSame(['error_payment_key_live'], $problems(['live_secret_key' => 'sk_test_1']));
        self::assertSame(['error_payment_key_public'], $problems(['test_public_key' => 'sk_test_1']));
        self::assertSame(['error_payment_provider'], $problems(['provider' => '', 'test_secret_key' => 'x']));
        self::assertSame(['error_payment_incomplete'], $problems(['is_enabled' => '1']));
        self::assertSame(['error_payment_incomplete'], $problems(['is_enabled' => '1', 'mode' => 'live'], ['test_public_key' => true, 'test_secret_key' => true]));
        self::assertSame([], $problems(['is_enabled' => '1'], ['test_public_key' => true, 'test_secret_key' => true]));
    }

    public function testSecretsOpenOnlyWithTheSameKeyPurposeAndField(): void
    {
        $box = SecretBox::withKey('master', 'payment-settings');
        $sealed = $box->close('example-secret', 'test_secret_key');
        self::assertStringNotContainsString('example-secret', $sealed);
        self::assertNotSame($sealed, $box->close('example-secret', 'test_secret_key'));
        self::assertSame('example-secret', $box->open($sealed, 'test_secret_key'));
        self::assertNull($box->open($sealed, 'live_secret_key'));
        self::assertNull(SecretBox::withKey('master', 'other')->open($sealed, 'test_secret_key'));
        self::assertNull(SecretBox::withKey('another', 'payment-settings')->open($sealed, 'test_secret_key'));
        self::assertNull($box->open('v1:broken', 'test_secret_key'));
    }
}
