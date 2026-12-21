import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/OmniDeskRelayHealthCard.tsx',
);

void test('OmniDesk relay health card enforces verifier alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function OmniDeskRelayHealthCard/);
    assert.match(src, /export function isOmniDeskVerifierReady/);
    assert.match(src, /OMNIDESK_VERIFIER_UNPUBLISHED/);
    assert.match(src, /Check Verifier/);
});
