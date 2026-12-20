import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/licensing/LicenseEntitlementGuardCard.tsx',
);

void test('LicenseEntitlementGuardCard audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function isEntitlementUsable/);
    assert.match(src, /export function LicenseEntitlementGuardCard/);
    assert.match(src, /aria-label="License Entitlement Guard"/);
    assert.match(src, /TENANT_MISMATCH_BLOCKED/);
    assert.match(src, /Verify Token/);
    assert.match(src, /Revoke License/);
    assert.match(src, /min-h-11/);
});
