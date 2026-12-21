import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/MailRelayQueueGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('MailRelayQueueGuardCard contract', () => {
    assert.match(source, /export function MailRelayQueueGuardCard/);
    assert.match(source, /MAIL_RELAY_QUEUE_BACKLOG/);
    assert.match(source, /MAIL_RELAY_QUEUE_CLEAR/);
});
