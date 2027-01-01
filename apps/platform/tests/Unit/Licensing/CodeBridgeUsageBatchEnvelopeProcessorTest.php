<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeCustomerUsageViewContract;
use App\Services\Licensing\CodeBridge\CodeBridgeUsageBatchEnvelopeProcessor;
use App\Services\Licensing\CodeBridge\CodeBridgeUsageReceiptVerifier;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CodeBridgeUsageBatchEnvelopeProcessorTest extends TestCase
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

    public function test_processes_valid_gateway_envelope_end_to_end_into_customer_view(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798790400; // 2027-01-01T08:00:00Z

        $t1 = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-b1-001',
            'tenant' => 'tenant_alpha',
            'device' => 'kmj-elite-main-platform',
            'tool_name' => 'read_file',
            'outcome' => 'completed',
            'executed_at' => $now,
            'period_utc' => '2027-01',
            'countable' => true,
        ], $sec);

        $t2 = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-b1-002',
            'tenant' => 'tenant_alpha',
            'device' => 'kmj-elite-main-platform',
            'tool_name' => 'edit_file',
            'outcome' => 'denied',
            'executed_at' => $now + 2,
            'period_utc' => '2027-01',
            'countable' => false,
        ], $sec);

        $envelope = [
            'schema' => CodeBridgeUsageBatchEnvelopeProcessor::EXPECTED_SCHEMA,
            'batch_id' => 'batch-20270101-001',
            'tenant' => 'tenant_alpha',
            'kid' => 'gw-2027-k1',
            'flushed_at' => $now + 5,
            'meter_live' => false,
            'count' => 2,
            'tokens' => [$t1, $t2],
            'execution_ids' => ['exec-b1-001', 'exec-b1-002'],
        ];

        $result = CodeBridgeUsageBatchEnvelopeProcessor::process(
            $envelope,
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'pro',
            $now + 10,
            ['active_trial_ends_at' => $now + (10 * 86400)],
            null,
            false,
            [],
            [],
            10,
        );

        $this->assertSame('batch-20270101-001', $result['batch_id']);
        $this->assertSame('gw-2027-k1', $result['kid']);
        $this->assertSame(1, $result['ingested']['countable_calls']);
        $this->assertSame(1, $result['ingested']['non_countable_calls']);
        $this->assertSame(CodeBridgeCustomerUsageViewContract::SCHEMA, $result['customer_view']['schema']);
        $this->assertTrue($result['customer_view']['receipts_attested']);
        $this->assertSame(11, $result['customer_view']['usage']['used_calls']);
        $this->assertSame('active', $result['customer_view']['trial']['state']);
        $this->assertSame(10, $result['customer_view']['trial']['days_remaining']);
        $this->assertFalse($result['customer_view']['meter_live']);
    }

    public function test_rejects_duplicate_batch_live_meter_flag_and_future_flush(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $now = 1798790400;

        $baseEnvelope = [
            'schema' => CodeBridgeUsageBatchEnvelopeProcessor::EXPECTED_SCHEMA,
            'batch_id' => 'batch-dup-1',
            'tenant' => 'tenant_alpha',
            'kid' => 'gw-2027-k1',
            'flushed_at' => $now,
            'meter_live' => false,
            'count' => 0,
            'tokens' => [],
            'execution_ids' => [],
        ];

        try {
            CodeBridgeUsageBatchEnvelopeProcessor::process(
                $baseEnvelope,
                ['gw-2027-k1' => $pub],
                'tenant_alpha',
                'pro',
                $now,
                [],
                null,
                false,
                [],
                ['batch-dup-1'],
            );
            $this->fail('Expected duplicate batch rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_BATCH_DUPLICATE_ID', $e->getMessage());
        }

        try {
            CodeBridgeUsageBatchEnvelopeProcessor::process(
                [...$baseEnvelope, 'batch_id' => 'batch-live-1', 'meter_live' => true],
                ['gw-2027-k1' => $pub],
                'tenant_alpha',
                'pro',
                $now,
            );
            $this->fail('Expected unapproved live meter rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_BATCH_LIVE_METER_NOT_APPROVED', $e->getMessage());
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('USAGE_BATCH_FUTURE_TIMESTAMP');
        CodeBridgeUsageBatchEnvelopeProcessor::process(
            [
                ...$baseEnvelope,
                'batch_id' => 'batch-future-1',
                'flushed_at' => $now + CodeBridgeUsageReceiptVerifier::MAX_FUTURE_SKEW_SECONDS + 1,
            ],
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'pro',
            $now,
        );
    }

    public function test_rejects_manifest_mismatch_tenant_mismatch_and_count_mismatch(): void
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $sec = sodium_crypto_sign_secretkey($kp);
        $now = 1798790400;

        $t1 = self::signReceipt([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'execution_id' => 'exec-real-1',
            'tenant' => 'tenant_alpha',
            'device' => 'dev-1',
            'tool_name' => 'git_status',
            'outcome' => 'completed',
            'executed_at' => $now,
            'period_utc' => '2027-01',
            'countable' => true,
        ], $sec);

        try {
            CodeBridgeUsageBatchEnvelopeProcessor::process(
                [
                    'schema' => CodeBridgeUsageBatchEnvelopeProcessor::EXPECTED_SCHEMA,
                    'batch_id' => 'batch-manifest-1',
                    'tenant' => 'tenant_alpha',
                    'kid' => 'gw-2027-k1',
                    'flushed_at' => $now,
                    'meter_live' => false,
                    'count' => 1,
                    'tokens' => [$t1],
                    'execution_ids' => ['exec-forged-1'],
                ],
                ['gw-2027-k1' => $pub],
                'tenant_alpha',
                'pro',
                $now,
            );
            $this->fail('Expected manifest mismatch rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_BATCH_MANIFEST_MISMATCH', $e->getMessage());
        }

        try {
            CodeBridgeUsageBatchEnvelopeProcessor::process(
                [
                    'schema' => CodeBridgeUsageBatchEnvelopeProcessor::EXPECTED_SCHEMA,
                    'batch_id' => 'batch-tenant-1',
                    'tenant' => 'tenant_beta',
                    'kid' => 'gw-2027-k1',
                    'flushed_at' => $now,
                    'meter_live' => false,
                    'count' => 0,
                    'tokens' => [],
                    'execution_ids' => [],
                ],
                ['gw-2027-k1' => $pub],
                'tenant_alpha',
                'pro',
                $now,
            );
            $this->fail('Expected tenant mismatch rejection');
        } catch (DomainException $e) {
            $this->assertSame('USAGE_BATCH_TENANT_MISMATCH', $e->getMessage());
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('USAGE_BATCH_COUNT_MISMATCH');
        CodeBridgeUsageBatchEnvelopeProcessor::process(
            [
                'schema' => CodeBridgeUsageBatchEnvelopeProcessor::EXPECTED_SCHEMA,
                'batch_id' => 'batch-count-1',
                'tenant' => 'tenant_alpha',
                'kid' => 'gw-2027-k1',
                'flushed_at' => $now,
                'meter_live' => false,
                'count' => 2,
                'tokens' => [$t1],
                'execution_ids' => ['exec-real-1'],
            ],
            ['gw-2027-k1' => $pub],
            'tenant_alpha',
            'pro',
            $now,
        );
    }
}
