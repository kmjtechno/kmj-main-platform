import {
    INDIA_DISPLAY_LOCALE,
    INDIA_DISPLAY_TIME_ZONE,
} from './india-region.mjs';

/** UTC storage -> explicit IST operator display; never depends on browser timezone. */
const indiaDateTime = new Intl.DateTimeFormat(INDIA_DISPLAY_LOCALE, {
    timeZone: INDIA_DISPLAY_TIME_ZONE,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});

export function formatIstDateTime(
    value: string | number | Date | null | undefined,
): string {
    if (value == null || value === '') return 'Time unavailable';

    // A server datetime without a timezone is ambiguous and must not be
    // silently treated as the customer's browser-local clock.
    if (
        typeof value === 'string' &&
        !/(?:Z|[+-]\d{2}:\d{2})$/i.test(value.trim())
    ) {
        return 'Time unavailable';
    }

    const instant = toInstant(value);
    if (!instant) return 'Time unavailable';

    return indiaDateTime.format(instant).replace(',', '') + ' IST';
}

const indiaDate = new Intl.DateTimeFormat(INDIA_DISPLAY_LOCALE, {
    timeZone: INDIA_DISPLAY_TIME_ZONE,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

const indiaClock = new Intl.DateTimeFormat(INDIA_DISPLAY_LOCALE, {
    timeZone: INDIA_DISPLAY_TIME_ZONE,
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});

/**
 * Lenient instant parser for display-only fields. The platform stores UTC, so a
 * zone-less "YYYY-MM-DD HH:MM[:SS]" string is read as UTC, never browser-local.
 */
function toInstant(
    value: string | number | Date | null | undefined,
): Date | null {
    if (value == null || value === '') return null;
    let input: string | number | Date = value;
    if (typeof input === 'string') {
        const text = input.trim();
        const parts =
            /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,6})?)?(?:[Zz]|[+-](\d{2}):(\d{2}))?)?$/.exec(
                text,
            );
        if (!parts) return null;

        const year = Number(parts[1]);
        const month = Number(parts[2]);
        const day = Number(parts[3]);
        const leap = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
        let maxDay = 31;
        if (month === 2) maxDay = leap ? 29 : 28;
        else if ([4, 6, 9, 11].includes(month)) maxDay = 30;
        // Do not allow Date to roll an impossible calendar/clock into another day.
        if (
            year < 1 ||
            month < 1 ||
            month > 12 ||
            day < 1 ||
            day > maxDay ||
            Number(parts[4] ?? 0) > 23 ||
            Number(parts[5] ?? 0) > 59 ||
            Number(parts[6] ?? 0) > 59 ||
            Number(parts[7] ?? 0) > 23 ||
            Number(parts[8] ?? 0) > 59
        ) {
            return null;
        }

        input = text.replace(' ', 'T');
        if (!parts[4]) {
            input += 'T00:00:00Z';
        } else if (!/(?:Z|[+-]\d{2}:\d{2})$/i.test(input)) {
            input += 'Z';
        }
    }
    const instant = input instanceof Date ? input : new Date(input);

    return Number.isFinite(instant.getTime()) ? instant : null;
}

/** dd/mm/yyyy in India time. */
export function formatIstDate(
    value: string | number | Date | null | undefined,
    fallback = '\u2014',
): string {
    const instant = toInstant(value);

    return instant ? indiaDate.format(instant) : fallback;
}

/** HH:mm:ss (24h) in India time. */
export function formatIstClock(
    value: string | number | Date | null | undefined,
    fallback = '',
): string {
    const instant = toInstant(value);

    return instant ? indiaClock.format(instant) : fallback;
}

/** dd/mm/yyyy HH:mm:ss IST for display-only timestamps. */
export function formatIstStamp(
    value: string | number | Date | null | undefined,
    fallback = '\u2014',
): string {
    const instant = toInstant(value);

    return instant
        ? `${indiaDate.format(instant)} ${indiaClock.format(instant)} IST`
        : fallback;
}

/** Compact Indian calendar date DDMMYYYY for filenames and non-API labels. */
export function formatIstCompactDate(
    value: string | number | Date | null | undefined,
    fallback = '\u2014',
): string {
    const date = formatIstDate(value, '');
    return /^\d{2}\/\d{2}\/\d{4}$/.test(date)
        ? date.replaceAll('/', '')
        : fallback;
}

const indiaHourOfDay = new Intl.DateTimeFormat(INDIA_DISPLAY_LOCALE, {
    timeZone: INDIA_DISPLAY_TIME_ZONE,
    hour: '2-digit',
    hourCycle: 'h23',
});

/** Current hour (0..23) in India, independent of browser/server locale. */
export function getIstHour(value: Date = new Date()): number {
    return Number(indiaHourOfDay.format(value));
}

/** Calendar year in India, including the +05:30 New Year's rollover. */
export function getIstYear(value: Date = new Date()): number {
    return Number(
        indiaDate.formatToParts(value).find((part) => part.type === 'year')
            ?.value,
    );
}
