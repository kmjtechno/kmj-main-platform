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

    const instant = value instanceof Date ? value : new Date(value);
    if (!Number.isFinite(instant.getTime())) return 'Time unavailable';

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
    if (
        typeof input === 'string' &&
        /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/.test(
            input.trim(),
        )
    ) {
        input = input.trim().replace(' ', 'T') + 'Z';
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
