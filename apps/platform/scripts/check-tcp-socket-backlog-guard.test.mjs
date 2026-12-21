import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('TcpSocketBacklogGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/TcpSocketBacklogGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function TcpSocketBacklogGuardCard/);
    assert.match(source, /BACKLOG_NOMINAL/);
    assert.match(source, /BACKLOG_SATURATED/);
});
