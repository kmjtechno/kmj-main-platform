<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeUsageReceiptIngestor;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CodeBridgeUsageReceiptIngestorTest extends TestCase
{
    private static function b64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function signReceipt(array $payload, string $secretKey, string $kid = 'gw-2027-k1'): string
    {
        $header = ['alg' => 'EdDSA', 'kid' => $kid, 'typ' => 'KMJ-USAGE+JWT'];
        $signingInput = self::b64url(json_encode($header, JSON_THROW_ON_ERROR))
            .'.'.self::b64url(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = sodium_crypto_sign_detached($signingInput, $secretKey);

        return $signingInput.'.'.self::b64url($signature);
    }

    /**
     * @return array<string, mixed>
     */
    private static function makePayload(
        string $executionId,
        string $tenant,
        string $outcome,
        int $executedAt,
        string $periodUtc,
        bool $countable,
        string $toolName = 'read_file',
    ): array {
        return [
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => $executionId,
            'tenant' => $tenant,
            'device' => 'kmj-elite-main-platform',
            'tool_name' => $toolName,
            'outcome' => $outcome,
            'executed_at' => $executedAt,
            'period_utc' => $periodUtc,
            'countable' => $countable,
        ];
    }

    public function test_ingests_mixed_batch_with_dedup_and_period_scoping(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);

        $now = 1798790400; // 2027-01-01T08:00:00Z
        $prevMonth = 1798727400; // 2026-12-31T14:30:00Z

        $t1 = self::signReceipt(self::makePayload('exec-001', 'tenant_alpha', 'completed', $now, '2027-01', true), $sec);
        $t2 = self::signReceipt(self::makePayload('exec-002', 'tenant_alpha', 'completed_error', $now, '2027-01', true), $sec);
        $t3 = self::signReceipt(self::makePayload('exec-003', 'tenant_alpha', 'denied', $now, '2027-01', false), $sec);
        $t4 = self::signReceipt(self::makePayload('exec-004', 'tenant_alpha', 'transport_failed', $now, '2027-01', false), $sec);
        $tPrior = self::signReceipt(self::makePayload('exec-prior', 'tenant_alpha', 'completed', $now, '2027-01', true), $sec);
        $tOld = self::signReceipt(self::makePayload('exec-old', 'tenant_alpha', 'completed', $prevMonth, '2026-12', true), $sec);

        $summary = CodeBridgeUsageReceiptIngestor::ingestBatch(
            [$t1, $t1, $t2, $t3, $t4, $tPrior, $tOld],
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'pro',
            $now + 5,
            null,
            false,
            ['exec-prior'],
            100,
        );

        $this->assertSame('tenant_alpha', $summary['tenant']);
        $this->assertSame('pro', $summary['plan']);
        $this->assertSame('2027-01', $summary['period_utc']);
        $this->assertFalse($summary['meter_live']);
        $this->assertFalse($summary['self_hosted_unmetered']);
        $this->assertSame(7, $summary['receipts_verified']);
        $this->assertSame(2, $summary['countable_calls']);
        $this->assertSame(2, $summary['non_countable_calls']);
        $this->assertSame(2, $summary['deduplicated_calls']);
        $this->assertSame(1, $summary['out_of_period_calls']);
        $this->assertSame(['exec-001', 'exec-002', 'exec-003', 'exec-004', 'exec-old'], $summary['accepted_execution_ids']);
        $this->assertSame(102, $summary['quota']['used_calls']);
        $this->assertSame(250000, $summary['quota']['allowance_calls']);
        $this->assertSame(249898, $summary['quota']['remaining_calls']);
        $this->assertSame('ok', $summary['quota']['status']);
        $this->assertFalse($summary['quota']['overage_allowed']);
    }

    public function test_triggers_warning_at_80_percent_and_pause_at_100_without_overage(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798790400;

        $token = self::signReceipt(self::makePayload('exec-threshold', 'tenant_alpha', 'completed', $now, '2027-01', true), $sec);

        $warn = CodeBridgeUsageReceiptIngestor::ingestBatch(
            [$token],
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'community',
            $now,
            null,
            false,
            [],
            7999,
        );
        $this->assertSame('warning', $warn['quota']['status']);
        $this->assertTrue($warn['quota']['warning']);
        $this->assertFalse($warn['quota']['pause_hosted_execution']);
        $this->assertSame(2000, $warn['quota']['remaining_calls']);

        $paused = CodeBridgeUsageReceiptIngestor::ingestBatch(
            [$token],
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'pro',
            $now,
            null,
            false,
            [],
            249999,
        );
        $this->assertSame('exhausted', $paused['quota']['status']);
        $this->assertTrue($paused['quota']['pause_hosted_execution']);
        $this->assertFalse($paused['quota']['overage_allowed']);
        $this->assertFalse($paused['quota']['forced_upgrade']);
        $this->assertSame(0, $paused['quota']['remaining_calls']);
    }

    public function test_self_hosted_remains_unmetered_while_verifying_signatures(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798790400;

        $token = self::signReceipt(self::makePayload('exec-sh-1', 'tenant_self', 'completed', $now, '2027-01', true), $sec);

        $summary = CodeBridgeUsageReceiptIngestor::ingestBatch(
            [$token],
            ['gw-2027-k1' => $pub],
            'tenant_self',
            'community',
            $now,
            null,
            true,
            [],
            500000,
        );

        $this->assertTrue($summary['self_hosted_unmetered']);
        $this->assertSame('unmetered', $summary['quota']['status']);
        $this->assertNull($summary['quota']['allowance_calls']);
        $this->assertFalse($summary['quota']['pause_hosted_execution']);
        $this->assertSame(500001, $summary['quota']['used_calls']);
    }

    public function test_rejects_cross_tenant_injection_and_conflicting_replays(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798790400;

        $otherTenantToken = self::signReceipt(
            self::makePayload('exec-cross', 'tenant_beta', 'completed', $now, '2027-01', true),
            $sec,
        );

        try {
            CodeBridgeUsageReceiptIngestor::ingestBatch(
                [$otherTenantToken],
                ['gw-2027-k1' => $pub],
                'tenant_alpha',
                'pro',
                $now,
            );
            $this->fail('Expected cross-tenant rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_INGEST_TENANT_MISMATCH', $e->getMessage());
        }

        $first = self::signReceipt(
            self::makePayload('exec-dup', 'tenant_alpha', 'completed', $now, '2027-01', true, 'read_file'),
            $sec,
        );
        $conflicting = self::signReceipt(
            self::makePayload('exec-dup', 'tenant_alpha', 'completed', $now, '2027-01', true, 'edit_file'),
            $sec,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('USAGE_INGEST_REPLAY_CONFLICT');
        CodeBridgeUsageReceiptIngestor::ingestBatch(
            [$first, $conflicting],
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'pro',
            $now,
        );
    }
}
