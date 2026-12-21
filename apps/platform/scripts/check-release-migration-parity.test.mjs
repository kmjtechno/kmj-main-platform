import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/ReleaseMigrationParityCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('ReleaseMigrationParityCard contract', () => {
    assert.match(source, /export function ReleaseMigrationParityCard/);
    assert.match(source, /MIGRATION_PARITY_PASS/);
    assert.match(source, /MIGRATION_PARITY_DRIFT/);
});
