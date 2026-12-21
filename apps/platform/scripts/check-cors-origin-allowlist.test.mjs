import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/CorsOriginAllowlistCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('CorsOriginAllowlistCard contract', () => {
    assert.match(source, /export function CorsOriginAllowlistCard/);
    assert.match(source, /CORS_ALLOWLIST_STRICT/);
    assert.match(source, /CORS_WILDCARD_BLOCKED/);
});
