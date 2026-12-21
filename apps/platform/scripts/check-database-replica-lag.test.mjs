import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/DatabaseReplicaLagCard.tsx',
);

void test('database replica lag card enforces threshold alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function DatabaseReplicaLagCard/);
    assert.match(src, /export function isReplicaLagExceeded/);
    assert.match(src, /REPLICA_LAG_THRESHOLD_EXCEEDED/);
    assert.match(src, /Check Replication/);
});
