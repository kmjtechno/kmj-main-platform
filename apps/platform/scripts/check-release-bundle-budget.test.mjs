import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseBundleBudgetCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseBundleBudgetCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function ReleaseBundleBudgetCard/);
    assert.match(source, /BUNDLE_WITHIN_BUDGET/);
    assert.match(source, /BUNDLE_OVER_BUDGET/);
});
