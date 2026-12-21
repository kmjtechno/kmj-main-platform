import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiDeviceTrustBadge.tsx',
);

void test('kristi device trust badge enforces untrusted block alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function KristiDeviceTrustBadge/);
    assert.match(src, /export function isKristiDeviceTrusted/);
    assert.match(src, /UNTRUSTED_DEVICE_BLOCKED/);
    assert.match(src, /Reverify Device/);
});
