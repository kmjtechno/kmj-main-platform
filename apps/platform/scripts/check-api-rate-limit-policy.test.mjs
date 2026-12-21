import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/ApiRateLimitPolicyCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('ApiRateLimitPolicyCard contract', () => {
    assert.match(source, /export function ApiRateLimitPolicyCard/);
    assert.match(source, /RATE_LIMIT_THROTTLED/);
    assert.match(source, /RATE_LIMIT_NORMAL/);
});
