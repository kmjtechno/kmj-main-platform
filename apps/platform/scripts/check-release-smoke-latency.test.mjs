import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseSmokeLatencyCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseSmokeLatencyCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseSmokeLatencyCard/);
    assert.match(source, /SMOKE_LATENCY_OK/);
    assert.match(source, /SMOKE_LATENCY_SLOW/);
});
