import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve('resources/js/components/ops/ZeroCostCiBudgetCard.tsx');

void test('zero cost CI budget card enforces fail-closed guard', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function ZeroCostCiBudgetCard/);
    assert.match(src, /export function isCiBudgetZeroCostCompliant/);
    assert.match(src, /CI_BUDGET_GUARD_ACTIVE/);
    assert.match(src, /Audit Workflows/);
});
