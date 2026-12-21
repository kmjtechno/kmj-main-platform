import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/ReleaseChecksumAttestationCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('ReleaseChecksumAttestationCard contract', () => {
    assert.match(source, /export function ReleaseChecksumAttestationCard/);
    assert.match(source, /CHECKSUM_ATTESTED/);
    assert.match(source, /CHECKSUM_MISMATCH/);
});
