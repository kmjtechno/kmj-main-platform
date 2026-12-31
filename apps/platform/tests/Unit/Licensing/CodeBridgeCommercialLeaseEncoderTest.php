<?php

declare(strict_types=1);

namespace Tests\Unit\Licensing;

use App\Services\Licensing\CodeBridge\CodeBridgeLeaseEncoder;
use App\Services\Licensing\Kslp\KslpSigner;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CodeBridgeCommercialLeaseEncoderTest extends TestCase
{
    private function signer(): KslpSigner
    {
        return new class implements KslpSigner
        {
            public function kid(): string
            {
                return 'cb-test-kid-1';
            }

            public function sign(string $message): string
            {
                return str_repeat('a', 64);
            }
        };
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function baseClaims(int $now, array $overrides = []): array
    {
        return array_merge([
            'v' => 1,
            'product' => 'KMJ_CODEBRIDGE',
            'tenant' => 'org-1',
            'device' => 'dev-1',
            'license_id' => 'lic-1',
            'activation_id' => 'act-1',
            'jti' => 'jti-1',
            'sequence' => 1,
            'iat' => $now - 10,
            'nbf' => $now - 10,
            'exp' => $now + 3600,
            'grace_until' => $now + 7200,
            'features' => ['read', 'write', 'execute'],
            'limits' => ['devices' => 1, 'concurrent_jobs' => 1],
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function decodePayload(string $token): array
    {
        $parts = explode('.', $token);
        $this->assertCount(3, $parts);
        $json = base64_decode(strtr($parts[1], '-_', '+/'), true);
        $this->assertIsString($json);

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_encodes_legacy_lease_without_plan_or_trial(): void
    {
        $now = 1800000000;
        $token = (new CodeBridgeLeaseEncoder)->encode($this->baseClaims($now), $this->signer(), $now);
        $payload = $this->decodePayload($token);

        $this->assertArrayNotHasKey('plan', $payload);
        $this->assertArrayNotHasKey('trial', $payload);
        $this->assertSame(['read', 'write', 'execute'], $payload['features']);
    }

    public function test_encodes_latest_pro_14day_trial_and_business_leases(): void
    {
        $now = 1800000000;
        $encoder = new CodeBridgeLeaseEncoder;

        $proToken = $encoder->encode($this->baseClaims($now, [
            'plan' => 'pro',
            'features' => ['read', 'write', 'execute', 'hosted_linking', 'extended_history'],
            'limits' => ['devices' => 3, 'concurrent_jobs' => 3],
            'trial' => [
                'started_at' => $now - 3600,
                'ends_at' => $now + (14 * 86400) - 3600,
                'converted' => false,
            ],
        ]), $this->signer(), $now);
        $proPayload = $this->decodePayload($proToken);
        $this->assertSame('pro', $proPayload['plan']);
        $this->assertFalse($proPayload['trial']['converted']);

        $businessToken = $encoder->encode($this->baseClaims($now, [
            'plan' => 'business',
            'features' => ['read', 'write', 'execute', 'enterprise_identity', 'audit_export'],
            'limits' => ['devices' => 50, 'concurrent_jobs' => 16],
        ]), $this->signer(), $now);
        $businessPayload = $this->decodePayload($businessToken);
        $this->assertSame('business', $businessPayload['plan']);
        $this->assertContains('enterprise_identity', $businessPayload['features']);
    }

    public function test_rejects_privilege_escalation_and_unscoped_premium_features(): void
    {
        $now = 1800000000;
        $encoder = new CodeBridgeLeaseEncoder;

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CODEBRIDGE_INVALID_PLAN_FEATURES');
        $encoder->encode($this->baseClaims($now, [
            'plan' => 'community',
            'features' => ['read', 'hosted_linking'],
        ]), $this->signer(), $now);
    }

    public function test_rejects_premium_features_without_plan(): void
    {
        $now = 1800000000;
        $encoder = new CodeBridgeLeaseEncoder;

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CODEBRIDGE_INVALID_FEATURES');
        $encoder->encode($this->baseClaims($now, [
            'features' => ['read', 'hosted_linking'],
        ]), $this->signer(), $now);
    }

    public function test_rejects_trial_exceeding_14_days(): void
    {
        $now = 1800000000;
        $encoder = new CodeBridgeLeaseEncoder;

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CODEBRIDGE_INVALID_TRIAL');
        $encoder->encode($this->baseClaims($now, [
            'plan' => 'pro',
            'features' => ['read', 'hosted_linking'],
            'trial' => [
                'started_at' => $now,
                'ends_at' => $now + CodeBridgeLeaseEncoder::MAX_TRIAL_DURATION_SECONDS + 1,
                'converted' => false,
            ],
        ]), $this->signer(), $now);
    }

    public function test_rejects_non_pro_trial(): void
    {
        $now = 1800000000;
        $encoder = new CodeBridgeLeaseEncoder;

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CODEBRIDGE_INVALID_TRIAL');
        $encoder->encode($this->baseClaims($now, [
            'plan' => 'team',
            'features' => ['read', 'team_policy'],
            'trial' => [
                'started_at' => $now,
                'ends_at' => $now + 86400,
                'converted' => false,
            ],
        ]), $this->signer(), $now);
    }
}
