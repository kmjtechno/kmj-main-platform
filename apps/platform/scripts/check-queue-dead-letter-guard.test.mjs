import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/QueueDeadLetterGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('QueueDeadLetterGuardCard contract', () => {
    assert.match(source, /export function QueueDeadLetterGuardCard/);
    assert.match(source, /DLQ_EMPTY/);
    assert.match(source, /DLQ_ACTION_REQUIRED/);
});
