<?php

declare(strict_types=1);

namespace App\Services\Commerce;

/**
 * Owner-approved list prices for display. This is NOT checkout, tax
 * calculation, subscription or license authority: order amounts are still
 * confirmed server-side by an operator.
 */
final class PublishedPriceList
{
    /** @return array{plans: list<array<string, mixed>>, pricebook_version: string, pricebook_sha256: string}|null */
    public function forProduct(string $slug): ?array
    {
        $file = resource_path('pricing/published-prices.json');
        $raw = is_file($file) ? file_get_contents($file) : false;

        return is_string($raw) ? $this->fromJson($raw, $slug) : null;
    }

    /** @return array{plans: list<array<string, mixed>>, pricebook_version: string, pricebook_sha256: string}|null */
    public function fromJson(string $raw, string $slug): ?array
    {
        $book = json_decode($raw, true);

        // Fail closed: an unreadable or unexpected list publishes no price.
        if (! is_array($book)
            || ! is_string($book['version'] ?? null)
            || preg_match('/\A[A-Za-z0-9._-]{1,80}\z/D', $book['version']) !== 1
            || ($book['currency'] ?? null) !== 'INR'
            || ($book['tax'] ?? null) !== 'plus_gst'
            || ($book['checkout_enabled'] ?? null) !== false
            || ! is_array($book['products'] ?? null)) {
            return null;
        }

        $plans = $book['products'][$slug] ?? null;

        if (! is_array($plans) || ! array_is_list($plans) || $plans === []) {
            return null;
        }

        $names = [];

        foreach ($plans as $plan) {
            if (! is_array($plan)
                || ! is_string($plan['name'] ?? null)
                || trim($plan['name']) === ''
                || in_array($plan['name'], $names, true)
                || ! is_string($plan['unit'] ?? null)
                || trim($plan['unit']) === '') {
                return null;
            }

            $names[] = $plan['name'];
            $minimum = array_key_exists('minimum_units', $plan) ? $plan['minimum_units'] : 1;

            if (! is_int($minimum) || $minimum < 1 || $minimum > 10000) {
                return null;
            }

            $quote = array_key_exists('quote_from_minor', $plan);
            $monthly = array_key_exists('monthly_minor', $plan);
            $annual = array_key_exists('annual_minor', $plan);

            if ($quote) {
                if ($monthly || $annual || ! is_int($plan['quote_from_minor']) || $plan['quote_from_minor'] <= 0) {
                    return null;
                }
            } elseif (! $monthly && ! $annual) {
                return null;
            }

            foreach (['monthly_minor', 'annual_minor'] as $key) {
                if (array_key_exists($key, $plan) && (! is_int($plan[$key]) || $plan[$key] < 0)) {
                    return null;
                }
            }
        }

        return [
            'plans' => $plans,
            'pricebook_version' => $book['version'],
            'pricebook_sha256' => hash('sha256', $raw),
        ];
    }
}
