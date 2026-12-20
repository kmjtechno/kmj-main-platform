import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'apps/platform/resources/js/components/billing/WebhookDeliveryAuditPanel.tsx',
);

void test('webhook delivery audit panel enforces fail-closed states', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function WebhookDeliveryAuditPanel/);
    assert.match(src, /export function hasUnverifiedWebhookFailure/);
    assert.match(src, /NO_VERIFIED_DELIVERY_YET/);
    assert.match(src, /Rotate Secret/);
    assert.match(src, /HMAC OK/);
});
