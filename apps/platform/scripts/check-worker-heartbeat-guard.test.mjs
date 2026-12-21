import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/WorkerHeartbeatGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('WorkerHeartbeatGuardCard contract', () => {
    assert.match(source, /export function WorkerHeartbeatGuardCard/);
    assert.match(source, /WORKER_HEARTBEAT_LIVE/);
    assert.match(source, /WORKER_HEARTBEAT_STALE/);
});
