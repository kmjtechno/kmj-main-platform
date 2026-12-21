import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiOpsHealthCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('KristiOpsHealthCard contract', () => {
    assert.match(source, /export function KristiOpsHealthCard/);
    assert.match(source, /OPS_HEALTH_GREEN/);
    assert.match(source, /OPS_HEALTH_DEGRADED/);
});
