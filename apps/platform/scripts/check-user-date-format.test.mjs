import assert from 'node:assert/strict';
import test from 'node:test';
import {
    formatUserDateTime,
    formatUtcDateTime,
    resolveUserTimeZone,
} from '../resources/js/lib/format-user-date-time.ts';

void test('resolveUserTimeZone honors valid IANA zones and falls back safely', () => {
    assert.equal(resolveUserTimeZone('Asia/Kolkata'), 'Asia/Kolkata');
    assert.equal(resolveUserTimeZone('America/New_York'), 'America/New_York');
    assert.equal(resolveUserTimeZone('UTC'), 'UTC');
    assert.equal(
        resolveUserTimeZone('Invalid/Not_A_Zone'),
        resolveUserTimeZone(),
    );
});

void test('formatUserDateTime renders explicit UTC instants with zone labels', () => {
    const instant = '2026-12-29T16:40:00Z';

    const utc = formatUserDateTime(instant, {
        timeZone: 'UTC',
        locale: 'en-GB',
    });
    assert.match(utc, /29 Dec 2026/);
    assert.match(utc, /16:40/);
    assert.match(utc, /UTC/);

    const ist = formatUserDateTime(instant, {
        timeZone: 'Asia/Kolkata',
        locale: 'en-GB',
    });
    assert.match(ist, /29 Dec 2026/);
    assert.match(ist, /22:10/);
    assert.match(ist, /IST|GMT\+5:30/);

    const ny = formatUserDateTime(instant, {
        timeZone: 'America/New_York',
        locale: 'en-US',
    });
    assert.match(ny, /Dec 29, 2026|29 Dec 2026/);
    assert.match(ny, /11:40/);
    assert.match(ny, /EST|GMT-5/);
});

void test('formatUserDateTime rejects timezone-less and invalid inputs', () => {
    assert.equal(
        formatUserDateTime('2026-12-29 16:40:00'),
        'Time unavailable',
    );
    assert.equal(
        formatUserDateTime('2026-12-29T16:40:00'),
        'Time unavailable',
    );
    assert.equal(formatUserDateTime(null), 'Time unavailable');
    assert.equal(formatUserDateTime(''), 'Time unavailable');
    assert.equal(
        formatUserDateTime('not-a-date', { fallback: 'N/A' }),
        'N/A',
    );
});

void test('formatUtcDateTime always formats in UTC with seconds', () => {
    const formatted = formatUtcDateTime('2026-12-29T22:10:05+05:30');
    assert.match(formatted, /29 Dec 2026/);
    assert.match(formatted, /16:40:05/);
    assert.match(formatted, /UTC/);
});
