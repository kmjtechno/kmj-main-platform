import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('RateLimitBurstGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/security/RateLimitBurstGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function RateLimitBurstGuardCard/);
    assert.match(source, /BURST_GUARD_ACTIVE/);
    assert.match(source, /BURST_GUARD_DISABLED/);
});
