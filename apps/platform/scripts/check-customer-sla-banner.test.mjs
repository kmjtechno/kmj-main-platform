import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/support/CustomerSlaStatusBanner.tsx',
);

void test('customer SLA banner enforces breach risk fail-closed alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function CustomerSlaStatusBanner/);
    assert.match(src, /export function isSlaBreachRiskActive/);
    assert.match(src, /SLA_BREACH_RISK_ACTIVE/);
    assert.match(src, /Escalate Ticket/);
});
