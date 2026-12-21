import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/modelfabric/ModelFabricQuotaCooldownMeter.tsx',
);

void test('ModelFabricQuotaCooldownMeter audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function hasActiveFreeQuota/);
    assert.match(src, /export function ModelFabricQuotaCooldownMeter/);
    assert.match(src, /aria-label="ModelFabric Free Quota Cooldown Meter"/);
    assert.match(src, /NO_PAID_FALLBACK/);
    assert.match(src, /FREE_QUOTA_READY/);
    assert.match(src, /Refresh Quota/);
    assert.match(src, /min-h-11/);
});
