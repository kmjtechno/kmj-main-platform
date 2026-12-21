import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/TenantWebhookRetryQueueCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('TenantWebhookRetryQueueCard contract', () => {
    assert.match(source, /export function TenantWebhookRetryQueueCard/);
    assert.match(source, /WEBHOOK_RETRY_QUEUE_BACKLOG/);
    assert.match(source, /WEBHOOK_RETRY_QUEUE_CLEAR/);
});
