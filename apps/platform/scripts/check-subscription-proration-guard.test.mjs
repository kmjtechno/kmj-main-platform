import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/SubscriptionProrationGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('SubscriptionProrationGuardCard contract', () => {
    assert.match(source, /export function SubscriptionProrationGuardCard/);
    assert.match(source, /PRORATION_BALANCED/);
    assert.match(source, /PRORATION_REVIEW_REQUIRED/);
});
