import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/modelfabric/ProviderQualificationAuditCard.tsx',
);

void test('ProviderQualificationAuditCard enforces free-route audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function hasEligibleFreeRoute/);
    assert.match(src, /export function ProviderQualificationAuditCard/);
    assert.match(
        src,
        /aria-label="ModelFabric Provider Qualification Audit"/,
    );
    assert.match(src, /NO_FREE_ROUTE_AVAILABLE/);
    assert.match(src, /min-h-11/);
    assert.match(src, /Renew Evidence/);
    assert.match(src, /Revoke Route/);
});
