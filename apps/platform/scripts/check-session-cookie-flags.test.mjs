import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('SessionCookieFlagsCard contract', () => {
    const target = resolve(
        'resources/js/components/security/SessionCookieFlagsCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function SessionCookieFlagsCard/);
    assert.match(source, /COOKIE_FLAGS_HARDENED/);
    assert.match(source, /COOKIE_FLAGS_WEAK/);
});
