import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/WebhookHmacReplayGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('WebhookHmacReplayGuardCard contract', () => {
    assert.match(source, /export function WebhookHmacReplayGuardCard/);
    assert.match(source, /REPLAY_WINDOW_VALID/);
    assert.match(source, /REPLAY_WINDOW_EXPIRED/);
});
