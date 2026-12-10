<?php

declare(strict_types=1);

namespace App\Services\Payments;

use DomainException;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;

/**
 * The accepted immutable commercial quote is the amount authority for
 * Cashfree sandbox order creation and reconciliation, never a browser value.
 */
final class AcceptedSandboxQuote
{
    public function amountMinor(CommercialOrder $order): int
    {
        $entries = CommercialLedgerEntry::query()->where('order_id', $order->getKey())
            ->whereIn('event_type', ['commerce.order.requested', 'commerce.order.quote_approved', 'commerce.order.quote_accepted'])
            ->orderBy('sequence')->limit(4)->get();
        if ($entries->count() !== 3
            || $entries->pluck('event_type')->all() !== ['commerce.order.requested', 'commerce.order.quote_approved', 'commerce.order.quote_accepted']
            || $entries->contains(fn (CommercialLedgerEntry $entry): bool => $entry->getAttribute('organization_id') !== $order->getAttribute('organization_id'))) {
            throw new DomainException('SANDBOX_ACCEPTED_QUOTE_REQUIRED');
        }

        $events = $entries->keyBy('event_type');
        $request = $events->get('commerce.order.requested');
        $approved = $events->get('commerce.order.quote_approved');
        $accepted = $events->get('commerce.order.quote_accepted');
        if ($request === null || $approved === null || $accepted === null) {
            throw new DomainException('SANDBOX_ACCEPTED_QUOTE_REQUIRED');
        }
        $intent = $request->getAttribute('payload');
        $quote = $approved->getAttribute('payload');
        $requester = $order->getAttribute('requester_user_id');
        if (! is_array($intent) || ! is_array($quote)
            || ($intent['product_id'] ?? null) !== $order->getAttribute('product_id')
            || ($intent['status'] ?? null) !== 'requested'
            || $request->getAttribute('actor_user_id') !== $requester
            || $accepted->getAttribute('actor_user_id') !== $requester
            || $accepted->getAttribute('payload') !== $quote
            || ($quote['currency'] ?? null) !== 'INR') {
            throw new DomainException('SANDBOX_ACCEPTED_QUOTE_REQUIRED');
        }

        $subtotal = $quote['subtotal_minor'] ?? null;
        $tax = $quote['tax_minor'] ?? null;
        $total = $quote['total_minor'] ?? null;
        if (! is_int($subtotal) || $subtotal < 1 || ! is_int($tax) || $tax < 0
            || $subtotal > PHP_INT_MAX - $tax
            || ! is_int($total) || $total !== $subtotal + $tax
            || $total < 100 || $total > 100000000) {
            throw new DomainException('SANDBOX_ACCEPTED_QUOTE_REQUIRED');
        }
        if (array_key_exists('plan_selection', $intent)) {
            $selection = $intent['plan_selection'];
            if (! is_array($selection) || ($selection['currency'] ?? null) !== 'INR'
                || ($selection['subtotal_minor'] ?? null) !== $subtotal) {
                throw new DomainException('SANDBOX_ACCEPTED_QUOTE_REQUIRED');
            }
        }

        return $total;
    }
}
