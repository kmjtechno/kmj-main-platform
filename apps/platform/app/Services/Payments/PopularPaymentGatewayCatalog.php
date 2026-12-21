<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * Canonical catalog and fail-closed sandbox/signature verifier for popular
 * India and global payment gateways without enabling live charging.
 */
final class PopularPaymentGatewayCatalog
{
    public const PROVIDERS = [
        'razorpay',
        'cashfree',
        'stripe',
        'paypal',
        'phonepe',
        'payu',
    ];

    /**
     * @return list<array{
     *     id: string,
     *     name: string,
     *     region: 'india'|'global',
     *     currencies: list<string>,
     *     methods: list<string>,
     *     dashboard_url: string,
     *     docs_url: string,
     *     sandbox_key_prefix: string,
     *     live_charging_enabled: false
     * }>
     */
    public static function all(): array
    {
        return [
            [
                'id' => 'razorpay',
                'name' => 'Razorpay',
                'region' => 'india',
                'currencies' => ['INR', 'USD'],
                'methods' => ['UPI', 'Cards', 'NetBanking', 'Wallets'],
                'dashboard_url' => 'https://dashboard.razorpay.com/app/account-settings',
                'docs_url' => 'https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/',
                'sandbox_key_prefix' => 'rzp_test_',
                'live_charging_enabled' => false,
            ],
            [
                'id' => 'cashfree',
                'name' => 'Cashfree',
                'region' => 'india',
                'currencies' => ['INR'],
                'methods' => ['UPI', 'Cards', 'NetBanking', 'Instant Settlements'],
                'dashboard_url' => 'https://merchant.cashfree.com/merchant/pg#api-key',
                'docs_url' => 'https://www.cashfree.com/docs/payments/overview',
                'sandbox_key_prefix' => 'TEST',
                'live_charging_enabled' => false,
            ],
            [
                'id' => 'stripe',
                'name' => 'Stripe',
                'region' => 'global',
                'currencies' => ['USD', 'EUR', 'GBP', 'INR'],
                'methods' => ['Cards', 'Apple Pay', 'Google Pay', 'SEPA'],
                'dashboard_url' => 'https://dashboard.stripe.com/test/apikeys',
                'docs_url' => 'https://docs.stripe.com/payments/checkout',
                'sandbox_key_prefix' => 'pk_test_',
                'live_charging_enabled' => false,
            ],
            [
                'id' => 'paypal',
                'name' => 'PayPal',
                'region' => 'global',
                'currencies' => ['USD', 'EUR', 'GBP'],
                'methods' => ['PayPal Wallet', 'Global Cards'],
                'dashboard_url' => 'https://developer.paypal.com/dashboard/applications/sandbox',
                'docs_url' => 'https://developer.paypal.com/docs/checkout/',
                'sandbox_key_prefix' => 'A',
                'live_charging_enabled' => false,
            ],
            [
                'id' => 'phonepe',
                'name' => 'PhonePe',
                'region' => 'india',
                'currencies' => ['INR'],
                'methods' => ['UPI Intent', 'UPI QR', 'Cards'],
                'dashboard_url' => 'https://business.phonepe.com/login',
                'docs_url' => 'https://developer.phonepe.com/v1/docs/payment-gateway',
                'sandbox_key_prefix' => 'PGTEST',
                'live_charging_enabled' => false,
            ],
            [
                'id' => 'payu',
                'name' => 'PayU',
                'region' => 'india',
                'currencies' => ['INR'],
                'methods' => ['UPI', 'Cards', 'EMI', 'NetBanking'],
                'dashboard_url' => 'https://onboarding.payu.in/app/account',
                'docs_url' => 'https://docs.payu.in/docs/getting-started-with-payu-hosted-checkout',
                'sandbox_key_prefix' => 'gtKFFx',
                'live_charging_enabled' => false,
            ],
        ];
    }

    public static function isSupportedProvider(string $provider): bool
    {
        return in_array($provider, self::PROVIDERS, true);
    }

    public static function validateSandboxKey(string $provider, string $publicKey, string $secretKey): bool
    {
        $publicKey = trim($publicKey);
        $secretKey = trim($secretKey);

        if ($publicKey === '' || $secretKey === '' || strlen($publicKey) > 256 || strlen($secretKey) > 256) {
            return false;
        }

        return match ($provider) {
            'razorpay' => str_starts_with($publicKey, 'rzp_test_') && ! str_starts_with($publicKey, 'rzp_live_'),
            'cashfree' => ! str_contains(strtolower($publicKey), 'prod_live_'),
            'stripe' => str_starts_with($publicKey, 'pk_test_')
                && str_starts_with($secretKey, 'sk_test_')
                && ! str_starts_with($publicKey, 'pk_live_')
                && ! str_starts_with($secretKey, 'sk_live_'),
            'paypal' => strlen($publicKey) >= 16 && strlen($secretKey) >= 16,
            'phonepe' => strlen($publicKey) >= 6 && strlen($secretKey) >= 16,
            'payu' => strlen($publicKey) >= 6 && strlen($secretKey) >= 8,
            default => false,
        };
    }

    public static function verifyStripeWebhook(
        string $rawBody,
        string $signatureHeader,
        string $webhookSecret,
        int $nowTimestamp,
        int $toleranceSeconds = 300,
    ): bool {
        if ($rawBody === '' || strlen($rawBody) > 262144 || $webhookSecret === '' || $signatureHeader === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }
            if ($kv[0] === 't' && ctype_digit($kv[1])) {
                $timestamp = (int) $kv[1];
            } elseif ($kv[0] === 'v1' && preg_match('/\A[a-f0-9]{64}\z/D', $kv[1]) === 1) {
                $signatures[] = $kv[1];
            }
        }

        if ($timestamp === null || $signatures === [] || abs($nowTimestamp - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $webhookSecret);
        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    public static function verifyPhonePeWebhook(
        string $base64Payload,
        string $xVerifyHeader,
        string $saltKey,
        int $saltIndex = 1,
    ): bool {
        if ($base64Payload === '' || strlen($base64Payload) > 262144 || $saltKey === '' || $saltIndex < 1) {
            return false;
        }

        $expected = hash('sha256', $base64Payload.$saltKey).'###'.$saltIndex;

        return hash_equals($expected, trim($xVerifyHeader));
    }

    public static function verifyPayUHash(
        string $salt,
        string $status,
        string $email,
        string $firstName,
        string $productInfo,
        string $amount,
        string $txnid,
        string $merchantKey,
        string $receivedHash,
    ): bool {
        if ($salt === '' || $merchantKey === '' || $txnid === '' || preg_match('/\A[a-f0-9]{128}\z/D', $receivedHash) !== 1) {
            return false;
        }

        $payload = implode('|', [
            $salt,
            $status,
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
            $email,
            $firstName,
            $productInfo,
            $amount,
            $txnid,
            $merchantKey,
        ]);
        $expected = hash('sha512', $payload);

        return hash_equals($expected, $receivedHash);
    }
}
