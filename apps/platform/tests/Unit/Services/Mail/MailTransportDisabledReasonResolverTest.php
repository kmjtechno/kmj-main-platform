<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Mail;

use App\Services\Mail\MailTransportDisabledReasonResolver;
use PHPUnit\Framework\TestCase;

final class MailTransportDisabledReasonResolverTest extends TestCase
{
    public function test_preserves_stage_isolation_for_non_production_environments(): void
    {
        $resolver = new MailTransportDisabledReasonResolver;

        $result = $resolver->resolve(
            [
                'stage' => 'staging',
                'enabled' => true,
                'host' => 'mail.kmjtechno.com',
                'credentials_present' => true,
                'dns_verified' => true,
                'stage_isolated' => true,
            ],
            ['role' => 'member'],
        );

        $this->assertSame('disabled', $result['status']);
        $this->assertSame('STAGE_ISOLATION_ACTIVE', $result['reason_code']);
        $this->assertTrue($result['stage_isolation_preserved']);
        $this->assertFalse($result['setup_workflow']['visible']);
        $this->assertSame([], $result['setup_workflow']['steps']);
    }

    public function test_exposes_owner_only_setup_steps_when_disabled_by_policy(): void
    {
        $resolver = new MailTransportDisabledReasonResolver;

        $ownerView = $resolver->resolve(
            [
                'stage' => 'production',
                'enabled' => false,
                'host' => 'mail.kmjtechno.com',
                'credentials_present' => true,
                'dns_verified' => true,
                'stage_isolated' => false,
            ],
            ['role' => 'super_admin'],
        );

        $memberView = $resolver->resolve(
            [
                'stage' => 'production',
                'enabled' => false,
                'host' => 'mail.kmjtechno.com',
                'credentials_present' => true,
                'dns_verified' => true,
                'stage_isolated' => false,
            ],
            ['role' => 'member'],
        );

        $this->assertSame('TRANSPORT_DISABLED_BY_POLICY', $ownerView['reason_code']);
        $this->assertTrue($ownerView['owner_action_required']);
        $this->assertTrue($ownerView['setup_workflow']['visible']);
        $this->assertNotEmpty($ownerView['setup_workflow']['steps']);

        $this->assertSame('TRANSPORT_DISABLED_BY_POLICY', $memberView['reason_code']);
        $this->assertFalse($memberView['setup_workflow']['visible']);
        $this->assertSame([], $memberView['setup_workflow']['steps']);
    }

    public function test_reports_missing_configuration_without_leaking_secrets(): void
    {
        $resolver = new MailTransportDisabledReasonResolver;

        $result = $resolver->resolve(
            [
                'stage' => 'production',
                'enabled' => true,
                'host' => '',
                'credentials_present' => false,
                'dns_verified' => false,
                'stage_isolated' => false,
            ],
            ['is_owner' => true],
        );

        $this->assertSame('disabled', $result['status']);
        $this->assertSame('MISSING_TRANSPORT_CONFIGURATION', $result['reason_code']);
        $this->assertTrue($result['setup_workflow']['visible']);
        $this->assertTrue($result['setup_workflow']['owner_only']);
    }

    public function test_reports_ready_when_production_transport_is_fully_configured(): void
    {
        $resolver = new MailTransportDisabledReasonResolver;

        $result = $resolver->resolve(
            [
                'stage' => 'production',
                'enabled' => true,
                'host' => 'mail.kmjtechno.com',
                'credentials_present' => true,
                'dns_verified' => true,
                'stage_isolated' => false,
            ],
            ['role' => 'super_admin'],
        );

        $this->assertSame('ready', $result['status']);
        $this->assertSame('TRANSPORT_READY', $result['reason_code']);
        $this->assertFalse($result['owner_action_required']);
        $this->assertFalse($result['setup_workflow']['visible']);
    }
}
