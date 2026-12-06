<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Throwable;

/**
 * Indian presentation only. Never use these values as stored timestamps,
 * API payloads, payment settlement instants, or signed receipt material.
 */
final class IndiaDateDisplay
{
    private static function indiaTime(DateTimeInterface|string|null $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        // Date parsers can silently normalize impossible dates (e.g. 30 Feb)
        // or 24:00 into a different day. Reject before parsing for display.
        if (is_string($value)) {
            if (preg_match(
                '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,6})?)?(?:[Zz]|[+-](\d{2}):(\d{2}))?)?\z/',
                $value,
                $parts,
                PREG_UNMATCHED_AS_NULL,
            ) !== 1
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                || (int) $parts[4] > 23
                || (int) $parts[5] > 59
                || (int) $parts[6] > 59
                || (int) $parts[7] > 23
                || (int) $parts[8] > 59
            ) {
                return null;
            }
        }

        try {
            $instant = $value instanceof DateTimeInterface
                ? CarbonImmutable::instance($value)
                : CarbonImmutable::parse($value, 'UTC');

            return $instant->setTimezone((string) config('app.presentation.timezone', 'Asia/Kolkata'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Build separators literally so public Indian dates cannot silently look
     * like the compact DDMMYYYY identifier format. Never change stored UTC.
     */
    public static function date(DateTimeInterface|string|null $value, string $fallback = '—'): string
    {
        $time = self::indiaTime($value);

        return $time === null ? $fallback : self::readableDate($time);
    }

    private static function readableDate(CarbonImmutable $time): string
    {
        return $time->format('d').'/'.$time->format('m').'/'.$time->format('Y');
    }

    public static function compactDate(DateTimeInterface|string|null $value, string $fallback = '—'): string
    {
        return self::indiaTime($value)?->format('dmY') ?? $fallback;
    }

    public static function stamp(DateTimeInterface|string|null $value, string $fallback = '—'): string
    {
        $time = self::indiaTime($value);

        return $time === null ? $fallback : self::readableDate($time).' '.$time->format('H:i:s').' IST';
    }
}
