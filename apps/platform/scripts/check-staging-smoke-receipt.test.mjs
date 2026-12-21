import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/StagingSmokeReceiptCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('StagingSmokeReceiptCard contract', () => {
    assert.match(source, /export function StagingSmokeReceiptCard/);
    assert.match(source, /STAGING_SMOKE_VERIFIED/);
    assert.match(source, /STAGING_SMOKE_UNVERIFIED/);
});
