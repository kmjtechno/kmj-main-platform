import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiApprovalQueueCounter.tsx',
);
const source = readFileSync(target, 'utf8');

void test('KristiApprovalQueueCounter contract', () => {
    assert.match(source, /export function KristiApprovalQueueCounter/);
    assert.match(source, /PENDING_OWNER_APPROVALS/);
    assert.match(source, /APPROVAL_QUEUE_CLEAR/);
});
