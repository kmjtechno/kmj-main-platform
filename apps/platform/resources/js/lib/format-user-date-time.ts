/**
 * International customer-facing date/time formatter.
 *
 * Contract:
 * - Storage, APIs, webhooks, queues, and signed receipts ALWAYS stay in UTC.
 * - Founder / Super Admin consoles & India GST tax docs continue to use
 *   `formatIstDateTime` (`Asia/Kolkata`, `DDMMYYYY HH:mm:ss IST`).
 * - International customer-facing UI uses this helper to render explicit UTC
 *   instants in the viewer's IANA timezone (with short zone label) and falls
 *   back safely to UTC whenever the timezone is missing or invalid.
 */

const EXPLICIT_ZONE_PATTERN = /(?:Z|[+-]\d{2}:\d{2})$/i;

function isValidTimeZone(timeZone: string): boolean {
    try {
        new Intl.DateTimeFormat('en-US', { timeZone }).format(new Date(0));
        return true;
    } catch {
        return false;
    }
}

function parseExplicitInstant(
    value: string | number | Date | null | undefined,
): Date | null {
    if (value == null || value === '') return null;

    if (typeof value === 'string') {
        const trimmed = value.trim();
        if (!EXPLICIT_ZONE_PATTERN.test(trimmed)) {
            return null;
        }
        const parsed = new Date(trimmed);
        return Number.isNaN(parsed.getTime()) ? null : parsed;
    }

    const parsed = value instanceof Date ? value : new Date(value);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/**
 * Returns the viewer's IANA timezone (e.g. `Asia/Kolkata`, `America/New_York`),
 * falling back strictly to `UTC` if unavailable or invalid.
 */
export function resolveUserTimeZone(preferredTimeZone?: string | null): string {
    if (
        typeof preferredTimeZone === 'string' &&
        preferredTimeZone.trim() !== '' &&
        isValidTimeZone(preferredTimeZone.trim())
    ) {
        return preferredTimeZone.trim();
    }

    try {
        const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
        if (browserZone && isValidTimeZone(browserZone)) {
            return browserZone;
        }
    } catch {
        // Ignore runtime Intl failures and fall back to UTC.
    }

    return 'UTC';
}

export type FormatUserDateTimeOptions = {
    locale?: string;
    timeZone?: string | null;
    fallback?: string;
    includeSeconds?: boolean;
};

/**
 * Formats an explicit UTC/offset instant in the user's local (or preferred)
 * timezone with an unambiguous timezone abbreviation (e.g. `IST`, `UTC`, `EST`).
 * Rejects timezone-less strings so ambiguous wall-clock values never leak.
 */
export function formatUserDateTime(
    value: string | number | Date | null | undefined,
    options: FormatUserDateTimeOptions = {},
): string {
    const fallback = options.fallback ?? 'Time unavailable';
    const instant = parseExplicitInstant(value);
    if (!instant) return fallback;

    const locale = options.locale ?? 'en-GB';
    const timeZone = resolveUserTimeZone(options.timeZone);

    try {
        return new Intl.DateTimeFormat(locale, {
            timeZone,
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            ...(options.includeSeconds ? { second: '2-digit' } : {}),
            hourCycle: 'h23',
            timeZoneName: 'short',
        }).format(instant);
    } catch {
        return fallback;
    }
}

/**
 * Formats an explicit instant strictly in UTC with an unambiguous `UTC` suffix.
 * Recommended for cross-border receipts, audit logs, and email footers.
 */
export function formatUtcDateTime(
    value: string | number | Date | null | undefined,
    fallback = 'Time unavailable',
): string {
    return formatUserDateTime(value, {
        locale: 'en-GB',
        timeZone: 'UTC',
        fallback,
        includeSeconds: true,
    });
}
