import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('FdLimitGuardCard contract', () => {
    const target = resolve('resources/js/components/ops/FdLimitGuardCard.tsx');
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function FdLimitGuardCard/);
    assert.match(source, /FD_USAGE_SAFE/);
    assert.match(source, /FD_LIMIT_NEAR/);
});
