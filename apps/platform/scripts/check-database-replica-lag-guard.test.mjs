import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/DatabaseReplicaLagGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('DatabaseReplicaLagGuardCard contract', () => {
    assert.match(source, /export function DatabaseReplicaLagGuardCard/);
    assert.match(source, /REPLICA_LAG_HEALTHY/);
    assert.match(source, /REPLICA_LAG_HIGH/);
});
