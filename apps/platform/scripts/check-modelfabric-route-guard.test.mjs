import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/modelfabric/PrivateRouteGuardBanner.tsx',
);

void test('PrivateRouteGuardBanner audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function isPrivateRouteAllowed/);
    assert.match(src, /export function PrivateRouteGuardBanner/);
    assert.match(src, /aria-label="ModelFabric Private Route Guard"/);
    assert.match(src, /PRIVATE_ROUTE_ELIGIBLE/);
    assert.match(src, /FAIL_CLOSED_BLOCKED/);
    assert.match(src, /Reverify Route/);
    assert.match(src, /min-h-11/);
});
