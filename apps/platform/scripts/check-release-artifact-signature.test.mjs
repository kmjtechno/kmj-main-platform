import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/ReleaseArtifactSignatureCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('ReleaseArtifactSignatureCard contract', () => {
    assert.match(source, /export function ReleaseArtifactSignatureCard/);
    assert.match(source, /SIGNATURE_VERIFIED/);
    assert.match(source, /SIGNATURE_MISSING/);
});
