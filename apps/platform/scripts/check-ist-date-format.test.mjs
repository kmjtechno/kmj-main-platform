import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import {
    formatIstCompactDate,
    getIstHour,
    getIstYear,
    formatIstClock,
    formatIstDate,
    formatIstDateTime,
    formatIstStamp,
} from '../resources/js/lib/format-ist-date-time.ts';
import {
    INDIA_DISPLAY_LOCALE,
    INDIA_DISPLAY_TIME_ZONE,
    INDIA_DISPLAY_DATE_PATTERN,
    INDIA_COMPACT_DATE_PATTERN,
    INDIA_DISPLAY_CURRENCY,
} from '../resources/js/lib/india-region.mjs';

void test('dates are DDMMYYYY in India time regardless of host timezone', () => {
    // 2026-11-25 20:00 UTC is already 26 Nov 01:30 in India.
    assert.equal(formatIstDate('2026-11-25T20:00:00Z'), '26112026');
    assert.equal(formatIstClock('2026-11-25T20:00:00Z'), '01:30:00');
    assert.equal(
        formatIstStamp('2026-11-25T20:00:00Z'),
        '26112026 01:30:00 IST',
    );
    assert.equal(
        formatIstDateTime('2026-11-25T20:00:00Z'),
        '26112026 01:30:00 IST',
    );
});

void test('zone-less server datetimes are read as UTC and bad input falls back', () => {
    assert.equal(
        formatIstStamp('2026-11-25 20:00:00'),
        '26112026 01:30:00 IST',
    );
    assert.equal(formatIstDate(null), '—');
    assert.equal(formatIstDate('not a date', 'n/a'), 'n/a');
    assert.equal(formatIstClock(undefined), '');
    assert.equal(
        formatIstStamp(Date.parse('2026-11-25T20:00:00Z')),
        '26112026 01:30:00 IST',
    );
});

void test('impossible dates, clocks and offsets never silently roll forward', () => {
    for (const invalid of [
        '2026-02-30T20:00:00Z',
        '2026-02-29',
        '1900-02-29',
        '2026-11-25T24:00:00Z',
        '2026-11-25T20:60:00Z',
        '2026-11-25T20:00:60Z',
        '2026-11-25T20:00:00+24:00',
        '2026-11-25T20:00:00+05:60',
        '0000-01-01',
    ]) {
        assert.equal(formatIstDate(invalid, 'Invalid'), 'Invalid');
        assert.equal(formatIstCompactDate(invalid, 'Invalid'), 'Invalid');
        assert.equal(formatIstStamp(invalid, 'Invalid'), 'Invalid');
        assert.equal(formatIstClock(invalid, 'Invalid'), 'Invalid');
        assert.equal(formatIstDateTime(invalid), 'Time unavailable');
    }
    assert.equal(formatIstDate('2024-02-29'), '29022024');
    assert.equal(formatIstDate('2000-02-29'), '29022000');
    assert.equal(
        formatIstStamp('2026-11-26T01:30:00+05:30'),
        '26112026 01:30:00 IST',
    );
    assert.equal(
        formatIstDateTime('2026-11-26T01:30:00+05:30'),
        '26112026 01:30:00 IST',
    );
});

void test('pages never format dates with browser-local toLocale date/time calls', () => {
    const offenders = [];
    const walk = (dir) => {
        for (const name of readdirSync(dir)) {
            const path = join(dir, name);
            if (statSync(path).isDirectory()) walk(path);
            else if (/\.(?:tsx?|jsx?|mjs)$/.test(name)) {
                const source = readFileSync(path, 'utf8');
                if (/\.toLocale(Date|Time)String\(/.test(source))
                    offenders.push(path);
                if (/new Date\([^)]*\)\s*\.toLocaleString\(\)/.test(source))
                    offenders.push(path);
                // Every product page must use a reviewed shared formatter.
                if (
                    !path.endsWith('format-ist-date-time.ts') &&
                    !path.endsWith('format-user-date-time.ts') &&
                    /new Intl\.DateTimeFormat\(/.test(source)
                )
                    offenders.push(path);
            }
        }
    };
    walk(new URL('../resources/js', import.meta.url).pathname);
    assert.deepEqual(offenders, []);
});

void test('every app surface uses India region defaults and DDMMYYYY compact dates', () => {
    assert.equal(INDIA_DISPLAY_LOCALE, 'en-IN');
    assert.equal(INDIA_DISPLAY_TIME_ZONE, 'Asia/Kolkata');
    assert.equal(INDIA_DISPLAY_DATE_PATTERN, 'DDMMYYYY');
    assert.equal(INDIA_COMPACT_DATE_PATTERN, 'DDMMYYYY');
    assert.equal(INDIA_DISPLAY_CURRENCY, 'INR');
    assert.equal(formatIstCompactDate('2026-11-25T20:00:00Z'), '26112026');
    assert.equal(
        formatIstCompactDate('2026-11-25T20:00:00Z', 'n/a'),
        '26112026',
    );
    assert.equal(formatIstCompactDate('invalid', 'n/a'), 'n/a');
    assert.equal(formatIstDateTime('2026-11-25 20:00:00'), 'Time unavailable');
    assert.equal(formatIstDate('2026-12-31T20:00:00Z'), '01012027');
});

void test('Laravel HTML and application presentation config declare Indian locale', () => {
    const view = readFileSync(
        new URL('../resources/views/app.blade.php', import.meta.url),
        'utf8',
    );
    const config = readFileSync(
        new URL('../config/app.php', import.meta.url),
        'utf8',
    );
    assert.match(view, /'en_IN'/);
    assert.match(view, /config\('app\.presentation\.timezone'\)/);
    assert.match(view, /config\('app\.presentation\.date_pattern'\)/);
    assert.match(config, /'timezone' => 'Asia\/Kolkata'/);
    assert.match(config, /'date_format' => 'dmY'/);
    assert.match(config, /'compact_date_format' => 'dmY'/);
    assert.match(config, /'datetime_format' => 'dmY H:i:s'/);
    assert.match(config, /'currency' => 'INR'/);
    // UTC is retained ONLY for canonical database/cryptographic/API instants.
    assert.match(config, /'timezone' => 'UTC'/);
});

void test('owner Operations report follows DDMMYYYY IST', () => {
    const browser = readFileSync(
        new URL('browser-preview-verify.mjs', import.meta.url),
        'utf8',
    );
    assert.match(browser, /reportText\.includes\('01012026 05:30:00 IST'\)/);
    const warning = 'Unavailable main hid or changed the report IST time';
    assert.ok(browser.includes(warning));
    assert.doesNotMatch(browser, /reportText\.includes\('01\/01\/2026/);
});

void test('owner greeting and public copyright use India hour/year, not host timezone', () => {
    assert.equal(getIstHour(new Date('2026-11-25T20:00:00Z')), 1);
    assert.equal(getIstHour(new Date('2026-11-25T04:30:00Z')), 10);
    assert.equal(getIstYear(new Date('2026-12-31T20:00:00Z')), 2027);

    const owner = readFileSync(
        new URL(
            '../resources/js/components/operator-command-os.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    const footer = readFileSync(
        new URL(
            '../resources/js/components/public-site-footer.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(owner, /ownerGreetingForHour\(getIstHour\(\)\)/);
    assert.doesNotMatch(owner, /new Date\(\)\.getHours\(\)/);
    assert.match(footer, /getIstYear\(\)/);
    assert.doesNotMatch(footer, /new Date\(\)\.getFullYear\(\)/);
});
