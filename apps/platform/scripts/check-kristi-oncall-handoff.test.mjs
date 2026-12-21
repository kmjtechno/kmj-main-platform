import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiOncallHandoffCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiOncallHandoffCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function KristiOncallHandoffCard/);
    assert.match(source, /HANDOFF_ACKED/);
    assert.match(source, /HANDOFF_PENDING/);
});
