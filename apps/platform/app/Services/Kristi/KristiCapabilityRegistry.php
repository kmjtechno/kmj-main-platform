<?php

declare(strict_types=1);

namespace App\Services\Kristi;

/**
 * Explicit allowlist of Kristi-callable capabilities across the KMJ ecosystem.
 * Unknown capability IDs always fail closed.
 */
final class KristiCapabilityRegistry
{
    /** @var array<string, KristiCapability> */
    private array $capabilities;

    public function __construct()
    {
        $items = [
            new KristiCapability(
                id: 'revenue.read_summary',
                label: 'Read revenue, orders, and checkout readiness',
                domain: 'revenue',
                tier: KristiRiskTier::TierA,
            ),
            new KristiCapability(
                id: 'licensing.read_status',
                label: 'Read licensing hub and Ed25519 signer health',
                domain: 'licensing',
                tier: KristiRiskTier::TierA,
            ),
            new KristiCapability(
                id: 'fleet.read_queue',
                label: 'Read CodeBridge fleet status and queued tasks',
                domain: 'fleet',
                tier: KristiRiskTier::TierA,
            ),
            new KristiCapability(
                id: 'ci.triage_pr',
                label: 'Triage PR checks and prepare bounded fix drafts',
                domain: 'engineering',
                tier: KristiRiskTier::TierB,
            ),
            new KristiCapability(
                id: 'release.stage_prepare',
                label: 'Prepare exact-SHA staging rehearsal and QA receipts',
                domain: 'releases',
                tier: KristiRiskTier::TierB,
                requiresExactSha: true,
            ),
            new KristiCapability(
                id: 'release.activate_production',
                label: 'Activate verified production release candidate',
                domain: 'releases',
                tier: KristiRiskTier::TierC,
                requiresExactSha: true,
            ),
            new KristiCapability(
                id: 'revenue.toggle_live_checkout',
                label: 'Toggle live payment charging or published pricebook',
                domain: 'revenue',
                tier: KristiRiskTier::TierC,
            ),
            new KristiCapability(
                id: 'infra.destructive_reset',
                label: 'Destructive database, key rotation, or server reset',
                domain: 'infrastructure',
                tier: KristiRiskTier::TierD,
            ),
        ];

        $this->capabilities = [];
        foreach ($items as $item) {
            $this->capabilities[$item->id] = $item;
        }
    }

    public function find(string $capabilityId): ?KristiCapability
    {
        return $this->capabilities[$capabilityId] ?? null;
    }

    /** @return list<KristiCapability> */
    public function all(): array
    {
        return array_values($this->capabilities);
    }

    /** @return list<array{id: string, label: string, domain: string, tier: string, mobile_visible: bool, requires_exact_sha: bool}> */
    public function mobileCatalog(): array
    {
        $catalog = [];
        foreach ($this->capabilities as $capability) {
            if ($capability->mobileVisible) {
                $catalog[] = $capability->toArray();
            }
        }

        return $catalog;
    }
}
