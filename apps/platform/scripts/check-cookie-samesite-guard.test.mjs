import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('CookieSameSiteGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/security/CookieSameSiteGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function CookieSameSiteGuardCard/);
    assert.match(source, /COOKIE_SAMESITE_STRICT/);
    assert.match(source, /COOKIE_SAMESITE_WEAK/);
});
