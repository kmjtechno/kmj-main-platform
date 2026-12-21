import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceDunningRetryCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceDunningRetryCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceDunningRetryCard/);
    assert.match(source, /DUNNING_RETRY_READY/);
    assert.match(source, /DUNNING_EXHAUSTED/);
});
