import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('QueueRetryBackoffCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/QueueRetryBackoffCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function QueueRetryBackoffCard/);
    assert.match(source, /BACKOFF_POLICY_VALID/);
    assert.match(source, /BACKOFF_POLICY_WEAK/);
});
