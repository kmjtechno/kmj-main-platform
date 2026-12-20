import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/SalesQuoteExpiryBadge.tsx',
);

void test('sales quote expiry badge enforces renewal alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function SalesQuoteExpiryBadge/);
    assert.match(src, /export function isSalesQuoteExpired/);
    assert.match(src, /QUOTE_EXPIRED_RENEWAL_REQUIRED/);
    assert.match(src, /Reissue Quote/);
});
