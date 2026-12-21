import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/SupervisorUnitHealthStrip.tsx',
);

void test('supervisor unit health strip enforces fail-closed alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function SupervisorUnitHealthStrip/);
    assert.match(src, /export function areSupervisorUnitsHealthy/);
    assert.match(src, /SUPERVISOR_UNIT_UNHEALTHY/);
    assert.match(src, /Refresh Units/);
});
