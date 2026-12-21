<?php

declare(strict_types=1);

namespace Tests\Unit\Services\CodeBridge;

use App\Services\CodeBridge\TenantEliteControlPolicyService;
use PHPUnit\Framework\TestCase;

final class TenantEliteControlPolicyServiceTest extends TestCase
{
    public function test_allows_same_tenant_admin_device_pause(): void
    {
        $service = new TenantEliteControlPolicyService;

        $decision = $service->evaluateAction(
            ['tenant_id' => 'tenant-alpha', 'role' => 'tenant_admin'],
            ['tenant_id' => 'tenant-alpha'],
            'device.pause',
            ['max_concurrent_jobs' => 8, 'max_lease_minutes' => 20, 'allow_write_lanes' => true],
        );

        $this->assertTrue($decision['allowed']);
        $this->assertSame('ALLOWED', $decision['reason_code']);
        $this->assertSame('tenant_control', $decision['scope']);
        $this->assertTrue($decision['audit_required']);
        $this->assertSame(8, $decision['effective_limits']['max_concurrent_jobs']);
        $this->assertSame(64, strlen($decision['policy_fingerprint']));
    }

    public function test_blocks_cross_tenant_customer_action(): void
    {
        $service = new TenantEliteControlPolicyService;

        $decision = $service->evaluateAction(
            ['tenant_id' => 'tenant-alpha', 'role' => 'tenant_admin'],
            ['tenant_id' => 'tenant-beta'],
            'device.read',
        );

        $this->assertFalse($decision['allowed']);
        $this->assertSame('CROSS_TENANT_FORBIDDEN', $decision['reason_code']);
        $this->assertSame('denied', $decision['scope']);
    }

    public function test_requires_break_glass_reason_for_cross_tenant_super_admin(): void
    {
        $service = new TenantEliteControlPolicyService;

        $denied = $service->evaluateAction(
            ['tenant_id' => 'kmj-owner', 'role' => 'super_admin', 'break_glass_reason' => 'short'],
            ['tenant_id' => 'tenant-beta'],
            'policy.override',
        );

        $this->assertFalse($denied['allowed']);
        $this->assertSame('BREAK_GLASS_REASON_REQUIRED', $denied['reason_code']);

        $allowed = $service->evaluateAction(
            ['tenant_id' => 'kmj-owner', 'role' => 'super_admin', 'break_glass_reason' => 'Incident #402 verified emergency containment'],
            ['tenant_id' => 'tenant-beta'],
            'policy.override',
        );

        $this->assertTrue($allowed['allowed']);
        $this->assertSame('super_admin_break_glass', $allowed['scope']);
        $this->assertTrue($allowed['audit_required']);
    }

    public function test_enforces_suspended_and_owner_locked_policies(): void
    {
        $service = new TenantEliteControlPolicyService;

        $suspended = $service->evaluateAction(
            ['tenant_id' => 'tenant-alpha', 'role' => 'tenant_admin'],
            ['tenant_id' => 'tenant-alpha'],
            'grant.revoke',
            ['tenant_suspended' => true, 'allow_write_lanes' => true],
        );

        $this->assertFalse($suspended['allowed']);
        $this->assertSame('TENANT_SUSPENDED', $suspended['reason_code']);
        $this->assertFalse($suspended['effective_limits']['allow_write_lanes']);

        $locked = $service->evaluateAction(
            ['tenant_id' => 'tenant-alpha', 'role' => 'owner'],
            ['tenant_id' => 'tenant-alpha'],
            'device.resume',
            ['owner_locked' => true],
        );

        $this->assertFalse($locked['allowed']);
        $this->assertSame('OWNER_POLICY_LOCKED', $locked['reason_code']);
    }

    public function test_sanitizes_sensitive_keys_in_audit_summary(): void
    {
        $service = new TenantEliteControlPolicyService;
        $decision = $service->evaluateAction(
            ['tenant_id' => 'tenant-alpha', 'role' => 'member'],
            ['tenant_id' => 'tenant-alpha'],
            'device.read',
        );

        $summary = $service->sanitizeAuditSummary($decision, [
            'device_id' => 'kmj-node-1',
            'api_token' => 'secret-token-value',
            'authorization_header' => 'Bearer xyz',
            'metadata' => ['nested' => true],
        ]);

        $this->assertSame('kmj-node-1', $summary['context']['device_id']);
        $this->assertSame('[REDACTED]', $summary['context']['api_token']);
        $this->assertSame('[REDACTED]', $summary['context']['authorization_header']);
        $this->assertSame('[COMPLEX_OMITTED]', $summary['context']['metadata']);
    }
}
