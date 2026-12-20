<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Kristi;

use App\Services\Kristi\KristiCapabilityCatalog;
use PHPUnit\Framework\TestCase;

final class KristiCapabilityCatalogTest extends TestCase
{
    public function test_exposes_adr005_tiers_passkey_and_diagnose_only_invariants(): void
    {
        $catalog = new KristiCapabilityCatalog();
        $all = $catalog->all();

        $this->assertArrayHasKey('release.production.activate', $all);
        $this->assertTrue($all['release.production.activate']['requiresPasskey']);
        $this->assertFalse($all['release.production.activate']['diagnoseOnly']);

        $this->assertTrue($all['database.destructive.drop']['diagnoseOnly']);
        $this->assertSame(['fleet.status.read', 'revenue.pulse.read'], $catalog->keysByTier(KristiCapabilityCatalog::TIER_A));
        $this->assertSame(['release.production.activate', 'billing.refund.issue'], $catalog->keysByTier(KristiCapabilityCatalog::TIER_C));
        $this->assertSame(['database.destructive.drop'], $catalog->keysByTier(KristiCapabilityCatalog::TIER_D));
    }
}
