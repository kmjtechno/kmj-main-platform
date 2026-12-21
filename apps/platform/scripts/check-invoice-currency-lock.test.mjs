import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/InvoiceCurrencyLockCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('InvoiceCurrencyLockCard contract', () => {
    assert.match(source, /export function InvoiceCurrencyLockCard/);
    assert.match(source, /CURRENCY_LOCKED/);
    assert.match(source, /CURRENCY_UNVERIFIED/);
});
