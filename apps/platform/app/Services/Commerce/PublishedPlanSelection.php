<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use Illuminate\Validation\ValidationException;

/** Server-owned list-price snapshot for a purchase request, not a tax invoice or payment authority. */
final class PublishedPlanSelection
{
    public function __construct(private readonly PublishedPriceList $prices) {}

    /** @return array<string, int|string> */
    public function resolve(string $slug, string $name, string $period, int $units): array
    {
        $offer = $this->prices->forProduct($slug);
        if ($offer === null) {
            throw ValidationException::withMessages(['plan_name' => 'No verified published offer is available.']);
        }
        $plans = $offer['plans'];
        $matches = array_values(array_filter($plans, fn (array $plan): bool => ($plan['name'] ?? null) === $name));
        if (count($matches) !== 1 || ! in_array($period, ['monthly', 'annual'], true)) {
            throw ValidationException::withMessages(['plan_name' => 'Choose a published plan and billing period.']);
        }

        $plan = $matches[0];
        $minor = $plan[$period.'_minor'] ?? null;
        $minimum = $plan['minimum_units'] ?? 1;
        $unit = $plan['unit'] ?? null;

        if (array_key_exists('quote_from_minor', $plan)
            || ! is_int($minor) || $minor < 0
            || ! is_int($minimum) || $minimum < 1
            || ! is_string($unit) || $unit === ''
            || $units < $minimum || $units > 10000
            || $minor > intdiv(PHP_INT_MAX, $units)) {
            throw ValidationException::withMessages(['plan_name' => 'This selection requires a valid published price and quantity, or a manual quote.']);
        }

        return [
            'pricebook_version' => $offer['pricebook_version'],
            'pricebook_sha256' => $offer['pricebook_sha256'],
            'plan_name' => $name,
            'period' => $period,
            'units' => $units,
            'unit' => $unit,
            'currency' => 'INR',
            'unit_price_minor' => $minor,
            'subtotal_minor' => $minor * $units,
            'tax' => 'plus_gst',
        ];
    }
}
