import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('CorsOriginGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/security/CorsOriginGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function CorsOriginGuardCard/);
    assert.match(source, /CORS_ALLOWLIST_ONLY/);
    assert.match(source, /CORS_WILDCARD_DETECTED/);
});
