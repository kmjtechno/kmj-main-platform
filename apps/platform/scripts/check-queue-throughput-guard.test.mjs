import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('QueueThroughputGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/QueueThroughputGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function QueueThroughputGuardCard/);
    assert.match(source, /THROUGHPUT_HEALTHY/);
    assert.match(source, /THROUGHPUT_DEGRADED/);
});
