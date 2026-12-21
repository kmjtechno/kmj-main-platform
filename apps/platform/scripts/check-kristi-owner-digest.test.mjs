import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiOwnerDigestCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiOwnerDigestCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiOwnerDigestCard/);
    assert.match(source, /DIGEST_DELIVERED/);
    assert.match(source, /DIGEST_DELAYED/);
});
