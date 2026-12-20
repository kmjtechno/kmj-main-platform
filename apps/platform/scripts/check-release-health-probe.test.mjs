import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseHealthProbeCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseHealthProbeCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseHealthProbeCard/);
    assert.match(source, /HEALTH_PROBE_PASS/);
    assert.match(source, /HEALTH_PROBE_FAIL/);
});
