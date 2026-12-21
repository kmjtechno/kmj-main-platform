<?php

declare(strict_types=1);

namespace App\Services\Mail;

final class MailTransportDisabledReasonResolver
{
    /**
     * Resolve a safe, actionable mail transport status without exposing secrets or breaking stage isolation.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $viewer
     * @return array<string, mixed>
     */
    public function resolve(array $config, array $viewer = []): array
    {
        $stage = strtolower(trim((string) ($config['stage'] ?? 'staging')));
        $enabled = (bool) ($config['enabled'] ?? false);
        $hasHost = trim((string) ($config['host'] ?? '')) !== '';
        $hasCredentials = (bool) ($config['credentials_present'] ?? false);
        $dnsVerified = (bool) ($config['dns_verified'] ?? false);
        $stageIsolated = (bool) ($config['stage_isolated'] ?? ($stage !== 'production'));
        $isOwner = strtolower(trim((string) ($viewer['role'] ?? 'member'))) === 'super_admin'
            || (bool) ($viewer['is_owner'] ?? false);

        if ($stageIsolated && $stage !== 'production') {
            return $this->payload(
                status: 'disabled',
                reasonCode: 'STAGE_ISOLATION_ACTIVE',
                safeMessage: 'Outbound mail delivery is isolated in non-production environments to prevent accidental external sends.',
                ownerActionRequired: false,
                stageIsolationPreserved: true,
                setupSteps: $isOwner ? [
                    'Keep non-production outbound transport isolated.',
                    'Verify delivery receipts against the production mail health check before promoting.',
                ] : [],
            );
        }

        if (! $enabled) {
            return $this->payload(
                status: 'disabled',
                reasonCode: 'TRANSPORT_DISABLED_BY_POLICY',
                safeMessage: 'Outbound mail transport is currently disabled by owner policy.',
                ownerActionRequired: true,
                stageIsolationPreserved: true,
                setupSteps: $isOwner ? [
                    'Open Owner Mail Settings and confirm the approved SMTP/JMAP host configuration.',
                    'Verify SPF, DKIM, and DMARC records are active.',
                    'Enable outbound mail transport through the owner-only control toggle.',
                ] : [],
            );
        }

        if (! $hasHost || ! $hasCredentials) {
            return $this->payload(
                status: 'disabled',
                reasonCode: 'MISSING_TRANSPORT_CONFIGURATION',
                safeMessage: 'Outbound mail transport requires owner configuration before messages can be dispatched.',
                ownerActionRequired: true,
                stageIsolationPreserved: true,
                setupSteps: $isOwner ? [
                    'Configure the mail relay host and port in the server secret store.',
                    'Verify credential presence without exposing raw values in API responses.',
                    'Run the owner mail health probe to confirm readiness.',
                ] : [],
            );
        }

        if (! $dnsVerified) {
            return $this->payload(
                status: 'disabled',
                reasonCode: 'DOMAIN_AUTHENTICATION_PENDING',
                safeMessage: 'Outbound mail transport is paused until domain authentication records are verified.',
                ownerActionRequired: true,
                stageIsolationPreserved: true,
                setupSteps: $isOwner ? [
                    'Publish and verify SPF, DKIM, and DMARC DNS records for the sending domain.',
                    'Re-run the owner domain authentication check.',
                ] : [],
            );
        }

        return $this->payload(
            status: 'ready',
            reasonCode: 'TRANSPORT_READY',
            safeMessage: 'Outbound mail transport is configured and ready.',
            ownerActionRequired: false,
            stageIsolationPreserved: true,
            setupSteps: [],
        );
    }

    /**
     * @param  list<string>  $setupSteps
     * @return array<string, mixed>
     */
    private function payload(
        string $status,
        string $reasonCode,
        string $safeMessage,
        bool $ownerActionRequired,
        bool $stageIsolationPreserved,
        array $setupSteps,
    ): array {
        return [
            'status' => $status,
            'reason_code' => $reasonCode,
            'safe_message' => $safeMessage,
            'owner_action_required' => $ownerActionRequired,
            'stage_isolation_preserved' => $stageIsolationPreserved,
            'setup_workflow' => [
                'visible' => $setupSteps !== [],
                'owner_only' => true,
                'steps' => $setupSteps,
            ],
        ];
    }
}
