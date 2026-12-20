import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceProrationGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceProrationGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceProrationGuardCard/);
    assert.match(source, /PRORATION_BALANCED/);
    assert.match(source, /PRORATION_DRIFT/);
});
