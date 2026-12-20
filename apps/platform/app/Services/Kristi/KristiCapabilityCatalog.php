<?php

declare(strict_types=1);

namespace App\Services\Kristi;

/**
 * Canonical ADR-005 capability and risk-tier catalog for Kristi Phase 4
 * across Owner Command OS, Revenue/Orders, Licensing, and CodeBridge Fleet.
 */
final class KristiCapabilityCatalog
{
    public const TIER_A = 'tier_a_reversible_autonomous';

    public const TIER_B = 'tier_b_guarded_internal';

    public const TIER_C = 'tier_c_approval_gated';

    public const TIER_D = 'tier_d_diagnose_only';

    /**
     * Return the canonical capability definitions indexed by capability key.
     *
     * @return array<string, array{
     *     domain: string,
     *     tier: string,
     *     requiresPasskey: bool,
     *     diagnoseOnly: bool,
     *     summary: string
     * }>
     */
    public function all(): array
    {
        return [
            'fleet.status.read' => [
                'domain' => 'codebridge_fleet',
                'tier' => self::TIER_A,
                'requiresPasskey' => false,
                'diagnoseOnly' => false,
                'summary' => 'Read 8-project fleet queue, capacity, and CI status.',
            ],
            'revenue.pulse.read' => [
                'domain' => 'commerce',
                'tier' => self::TIER_A,
                'requiresPasskey' => false,
                'diagnoseOnly' => false,
                'summary' => 'Read verified orders, licensing renewals, and revenue metrics.',
            ],
            'github.pr.merge_green' => [
                'domain' => 'engineering',
                'tier' => self::TIER_B,
                'requiresPasskey' => false,
                'diagnoseOnly' => false,
                'summary' => 'Merge exact-head pull requests with 100% green verified CI.',
            ],
            'release.production.activate' => [
                'domain' => 'release',
                'tier' => self::TIER_C,
                'requiresPasskey' => true,
                'diagnoseOnly' => false,
                'summary' => 'Activate pre-approved immutable production release via guarded unit.',
            ],
            'billing.refund.issue' => [
                'domain' => 'commerce',
                'tier' => self::TIER_C,
                'requiresPasskey' => true,
                'diagnoseOnly' => false,
                'summary' => 'Issue customer billing refund with owner passkey confirmation.',
            ],
            'database.destructive.drop' => [
                'domain' => 'infrastructure',
                'tier' => self::TIER_D,
                'requiresPasskey' => true,
                'diagnoseOnly' => true,
                'summary' => 'Destructive database or secret mutation is strictly diagnose-only.',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function keysByTier(string $tier): array
    {
        $keys = [];
        foreach ($this->all() as $key => $meta) {
            if ($meta['tier'] === $tier) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
