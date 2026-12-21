import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InodeUsageGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/InodeUsageGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function InodeUsageGuardCard/);
    assert.match(source, /INODE_USAGE_OK/);
    assert.match(source, /INODE_PRESSURE_HIGH/);
});
