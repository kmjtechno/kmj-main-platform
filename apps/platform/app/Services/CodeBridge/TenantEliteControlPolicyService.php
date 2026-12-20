<?php

declare(strict_types=1);

namespace App\Services\CodeBridge;

final class TenantEliteControlPolicyService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_ACTIONS = [
        'device.read',
        'device.pause',
        'device.resume',
        'grant.revoke',
        'policy.override',
        'audit.export',
    ];

    /**
     * @var list<string>
     */
    private const SUPER_ADMIN_ONLY_ACTIONS = [
        'policy.override',
    ];

    /**
     * @var list<string>
     */
    private const SENSITIVE_KEY_FRAGMENTS = [
        'secret',
        'token',
        'password',
        'credential',
        'private_key',
        'authorization',
    ];

    /**
     * Evaluate whether an actor may execute a tenant-scoped ELITE control action.
     *
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $target
     * @param  array<string, mixed>  $policy
     * @return array<string, mixed>
     */
    public function evaluateAction(array $actor, array $target, string $action, array $policy = []): array
    {
        $normalizedAction = strtolower(trim($action));
        $actorTenantId = trim((string) ($actor['tenant_id'] ?? ''));
        $targetTenantId = trim((string) ($target['tenant_id'] ?? ''));
        $actorRole = strtolower(trim((string) ($actor['role'] ?? 'member')));
        $isSuperAdmin = $actorRole === 'super_admin';
        $isTenantAdmin = $actorRole === 'tenant_admin' || $actorRole === 'owner';
        $effectiveLimits = $this->resolveEffectiveLimits($policy);

        if (! in_array($normalizedAction, self::ALLOWED_ACTIONS, true)) {
            return $this->decision(false, 'ACTION_NOT_SUPPORTED', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
        }

        if ($targetTenantId === '') {
            return $this->decision(false, 'TARGET_TENANT_REQUIRED', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
        }

        if (in_array($normalizedAction, self::SUPER_ADMIN_ONLY_ACTIONS, true) && ! $isSuperAdmin) {
            return $this->decision(false, 'SUPER_ADMIN_REQUIRED', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
        }

        $crossTenant = $actorTenantId !== $targetTenantId;

        if ($crossTenant) {
            if (! $isSuperAdmin) {
                return $this->decision(false, 'CROSS_TENANT_FORBIDDEN', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
            }

            $breakGlassReason = trim((string) ($actor['break_glass_reason'] ?? ''));

            if (strlen($breakGlassReason) < 12) {
                return $this->decision(false, 'BREAK_GLASS_REASON_REQUIRED', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
            }
        }

        $tenantSuspended = (bool) ($policy['tenant_suspended'] ?? false);

        if ($tenantSuspended && ! $isSuperAdmin && $normalizedAction !== 'device.read') {
            return $this->decision(false, 'TENANT_SUSPENDED', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
        }

        $ownerLocked = (bool) ($policy['owner_locked'] ?? false);

        if ($ownerLocked && ! $isSuperAdmin && in_array($normalizedAction, ['device.resume', 'policy.override'], true)) {
            return $this->decision(false, 'OWNER_POLICY_LOCKED', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
        }

        if (! $isSuperAdmin && ! $isTenantAdmin && $normalizedAction !== 'device.read') {
            return $this->decision(false, 'INSUFFICIENT_TENANT_ROLE', 'denied', true, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
        }

        $scope = $isSuperAdmin
            ? ($crossTenant ? 'super_admin_break_glass' : 'super_admin_tenant')
            : ($normalizedAction === 'device.read' ? 'tenant_read' : 'tenant_control');

        $auditRequired = $isSuperAdmin || $normalizedAction !== 'device.read';

        return $this->decision(true, 'ALLOWED', $scope, $auditRequired, $effectiveLimits, $actorTenantId, $targetTenantId, $normalizedAction);
    }

    /**
     * Strip sensitive credential-like keys before emitting audit payloads.
     *
     * @param  array<string, mixed>  $decision
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function sanitizeAuditSummary(array $decision, array $context = []): array
    {
        $sanitizedContext = [];

        foreach ($context as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if ($this->isSensitiveKey($normalizedKey)) {
                $sanitizedContext[(string) $key] = '[REDACTED]';

                continue;
            }

            $sanitizedContext[(string) $key] = is_scalar($value) || $value === null
                ? $value
                : '[COMPLEX_OMITTED]';
        }

        return [
            'allowed' => (bool) ($decision['allowed'] ?? false),
            'reason_code' => (string) ($decision['reason_code'] ?? 'UNKNOWN'),
            'scope' => (string) ($decision['scope'] ?? 'denied'),
            'policy_fingerprint' => (string) ($decision['policy_fingerprint'] ?? ''),
            'context' => $sanitizedContext,
        ];
    }

    /**
     * @param  array<string, mixed>  $policy
     * @return array<string, int|bool>
     */
    private function resolveEffectiveLimits(array $policy): array
    {
        $maxConcurrentJobs = max(1, min(16, (int) ($policy['max_concurrent_jobs'] ?? 4)));
        $maxLeaseMinutes = max(5, min(60, (int) ($policy['max_lease_minutes'] ?? 30)));
        $allowWriteLanes = (bool) ($policy['allow_write_lanes'] ?? false)
            && ! (bool) ($policy['tenant_suspended'] ?? false);

        return [
            'max_concurrent_jobs' => $maxConcurrentJobs,
            'max_lease_minutes' => $maxLeaseMinutes,
            'allow_write_lanes' => $allowWriteLanes,
        ];
    }

    /**
     * @param  array<string, int|bool>  $effectiveLimits
     * @return array<string, mixed>
     */
    private function decision(
        bool $allowed,
        string $reasonCode,
        string $scope,
        bool $auditRequired,
        array $effectiveLimits,
        string $actorTenantId,
        string $targetTenantId,
        string $action,
    ): array {
        $fingerprintInput = implode('|', [
            $allowed ? '1' : '0',
            $reasonCode,
            $scope,
            $actorTenantId,
            $targetTenantId,
            $action,
            (string) $effectiveLimits['max_concurrent_jobs'],
            (string) $effectiveLimits['max_lease_minutes'],
            $effectiveLimits['allow_write_lanes'] ? '1' : '0',
        ]);

        return [
            'allowed' => $allowed,
            'reason_code' => $reasonCode,
            'scope' => $scope,
            'audit_required' => $auditRequired,
            'effective_limits' => $effectiveLimits,
            'policy_fingerprint' => hash('sha256', $fingerprintInput),
        ];
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($key, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
