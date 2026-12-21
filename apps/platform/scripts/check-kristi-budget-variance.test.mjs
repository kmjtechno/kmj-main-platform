import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiBudgetVarianceCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiBudgetVarianceCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiBudgetVarianceCard/);
    assert.match(source, /BUDGET_ON_TRACK/);
    assert.match(source, /BUDGET_VARIANCE_ALERT/);
});
