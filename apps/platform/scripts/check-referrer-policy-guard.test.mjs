import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReferrerPolicyGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/security/ReferrerPolicyGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function ReferrerPolicyGuardCard/);
    assert.match(source, /REFERRER_POLICY_STRICT/);
    assert.match(source, /REFERRER_POLICY_WEAK/);
});
