<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Services\Licensing\ProductLicenseProfileRegistry;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;

/** Resolve existing entitlement authority; never create a replacement policy. */
final class CommercialFulfillmentPolicy
{
    public function __construct(
        private readonly ProductLicenseProfileRegistry $profiles,
        private readonly PublicProductCatalog $catalog,
    ) {}

    /**
     * Published monthly/annual orders must not use the legacy permanent grant.
     * The dedicated term-aware fulfillment and renewal contract is separate.
     */
    public function requiresTermAwareFulfillment(string $orderId, string $organizationId): bool
    {
        $request = CommercialLedgerEntry::query()
            ->where('order_id', $orderId)
            ->where('organization_id', $organizationId)
            ->where('event_type', 'commerce.order.requested')
            ->first()?->getAttribute('payload');

        return is_array($request) && array_key_exists('plan_selection', $request);
    }

    public function forProduct(string $productId): ?EntitlementPolicy
    {
        $product = Product::query()->find($productId);
        if ($product === null) {
            return null;
        }

        $slug = (string) $product->getAttribute('slug');
        $profile = $this->profiles->forSlug($slug);
        $policies = EntitlementPolicy::query()
            ->where('product_id', $productId)
            ->where('status', 'active');

        if ($profile !== null || in_array($slug, $this->catalog->slugs(), true)) {
            // A canonical product must never silently fall back to a generic
            // policy when its native authority or owner licensing control is absent.
            if ($profile === null
                || ! $profile->allowsStatus('active')
                || $product->getAttribute('status') !== 'active'
                || $product->getAttribute('lifecycle') !== 'available'
                || ! $product->getAttribute('licensing_enabled')) {
                return null;
            }

            $policies->where('capability', $profile->capability);
        }

        // Preserve existing owner-managed manual products outside the canonical registry.
        return $policies->oldest('created_at')->oldest('id')->first();
    }
}
