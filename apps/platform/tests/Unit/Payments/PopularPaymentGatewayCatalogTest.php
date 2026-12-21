<?php

declare(strict_types=1);

namespace Tests\Unit\Payments;

use App\Services\Payments\PopularPaymentGatewayCatalog;
use PHPUnit\Framework\TestCase;

final class PopularPaymentGatewayCatalogTest extends TestCase
{
    public function test_catalog_exposes_all_six_popular_gateways_with_live_charging_locked(): void
    {
        $catalog = PopularPaymentGatewayCatalog::all();
        $ids = array_column($catalog, 'id');

        self::assertSame(['razorpay', 'cashfree', 'stripe', 'paypal', 'phonepe', 'payu'], $ids);
        foreach ($catalog as $gateway) {
            self::assertFalse($gateway['live_charging_enabled']);
            self::assertStringStartsWith('https://', $gateway['dashboard_url']);
            self::assertStringStartsWith('https://', $gateway['docs_url']);
            self::assertNotEmpty($gateway['currencies']);
            self::assertNotEmpty($gateway['methods']);
        }
    }

    public function test_sandbox_key_validation_rejects_live_stripe_and_razorpay_keys(): void
    {
        self::assertTrue(PopularPaymentGatewayCatalog::validateSandboxKey('stripe', 'pk_test_123456', 'sk_test_123456'));
        self::assertFalse(PopularPaymentGatewayCatalog::validateSandboxKey('stripe', 'pk_live_123456', 'sk_live_123456'));
        self::assertTrue(PopularPaymentGatewayCatalog::validateSandboxKey('razorpay', 'rzp_test_123456', 'secret_123456'));
        self::assertFalse(PopularPaymentGatewayCatalog::validateSandboxKey('razorpay', 'rzp_live_123456', 'secret_123456'));
        self::assertTrue(PopularPaymentGatewayCatalog::validateSandboxKey('paypal', 'AZSandboxClientId123456', 'EZSandboxSecret123456'));
        self::assertTrue(PopularPaymentGatewayCatalog::validateSandboxKey('phonepe', 'PGTESTPAYUAT', '099eb0cd-02cf-4e2a-8aca-3e6c6aff0399'));
        self::assertTrue(PopularPaymentGatewayCatalog::validateSandboxKey('payu', 'gtKFFx', 'eCwWELxi'));
        self::assertFalse(PopularPaymentGatewayCatalog::validateSandboxKey('unknown', 'pk_test_123456', 'sk_test_123456'));
    }

    public function test_stripe_webhook_signature_verifies_valid_and_rejects_expired_or_tampered(): void
    {
        $body = '{"id":"evt_test_1","type":"checkout.session.completed"}';
        $secret = 'whsec_test_secret_value';
        $ts = 1797860000;
        $sig = hash_hmac('sha256', $ts.'.'.$body, $secret);
        $header = 't='.$ts.',v1='.$sig;

        self::assertTrue(PopularPaymentGatewayCatalog::verifyStripeWebhook($body, $header, $secret, $ts + 30));
        self::assertFalse(PopularPaymentGatewayCatalog::verifyStripeWebhook($body.'x', $header, $secret, $ts + 30));
        self::assertFalse(PopularPaymentGatewayCatalog::verifyStripeWebhook($body, $header, $secret, $ts + 600));
    }

    public function test_phonepe_and_payu_verifiers_enforce_exact_digests(): void
    {
        $b64 = base64_encode('{"code":"PAYMENT_SUCCESS"}');
        $salt = 'salt-key-uat-value';
        $xVerify = hash('sha256', $b64.$salt).'###1';

        self::assertTrue(PopularPaymentGatewayCatalog::verifyPhonePeWebhook($b64, $xVerify, $salt, 1));
        self::assertFalse(PopularPaymentGatewayCatalog::verifyPhonePeWebhook($b64, $xVerify, $salt, 2));

        $payuPayload = implode('|', [
            'eCwWELxi',
            'success',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            'buyer@example.com',
            'Asha',
            'KMJ OmniDesk Pro',
            '999.00',
            'TXN1001',
            'gtKFFx',
        ]);
        $payuHash = hash('sha512', $payuPayload);

        self::assertTrue(PopularPaymentGatewayCatalog::verifyPayUHash(
            'eCwWELxi',
            'success',
            'buyer@example.com',
            'Asha',
            'KMJ OmniDesk Pro',
            '999.00',
            'TXN1001',
            'gtKFFx',
            $payuHash,
        ));
        self::assertFalse(PopularPaymentGatewayCatalog::verifyPayUHash(
            'eCwWELxi',
            'success',
            'buyer@example.com',
            'Asha',
            'KMJ OmniDesk Pro',
            '1.00',
            'TXN1001',
            'gtKFFx',
            $payuHash,
        ));
    }
}
