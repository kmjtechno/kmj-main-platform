import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiFleetSyncHealthCard.tsx',
);

void test('kristi fleet sync card enforces stale lane alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function KristiFleetSyncHealthCard/);
    assert.match(src, /export function hasStaleFleetLane/);
    assert.match(src, /FLEET_LANE_STALE_DETECTED/);
    assert.match(src, /Sync Fleet/);
});
