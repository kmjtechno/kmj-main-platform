import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiOpsRunbookSlaCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiOpsRunbookSlaCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function KristiOpsRunbookSlaCard/);
    assert.match(source, /RUNBOOK_CURRENT/);
    assert.match(source, /RUNBOOK_STALE/);
});
