import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/KslpVerifierKeyStatusCard.tsx',
);

void test('KSLP verifier key status card enforces empty key alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function KslpVerifierKeyStatusCard/);
    assert.match(src, /export function hasActiveKslpVerifier/);
    assert.match(src, /KSLP_VERIFIER_KEYS_EMPTY/);
    assert.match(src, /Enroll Key/);
});
