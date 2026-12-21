import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('CspNonceRotationCard contract', () => {
    const target = resolve(
        'resources/js/components/security/CspNonceRotationCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function CspNonceRotationCard/);
    assert.match(source, /NONCE_PER_REQUEST/);
    assert.match(source, /NONCE_REUSED/);
});
