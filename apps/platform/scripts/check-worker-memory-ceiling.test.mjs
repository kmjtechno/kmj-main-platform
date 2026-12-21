import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('WorkerMemoryCeilingCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/WorkerMemoryCeilingCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function WorkerMemoryCeilingCard/);
    assert.match(source, /MEMORY_WITHIN_CEILING/);
    assert.match(source, /MEMORY_PRESSURE/);
});
