<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;

/** Read-only catalog facts, not a checkout or license authorization decision. */
final class OwnerProductRevenueReadiness
{
    public function __construct(
        private readonly PublishedPriceList $prices,
        private readonly CommercialFulfillmentPolicy $fulfillment,
    ) {}

    /** @return array{products: list<array<string, mixed>>, truncated: bool} */
    public function snapshot(): array
    {
        $limit = 100;
        $products = Product::query()->orderBy('name')->orderBy('id')
            ->limit($limit + 1)->get(['id', 'slug', 'name', 'status', 'lifecycle', 'purchase_enabled', 'licensing_enabled']);
        $visible = $products->take($limit);
        $policies = EntitlementPolicy::query()
            ->whereIn('product_id', $visible->pluck('id')->all())
            ->where('status', 'active')
            ->get(['product_id', 'capability'])
            ->groupBy('product_id');

        return [
            'products' => array_values($visible->map(fn (Product $product): array => [
                'slug' => (string) $product->getAttribute('slug'),
                'name' => (string) $product->getAttribute('name'),
                'catalog_status' => (string) $product->getAttribute('status'),
                'lifecycle' => (string) $product->getAttribute('lifecycle'),
                'purchase_enabled' => (bool) $product->getAttribute('purchase_enabled'),
                'licensing_enabled' => (bool) $product->getAttribute('licensing_enabled'),
                'active_policy_count' => $policies->get($product->getKey(), collect())->count(),
                'eligible_capabilities' => $this->fulfillment->eligibleCapabilities(
                    $product,
                    $policies->get($product->getKey(), collect())->pluck('capability')->all(),
                ),
                'pricing' => $this->prices->forProduct((string) $product->getAttribute('slug')),
            ])->all()),
            'truncated' => $products->count() > $limit,
        ];
    }
}
