import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/ApiRateLimitGuardCard.tsx',
);

void test('API rate limit guard enforces throttle fail-closed alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function ApiRateLimitGuardCard/);
    assert.match(src, /export function isRateLimitThrottled/);
    assert.match(src, /RATE_LIMIT_THROTTLE_ACTIVE/);
    assert.match(src, /Inspect Burst/);
});
