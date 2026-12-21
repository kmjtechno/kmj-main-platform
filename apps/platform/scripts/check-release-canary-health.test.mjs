import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/ReleaseCanaryHealthCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('ReleaseCanaryHealthCard contract', () => {
    assert.match(source, /export function ReleaseCanaryHealthCard/);
    assert.match(source, /CANARY_HEALTH_PASS/);
    assert.match(source, /CANARY_HEALTH_DEGRADED/);
});
