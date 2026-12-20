import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/SessionIdleTimeoutGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('SessionIdleTimeoutGuardCard contract', () => {
    assert.match(source, /export function SessionIdleTimeoutGuardCard/);
    assert.match(source, /SESSION_TIMEOUT_ENFORCED/);
    assert.match(source, /SESSION_TIMEOUT_UNSET/);
});
