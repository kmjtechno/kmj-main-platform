import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiChangeFreezeCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiChangeFreezeCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function KristiChangeFreezeCard/);
    assert.match(source, /CHANGE_WINDOW_OPEN/);
    assert.match(source, /CHANGE_FREEZE_ACTIVE/);
});
