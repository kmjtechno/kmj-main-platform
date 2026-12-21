import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoicePayoutHoldCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoicePayoutHoldCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoicePayoutHoldCard/);
    assert.match(source, /PAYOUT_HELD/);
    assert.match(source, /PAYOUT_RELEASED/);
});
