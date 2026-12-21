import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('DiskInodeHeadroomCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/DiskInodeHeadroomCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function DiskInodeHeadroomCard/);
    assert.match(source, /INODE_HEADROOM_OK/);
    assert.match(source, /INODE_EXHAUSTION_RISK/);
});
