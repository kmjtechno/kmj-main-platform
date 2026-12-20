import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/ReleaseFreezeBannerCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('ReleaseFreezeBannerCard contract', () => {
    assert.match(source, /export function ReleaseFreezeBannerCard/);
    assert.match(source, /MAIN_FREEZE_ACTIVE/);
    assert.match(source, /MAIN_FREEZE_OPEN/);
});
