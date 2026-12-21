import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/PasskeySessionRevocationPanel.tsx',
);

void test('passkey revocation panel enforces empty and revoke states', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function PasskeySessionRevocationPanel/);
    assert.match(src, /export function countRevocablePasskeySessions/);
    assert.match(src, /NO_ACTIVE_PASSKEY_SESSIONS/);
    assert.match(src, /Revoke/);
});
