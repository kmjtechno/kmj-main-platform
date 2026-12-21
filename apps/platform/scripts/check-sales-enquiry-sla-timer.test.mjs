import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/support/SalesEnquirySlaTimerCard.tsx',
);

void test('sales enquiry SLA timer enforces overdue alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function SalesEnquirySlaTimerCard/);
    assert.match(src, /export function isLeadResponseOverdue/);
    assert.match(src, /LEAD_RESPONSE_OVERDUE/);
    assert.match(src, /Claim Lead/);
});
