import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/modelfabric/ModelFabricProviderHealthMatrix.tsx',
);

void test('ModelFabricProviderHealthMatrix audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function hasHealthyFreeProvider/);
    assert.match(src, /export function ModelFabricProviderHealthMatrix/);
    assert.match(src, /aria-label="ModelFabric Provider Health Matrix"/);
    assert.match(src, /NO_HEALTHY_FREE_PROVIDER/);
    assert.match(src, /Run Health Probe/);
    assert.match(src, /min-h-11/);
});
