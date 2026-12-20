import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseSchemaDriftCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseSchemaDriftCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseSchemaDriftCard/);
    assert.match(source, /SCHEMA_IN_SYNC/);
    assert.match(source, /SCHEMA_DRIFT_ALERT/);
});
