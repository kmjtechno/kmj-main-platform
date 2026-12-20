<?php

declare(strict_types=1);

namespace App\Services\Kristi;

final readonly class KristiPolicyDecision
{
    public function __construct(
        public bool $allowed,
        public string $action,
        public string $reason,
        public string $capabilityId,
        public ?KristiRiskTier $tier = null,
        public bool $requiresPasskeyApproval = false,
    ) {}

    /** @return array{allowed: bool, action: string, reason: string, capability_id: string, tier: string|null, requires_passkey_approval: bool} */
    public function toArray(): array
    {
        return [
            'allowed' => $this->allowed,
            'action' => $this->action,
            'reason' => $this->reason,
            'capability_id' => $this->capabilityId,
            'tier' => $this->tier?->value,
            'requires_passkey_approval' => $this->requiresPasskeyApproval,
        ];
    }
}
