<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Services\Licensing\Kslp\KslpEntitlementResolver;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;

/**
 * Revalidate the exact linked paid term without granting access or signing.
 * A future activation/lease writer must keep the enclosing transaction and
 * order lock through its authorization and mutation, not cache this result.
 */
final class CloudOSPaidOrderAccess
{
    public function __construct(
        private readonly CloudOSPaidOrderEvidence $evidence,
        private readonly CommercialFulfillmentPolicy $policies,
        private readonly KslpEntitlementResolver $nativePlans,
    ) {}

    public function assertEligible(string $orderId, string $organizationId, string $licenseId): void
    {
        DB::transaction(function () use ($orderId, $organizationId, $licenseId): void {
            $order = CommercialOrder::query()->whereKey($orderId)->where('organization_id', $organizationId)
                ->lockForUpdate()->first();
            if ($order === null) {
                throw new DomainException('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
            }

            $start = $order->getAttribute('confirmed_at');
            $reference = $order->getAttribute('confirmation_reference');
            if (! $start instanceof DateTimeInterface || ! is_string($reference) || trim($reference) === '') {
                throw new DomainException('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
            }

            $term = DB::table('cloudos_paid_order_terms')->where('order_id', $orderId)->first();
            if ($term === null) {
                throw new DomainException('CLOUDOS_PAID_GRANT_LINK_CONFLICT');
            }
            $expected = $this->evidence->inspect($orderId, $organizationId,
                $this->evidence->effectiveStartForPreparedTerm($order, (array) $term));
            if ($expected['starts_at']->gt(now()) || $expected['expires_at']->lte(now())) {
                throw new DomainException('CLOUDOS_PAID_TERM_INACTIVE');
            }

            $productId = (string) $order->getAttribute('product_id');
            $policy = $this->policies->forProduct($productId);
            if ($policy === null || $term->entitlement_id === null
                || $term->organization_id !== $organizationId || $term->product_id !== $productId
                || $term->plan !== $expected['plan'] || $term->period !== $expected['period']
                || $term->currency !== $order->getAttribute('currency')
                || (int) $term->amount_minor !== $order->getAttribute('amount_minor')
                || ! hash_equals(hash('sha256', $reference), (string) $term->confirmation_sha256)
                || CarbonImmutable::parse($term->starts_at, 'UTC')->getTimestamp() !== $expected['starts_at']->getTimestamp()
                || CarbonImmutable::parse($term->expires_at, 'UTC')->getTimestamp() !== $expected['expires_at']->getTimestamp()) {
                throw new DomainException('CLOUDOS_PAID_GRANT_LINK_CONFLICT');
            }

            $grant = Entitlement::query()->whereKey($term->entitlement_id)->lockForUpdate()->first();
            $native = DB::table('kslp_licenses')->where('id', $licenseId)
                ->where('commercial_order_id', $orderId)->lockForUpdate()->first();
            if ($grant === null || $native === null
                || $grant->getAttribute('organization_id') !== $organizationId
                || $grant->getAttribute('product_id') !== $productId
                || $grant->getAttribute('policy_id') !== $policy->getKey()
                || $grant->getAttribute('capability') !== CloudOSProductCatalog::CAPABILITY
                || $grant->getAttribute('idempotency_key') !== 'commercial-order:'.$orderId
                || $grant->getAttribute('status') !== 'active'
                || $grant->getAttribute('starts_at')?->getTimestamp() !== $expected['starts_at']->getTimestamp()
                || $grant->getAttribute('ends_at')?->getTimestamp() !== $expected['expires_at']->getTimestamp()
                || $native->customer_id !== $organizationId || $native->product !== 'KMJ_CLOUDOS'
                || $native->issuer_organization_id !== null || $native->plan !== $term->plan
                || $native->status !== 'active' || $native->revoked_at !== null || $native->grace_until !== null
                || CarbonImmutable::parse($native->starts_at, 'UTC')->getTimestamp() !== $expected['starts_at']->getTimestamp()
                || CarbonImmutable::parse($native->expires_at, 'UTC')->getTimestamp() !== $expected['expires_at']->getTimestamp()) {
                throw new DomainException('CLOUDOS_PAID_GRANT_LINK_CONFLICT');
            }

            $this->nativePlans->resolve((array) $native);
        }, 3);
    }
}
