import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiReleaseTimelineCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiReleaseTimelineCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiReleaseTimelineCard/);
    assert.match(source, /TIMELINE_ON_SCHEDULE/);
    assert.match(source, /TIMELINE_DELAYED/);
});
