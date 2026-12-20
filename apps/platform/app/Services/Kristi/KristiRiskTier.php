<?php

declare(strict_types=1);

namespace App\Services\Kristi;

/**
 * ADR-005 risk tiers governing Kristi execution authority.
 */
enum KristiRiskTier: string
{
    case TierA = 'tier_a';
    case TierB = 'tier_b';
    case TierC = 'tier_c';
    case TierD = 'tier_d';

    public function allowsAutonomousExecution(): bool
    {
        return $this === self::TierA || $this === self::TierB;
    }

    public function requiresPasskeyApproval(): bool
    {
        return $this === self::TierC;
    }

    public function isDiagnoseOnly(): bool
    {
        return $this === self::TierD;
    }
}
