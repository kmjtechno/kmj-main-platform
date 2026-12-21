import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiApprovalQueueCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiApprovalQueueCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiApprovalQueueCard/);
    assert.match(source, /APPROVAL_QUEUE_CLEAR/);
    assert.match(source, /APPROVAL_BACKLOG/);
});
