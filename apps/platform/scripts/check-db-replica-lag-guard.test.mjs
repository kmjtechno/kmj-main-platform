import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('DbReplicaLagGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/DbReplicaLagGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function DbReplicaLagGuardCard/);
    assert.match(source, /REPLICA_LAG_NOMINAL/);
    assert.match(source, /REPLICA_LAG_HIGH/);
});
