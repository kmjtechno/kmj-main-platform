<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Services\Licensing\ProductLicenseProfileRegistry;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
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
        $requests = CommercialLedgerEntry::query()
            ->where('order_id', $orderId)
            ->where('event_type', 'commerce.order.requested')
            ->limit(2)->get();

        // Only a positively identified legacy request may use a permanent
        // grant. Missing, duplicated or foreign request evidence is ambiguous.
        if ($requests->count() !== 1) {
            return true;
        }

        $request = $requests->first();
        $payload = $request?->getAttribute('payload');
        $order = CommercialOrder::query()->whereKey($orderId)
            ->where('organization_id', $organizationId)->first();

        return $order === null
            || $request === null
            || $request->getAttribute('organization_id') !== $organizationId
            || $request->getAttribute('actor_user_id') !== $order->getAttribute('requester_user_id')
            || ! is_array($payload)
            || ($payload['product_id'] ?? null) !== $order->getAttribute('product_id')
            || ($payload['status'] ?? null) !== 'requested'
            || array_key_exists('plan_selection', $payload);
    }

    public function forProduct(string $productId): ?EntitlementPolicy
    {
        $product = Product::query()->find($productId);
        if ($product === null) {
            return null;
        }

        $policies = EntitlementPolicy::query()
            ->where('product_id', $productId)
            ->where('status', 'active')
            ->oldest('created_at')->oldest('id')->get();

        $eligible = $this->eligibleCapabilities($product, $policies->pluck('capability')->all());

        return $policies->first(fn (EntitlementPolicy $policy): bool => in_array($policy->getAttribute('capability'), $eligible, true));
    }

    /**
     * Apply the same policy boundary to purchase listings, owner diagnostics
     * and fulfillment. Callers supply only active policies for this product.
     *
     * @param  array<array-key, mixed>  $capabilities
     * @return list<string>
     */
    public function eligibleCapabilities(Product $product, array $capabilities): array
    {
        $capabilities = array_values(array_filter($capabilities, static fn (mixed $value): bool => is_string($value) && $value !== ''));
        $slug = (string) $product->getAttribute('slug');
        $profile = $this->profiles->forSlug($slug);

        if ($profile === null && ! in_array($slug, $this->catalog->slugs(), true)) {
            // Preserve existing owner-managed manual products outside the canonical registry.
            return array_values(array_unique($capabilities));
        }

        // No canonical product may silently fall back to a generic policy.
        if ($profile === null
            || ! $profile->allowsStatus('active')
            || $product->getAttribute('status') !== 'active'
            || $product->getAttribute('lifecycle') !== 'available'
            || ! $product->getAttribute('licensing_enabled')) {
            return [];
        }

        return in_array($profile->capability, $capabilities, true) ? [$profile->capability] : [];
    }
}
