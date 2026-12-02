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

        if (is_string($value) && ! preg_match(
            '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})?)?$/',
            $value,
        )) {
            return null;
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

    public static function date(DateTimeInterface|string|null $value, string $fallback = '—'): string
    {
        return self::indiaTime($value)?->format('d/m/Y') ?? $fallback;
    }

    public static function compactDate(DateTimeInterface|string|null $value, string $fallback = '—'): string
    {
        return self::indiaTime($value)?->format('dmY') ?? $fallback;
    }

    public static function stamp(DateTimeInterface|string|null $value, string $fallback = '—'): string
    {
        $time = self::indiaTime($value);

        return $time === null ? $fallback : $time->format('d/m/Y H:i:s').' IST';
    }
}
