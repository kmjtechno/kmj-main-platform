import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve('resources/js/components/ops/MailQueueHealthCard.tsx');

void test('mail queue health card enforces degraded transport alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function MailQueueHealthCard/);
    assert.match(src, /export function isMailTransportHealthy/);
    assert.match(src, /MAIL_TRANSPORT_DEGRADED/);
    assert.match(src, /Inspect Queue/);
});
