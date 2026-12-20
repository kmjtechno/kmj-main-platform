import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseCanaryErrorBudgetCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseCanaryErrorBudgetCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseCanaryErrorBudgetCard/);
    assert.match(source, /ERROR_BUDGET_SAFE/);
    assert.match(source, /ERROR_BUDGET_EXHAUSTED/);
});
