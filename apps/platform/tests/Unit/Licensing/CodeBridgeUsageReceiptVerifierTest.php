<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeUsageReceiptVerifier;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CodeBridgeUsageReceiptVerifierTest extends TestCase
{
    private static function b64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $headerOverride
     */
    private static function signReceipt(array $payload, string $secretKey, string $kid = 'gw-2026-k1', ?array $headerOverride = null): string
    {
        $header = $headerOverride ?? ['alg' => 'EdDSA', 'kid' => $kid, 'typ' => 'KMJ-USAGE+JWT'];
        $signingInput = self::b64url(json_encode($header, JSON_THROW_ON_ERROR)).'.'.self::b64url(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = sodium_crypto_sign_detached($signingInput, $secretKey);

        return $signingInput.'.'.self::b64url($signature);
    }

    public function test_verifies_valid_signed_completed_and_denied_receipts(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798727400; // 2026-12-31T14:30:00Z

        $completedToken = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-20261231-001',
            'tenant' => 'tenant_alpha',
            'device' => 'kmj-elite-main-platform',
            'tool_name' => 'read_file',
            'outcome' => 'completed',
            'executed_at' => $now,
            'period_utc' => '2026-12',
            'countable' => true,
        ], $sec);

        $verified = CodeBridgeUsageReceiptVerifier::verify($completedToken, ['gw-2026-k1' => $pub], $now + 10);
        $this->assertSame('gw-2026-k1', $verified['kid']);
        $this->assertSame('exec-20261231-001', $verified['payload']['execution_id']);
        $this->assertSame('2026-12', $verified['payload']['period_utc']);
        $this->assertTrue($verified['payload']['countable']);

        $deniedToken = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-20261231-002',
            'tenant' => 'tenant_alpha',
            'device' => 'dev-1',
            'tool_name' => 'edit_file',
            'outcome' => 'denied',
            'executed_at' => $now,
            'period_utc' => '2026-12',
            'countable' => false,
        ], $sec);

        $denied = CodeBridgeUsageReceiptVerifier::verify($deniedToken, ['gw-2026-k1' => $pub], $now);
        $this->assertFalse($denied['payload']['countable']);
        $this->assertSame('denied', $denied['payload']['outcome']);
    }

    public function test_rejects_tampered_payload_wrong_key_and_unknown_kid(): void
    {
        $kp1 = sodium_crypto_sign_keypair();
        $pub1 = sodium_crypto_sign_publickey($kp1);
        $sec1 = sodium_crypto_sign_secretkey($kp1);

        $kp2 = sodium_crypto_sign_keypair();
        $pub2 = sodium_crypto_sign_publickey($kp2);
        $now = 1798727400;

        $token = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-003',
            'tenant' => 'tenant_alpha',
            'device' => 'dev-1',
            'tool_name' => 'git_status',
            'outcome' => 'completed_error',
            'executed_at' => $now,
            'period_utc' => '2026-12',
            'countable' => true,
        ], $sec1);

        [$h, $p, $s] = explode('.', $token);
        $tamperedPayload = json_decode(base64_decode(strtr($p, '-_', '+/')), true, 16, JSON_THROW_ON_ERROR);
        $tamperedPayload['countable'] = false;
        $tampered = $h.'.'.self::b64url(json_encode($tamperedPayload, JSON_THROW_ON_ERROR)).'.'.$s;

        try {
            CodeBridgeUsageReceiptVerifier::verify($tampered, ['gw-2026-k1' => $pub1], $now);
            $this->fail('Expected invalid signature on tampered payload');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_RECEIPT_INVALID_SIGNATURE', $e->getMessage());
        }

        try {
            CodeBridgeUsageReceiptVerifier::verify($token, ['gw-2026-k1' => $pub2], $now);
            $this->fail('Expected invalid signature on wrong public key');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_RECEIPT_INVALID_SIGNATURE', $e->getMessage());
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('USAGE_RECEIPT_UNKNOWN_KEY');
        CodeBridgeUsageReceiptVerifier::verify($token, ['other-kid' => $pub1], $now);
    }

    public function test_rejects_future_timestamp_and_mismatched_derived_claims(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798727400;

        $futureToken = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-004',
            'tenant' => 'tenant_alpha',
            'device' => 'dev-1',
            'tool_name' => 'git_status',
            'outcome' => 'completed',
            'executed_at' => $now + CodeBridgeUsageReceiptVerifier::MAX_FUTURE_SKEW_SECONDS + 1,
            'period_utc' => '2026-12',
            'countable' => true,
        ], $sec);

        try {
            CodeBridgeUsageReceiptVerifier::verify($futureToken, ['gw-2026-k1' => $pub], $now);
            $this->fail('Expected future timestamp rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_RECEIPT_FUTURE_TIMESTAMP', $e->getMessage());
        }

        $mismatchToken = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-005',
            'tenant' => 'tenant_alpha',
            'device' => 'dev-1',
            'tool_name' => 'read_file',
            'outcome' => 'denied',
            'executed_at' => $now,
            'period_utc' => '2026-12',
            'countable' => true,
        ], $sec);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('USAGE_RECEIPT_CLAIM_MISMATCH');
        CodeBridgeUsageReceiptVerifier::verify($mismatchToken, ['gw-2026-k1' => $pub], $now);
    }
}
