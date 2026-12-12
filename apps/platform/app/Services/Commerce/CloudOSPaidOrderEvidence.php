<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;

/**
 * Read-only qualification for a proposed paid CloudOS term.
 * This is not settlement verification or permission to issue a license.
 */
final class CloudOSPaidOrderEvidence
{
    public function __construct(
        private readonly ProductionOrderEvidence $payments,
        private readonly CommercialFulfillmentPolicy $policies,
        private readonly CloudOSPaidTerm $terms,
    ) {}

    /**
     * Derive the scheduled start from the exact predecessor, never a
     * client-supplied date. Callers must hold the current order lock.
     *
     * @param  array<array-key, mixed>  $term
     */
    public function effectiveStartForPreparedTerm(CommercialOrder $order, array $term): DateTimeInterface
    {
        $confirmed = $order->getAttribute('confirmed_at');
        if (! $confirmed instanceof DateTimeInterface) {
            throw new DomainException('CLOUDOS_PAID_TERM_START_INVALID');
        }
        $transition = $term['transition'] ?? null;
        if ($transition === 'standard') {
            return $confirmed;
        }
        $previousId = $term['previous_order_id'] ?? null;
        if (! in_array($transition, ['scheduled_renewal', 'scheduled_upgrade'], true)
            || ! is_string($previousId) || $previousId === $order->getKey()) {
            throw new DomainException('CLOUDOS_PAID_TRANSITION_INVALID');
        }
        $previous = DB::table('cloudos_paid_order_terms')->where('order_id', $previousId)
            ->where('organization_id', $order->getAttribute('organization_id'))
            ->where('product_id', $order->getAttribute('product_id'))
            ->whereNotNull('entitlement_id')->first();
        if ($previous === null
            || ($transition === 'scheduled_upgrade'
                ? ($previous->plan !== 'professional' || ($term['plan'] ?? null) !== 'business')
                : $previous->plan !== ($term['plan'] ?? null))) {
            throw new DomainException('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID');
        }

        $end = CarbonImmutable::parse($previous->expires_at, 'UTC');

        return $end->gt($confirmed) ? $end : $confirmed;
    }

    /** @return array{plan: string, period: string, starts_at: CarbonImmutable, expires_at: CarbonImmutable} */
    public function inspect(string $orderId, string $organizationId, DateTimeInterface $proposedStart): array
    {
        $order = CommercialOrder::query()->whereKey($orderId)
            ->where('organization_id', $organizationId)->first();
        if ($order === null || ! $this->payments->permits($orderId)) {
            throw new DomainException('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
        }

        $productId = (string) $order->getAttribute('product_id');
        $product = Product::query()->find($productId);
        $policy = $this->policies->forProduct($productId);
        if ($product === null || $product->getAttribute('slug') !== CloudOSProductCatalog::SLUG
            || $policy === null || $policy->getAttribute('capability') !== CloudOSProductCatalog::CAPABILITY) {
            throw new DomainException('CLOUDOS_PAID_PRODUCT_POLICY_REQUIRED');
        }

        $records = CommercialLedgerEntry::query()
            ->where('order_id', $orderId)
            ->whereIn('event_type', ['commerce.order.requested', 'commerce.order.quote_approved', 'commerce.order.quote_accepted', 'commerce.order.confirmed', 'commerce.order.cancelled'])
            ->orderBy('sequence')->limit(5)->get();
        if ($records->count() !== 4
            || $records->pluck('event_type')->all() !== ['commerce.order.requested', 'commerce.order.quote_approved', 'commerce.order.quote_accepted', 'commerce.order.confirmed']
            || $records->contains(fn (CommercialLedgerEntry $entry): bool => $entry->getAttribute('organization_id') !== $organizationId)) {
            throw new DomainException('CLOUDOS_PAID_LEDGER_REQUIRED');
        }

        $events = $records->keyBy('event_type');
        $request = $events->get('commerce.order.requested');
        $approved = $events->get('commerce.order.quote_approved');
        $accepted = $events->get('commerce.order.quote_accepted');
        $confirmed = $events->get('commerce.order.confirmed');
        if ($request === null || $approved === null || $accepted === null || $confirmed === null) {
            throw new DomainException('CLOUDOS_PAID_LEDGER_REQUIRED');
        }
        $requester = $order->getAttribute('requester_user_id');
        $intent = $request->getAttribute('payload');
        $selection = is_array($intent) ? ($intent['plan_selection'] ?? null) : null;
        $quote = $approved->getAttribute('payload');
        $payment = $confirmed->getAttribute('payload');
        $amount = $order->getAttribute('amount_minor');
        if (! is_array($selection) || ! is_array($quote) || ! is_array($payment)
            || $request->getAttribute('actor_user_id') !== $requester
            || $accepted->getAttribute('actor_user_id') !== $requester
            || $accepted->getAttribute('payload') !== $quote
            || ($intent['product_id'] ?? null) !== $productId
            || ($intent['status'] ?? null) !== 'requested'
            || $order->getAttribute('currency') !== 'INR'
            || ! is_int($amount) || $amount < 1
            || ($quote['total_minor'] ?? null) !== $amount
            || ($payment['amount_minor'] ?? null) !== $amount
            || ($payment['currency'] ?? null) !== 'INR'
            || ($payment['status'] ?? null) !== 'confirmed'
            || ($payment['confirmation_reference'] ?? null) !== $order->getAttribute('confirmation_reference')) {
            throw new DomainException('CLOUDOS_PAID_LEDGER_MISMATCH');
        }

        // Require the immutable pricebook provenance captured when the request
        // was placed; do not reprice an existing accepted order against today's list.
        $version = $selection['pricebook_version'] ?? null;
        $digest = $selection['pricebook_sha256'] ?? null;
        if (! is_string($version) || preg_match('/\A[A-Za-z0-9._-]{1,80}\z/D', $version) !== 1
            || ! is_string($digest) || preg_match('/\A[a-f0-9]{64}\z/D', $digest) !== 1) {
            throw new DomainException('CLOUDOS_PAID_PRICEBOOK_EVIDENCE_REQUIRED');
        }

        // Until explicit partial-refund terms exist, any refund requires review.
        if (DB::table('commerce_order_refund_records')->where('order_id', $orderId)->exists()) {
            throw new DomainException('CLOUDOS_PAID_REFUND_REVIEW_REQUIRED');
        }

        $confirmedAt = $order->getAttribute('confirmed_at');
        if (! $confirmedAt instanceof DateTimeInterface || $proposedStart < $confirmedAt) {
            throw new DomainException('CLOUDOS_PAID_TERM_START_INVALID');
        }

        return $this->terms->resolve($selection, $quote, $proposedStart);
    }
}
