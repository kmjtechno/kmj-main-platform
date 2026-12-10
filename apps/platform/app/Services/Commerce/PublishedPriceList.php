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
        $book = is_string($raw) ? json_decode($raw, true) : null;

        // Fail closed: an unreadable or unexpected list publishes no price.
        if (! is_string($raw) || ! is_array($book)
            || ! is_string($book['version'] ?? null)
            || preg_match('/\A[A-Za-z0-9._-]{1,80}\z/D', $book['version']) !== 1
            || ($book['currency'] ?? null) !== 'INR'
            || ($book['tax'] ?? null) !== 'plus_gst'
            || ($book['checkout_enabled'] ?? null) !== false) {
            return null;
        }

        $plans = $book['products'][$slug] ?? null;

        return is_array($plans) && $plans !== []
            ? [
                'plans' => array_values($plans),
                'pricebook_version' => $book['version'],
                'pricebook_sha256' => hash('sha256', $raw),
            ]
            : null;
    }
}
