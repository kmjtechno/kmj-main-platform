<?php

namespace KMJ\MainPlatform\Commerce\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use KMJ\MainPlatform\Commerce\Contracts\DomainEventRecorder;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;

final class CommercialOrderService
{
    public function __construct(private readonly DomainEventRecorder $events) {}

    /** @param array<string, int|string>|null $planSelection */
    public function request(
        string $organizationId,
        string $productId,
        int $requesterUserId,
        string $idempotencyKey,
        ?array $planSelection = null,
    ): CommercialOrder {
        $organizationId = trim($organizationId);
        $productId = trim($productId);
        $idempotencyKey = trim($idempotencyKey);

        if ($organizationId === '' || $productId === '' || $requesterUserId < 1 || $idempotencyKey === '') {
            throw new InvalidArgumentException('Organization, product, requester and idempotency key are required.');
        }

        return DB::transaction(function () use ($organizationId, $productId, $requesterUserId, $idempotencyKey, $planSelection): CommercialOrder {
            $order = CommercialOrder::query()->firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'organization_id' => $organizationId,
                    'product_id' => $productId,
                    'requester_user_id' => $requesterUserId,
                    'status' => 'requested',
                ],
            );

            $this->assertRequestMatches($order, $organizationId, $productId, $requesterUserId);

            if ($order->wasRecentlyCreated) {
                $this->record($order, $requesterUserId, 'commerce.order.requested', [
                    'product_id' => $productId,
                    'status' => 'requested',
                    ...($planSelection === null ? [] : ['plan_selection' => $planSelection]),
                ]);
            } else {
                $requests = CommercialLedgerEntry::query()
                    ->where('order_id', $order->getKey())
                    ->where('event_type', 'commerce.order.requested')
                    ->limit(2)->get();
                $entry = $requests->first();
                $payload = $entry?->getAttribute('payload');
                if ($requests->count() !== 1 || $entry === null
                    || $entry->getAttribute('organization_id') !== $organizationId
                    || $entry->getAttribute('actor_user_id') !== $requesterUserId
                    || ! is_array($payload)
                    || ($payload['product_id'] ?? null) !== $productId
                    || ($payload['status'] ?? null) !== 'requested'
                    || (array_key_exists('plan_selection', $payload) && ! is_array($payload['plan_selection']))) {
                    throw new DomainException('Existing order request evidence requires review.');
                }
                $existingPlan = $payload['plan_selection'] ?? null;
                // Historical requests have no pricebook provenance. Permit
                // an exact legacy replay without rewriting its ledger entry.
                $comparison = $planSelection;
                if (is_array($existingPlan) && is_array($comparison)
                    && ! array_key_exists('pricebook_version', $existingPlan)
                    && ! array_key_exists('pricebook_sha256', $existingPlan)) {
                    unset($comparison['pricebook_version'], $comparison['pricebook_sha256']);
                }
                if ($existingPlan !== $comparison) {
                    throw new DomainException('Idempotency key was already used for a different plan selection.');
                }
            }

            return $order;
        });
    }

    /**
     * Record a single owner-approved INR amount before external payment.
     * The tax amount is supplied by the owner, not inferred from a list price.
     */
    public function approveQuote(
        string $orderId,
        int $actorUserId,
        int $subtotalMinor,
        int $taxMinor,
    ): CommercialOrder {
        if ($orderId === '' || $actorUserId < 1 || $subtotalMinor < 1 || $taxMinor < 0 || $subtotalMinor > PHP_INT_MAX - $taxMinor) {
            throw new InvalidArgumentException('A valid order, actor, positive subtotal and nonnegative tax are required.');
        }

        return DB::transaction(function () use ($orderId, $actorUserId, $subtotalMinor, $taxMinor): CommercialOrder {
            $order = CommercialOrder::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->status !== 'requested') {
                throw new DomainException('Only a requested order can receive a quote.');
            }

            $quote = [
                'currency' => 'INR',
                'subtotal_minor' => $subtotalMinor,
                'tax_minor' => $taxMinor,
                'total_minor' => $subtotalMinor + $taxMinor,
            ];
            $request = $this->requireRequestPayload($order);
            $existing = $this->ledgerPayload($order, 'commerce.order.quote_approved');
            if ($existing !== null) {
                if ($existing !== $quote) {
                    throw new DomainException('The approved quote is immutable. Cancel and create a new order to change it.');
                }

                return $order;
            }

            $selection = $request['plan_selection'] ?? null;
            if (is_array($selection) && (($selection['currency'] ?? null) !== 'INR' || ($selection['subtotal_minor'] ?? null) !== $subtotalMinor)) {
                throw new DomainException('Quote subtotal must match the server-recorded published plan.');
            }

            $this->record($order, $actorUserId, 'commerce.order.quote_approved', $quote);

            return $order;
        });
    }

    /** @return array<string, mixed>|null */
    private function ledgerPayload(CommercialOrder $order, string $eventType): ?array
    {
        $entries = CommercialLedgerEntry::query()
            ->where('order_id', $order->getKey())
            ->where('event_type', $eventType)
            ->limit(2)->get();

        if ($entries->isEmpty()) {
            return null;
        }

        $entry = $entries->first();
        $payload = $entry?->getAttribute('payload');
        if ($entries->count() !== 1 || $entry === null
            || $entry->getAttribute('organization_id') !== $order->organization_id
            || ! is_array($payload)) {
            throw new DomainException('Commercial ledger evidence requires review.');
        }

        if (in_array($eventType, ['commerce.order.requested', 'commerce.order.quote_accepted'], true)
            && $entry->getAttribute('actor_user_id') !== $order->requester_user_id) {
            throw new DomainException('Commercial ledger evidence requires review.');
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function requireRequestPayload(CommercialOrder $order): array
    {
        $request = $this->ledgerPayload($order, 'commerce.order.requested');
        if ($request === null
            || ($request['product_id'] ?? null) !== $order->product_id
            || ($request['status'] ?? null) !== 'requested'
            || (array_key_exists('plan_selection', $request) && ! is_array($request['plan_selection']))) {
            throw new DomainException('Original commercial order request evidence requires review.');
        }

        return $request;
    }

    public function confirm(
        string $orderId,
        int $actorUserId,
        string $currency,
        int $amountMinor,
        string $confirmationReference,
    ): CommercialOrder {
        $currency = strtoupper(trim($currency));
        $confirmationReference = trim($confirmationReference);

        if ($orderId === '' || $actorUserId < 1 || $amountMinor < 1 || ! preg_match('/^[A-Z]{3}$/', $currency) || $confirmationReference === '') {
            throw new InvalidArgumentException('A valid order, actor, currency, positive amount and confirmation reference are required.');
        }

        return DB::transaction(function () use ($orderId, $actorUserId, $currency, $amountMinor, $confirmationReference): CommercialOrder {
            $order = CommercialOrder::query()->lockForUpdate()->findOrFail($orderId);

            if ($order->status === 'confirmed') {
                $this->assertConfirmationMatches($order, $currency, $amountMinor, $confirmationReference);

                return $order;
            }

            if ($order->status !== 'requested') {
                throw new DomainException('Only a requested commercial order can be confirmed.');
            }

            $request = $this->requireRequestPayload($order);
            $quote = $this->ledgerPayload($order, 'commerce.order.quote_approved');
            if (is_array($request['plan_selection'] ?? null) && $quote === null) {
                throw new DomainException('Approve the final order quote before confirming a published plan payment.');
            }

            if ($quote !== null && (($quote['currency'] ?? null) !== $currency || ($quote['total_minor'] ?? null) !== $amountMinor)) {
                throw new DomainException('Payment evidence does not match the approved quote.');
            }

            if ($quote !== null) {
                $acceptance = $this->ledgerPayload($order, 'commerce.order.quote_accepted');
                if ($acceptance !== $quote) {
                    throw new DomainException('The requester must accept the exact approved quote before payment confirmation.');
                }
            }

            if (CommercialOrder::query()
                ->where('confirmation_reference', $confirmationReference)
                ->whereKeyNot($order->getKey())
                ->exists()) {
                throw new DomainException('Confirmation reference is already attached to another commercial order.');
            }

            $order->forceFill([
                'status' => 'confirmed',
                'currency' => $currency,
                'amount_minor' => $amountMinor,
                'confirmation_reference' => $confirmationReference,
                'confirmed_at' => now(),
            ])->save();

            $this->record($order, $actorUserId, 'commerce.order.confirmed', [
                'currency' => $currency,
                'amount_minor' => $amountMinor,
                'confirmation_reference' => $confirmationReference,
                'status' => 'confirmed',
            ]);

            return $order->refresh();
        });
    }

    public function acceptQuote(string $orderId, int $requesterUserId, int $expectedTotalMinor): CommercialOrder
    {
        if ($orderId === '' || $requesterUserId < 1 || $expectedTotalMinor < 1) {
            throw new InvalidArgumentException('A valid order, requester and expected total are required.');
        }

        return DB::transaction(function () use ($orderId, $requesterUserId, $expectedTotalMinor): CommercialOrder {
            $order = CommercialOrder::query()->lockForUpdate()->findOrFail($orderId);
            if ($order->requester_user_id !== $requesterUserId || $order->status !== 'requested') {
                throw new DomainException('Only the requester may accept a quote for a requested order.');
            }

            $this->requireRequestPayload($order);
            $quote = $this->ledgerPayload($order, 'commerce.order.quote_approved');
            if ($quote === null || ($quote['currency'] ?? null) !== 'INR' || ($quote['total_minor'] ?? null) !== $expectedTotalMinor) {
                throw new DomainException('The approved quote is unavailable or does not match the accepted total.');
            }

            $accepted = $this->ledgerPayload($order, 'commerce.order.quote_accepted');
            if ($accepted !== null) {
                if ($accepted !== $quote) {
                    throw new DomainException('Existing acceptance does not match the approved quote.');
                }

                return $order;
            }

            $this->record($order, $requesterUserId, 'commerce.order.quote_accepted', $quote);

            return $order;
        });
    }

    public function cancel(string $orderId, int $actorUserId, ?string $reason = null): CommercialOrder
    {
        $reason = $reason === null ? null : trim($reason);

        if ($orderId === '' || $actorUserId < 1) {
            throw new InvalidArgumentException('A valid order and actor are required.');
        }

        return DB::transaction(function () use ($orderId, $actorUserId, $reason): CommercialOrder {
            $order = CommercialOrder::query()->lockForUpdate()->findOrFail($orderId);

            if ($order->status === 'cancelled') {
                return $order;
            }

            if ($order->status !== 'requested') {
                throw new DomainException('Only a requested commercial order can be cancelled.');
            }

            $order->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ])->save();

            $this->record($order, $actorUserId, 'commerce.order.cancelled', [
                'reason' => $reason,
                'status' => 'cancelled',
            ]);

            return $order->refresh();
        });
    }

    private function assertRequestMatches(
        CommercialOrder $order,
        string $organizationId,
        string $productId,
        int $requesterUserId,
    ): void {
        if (
            $order->organization_id !== $organizationId
            || $order->product_id !== $productId
            || $order->requester_user_id !== $requesterUserId
        ) {
            throw new DomainException('Idempotency key was already used for a different commercial order request.');
        }
    }

    private function assertConfirmationMatches(
        CommercialOrder $order,
        string $currency,
        int $amountMinor,
        string $confirmationReference,
    ): void {
        if (
            $order->currency !== $currency
            || $order->amount_minor !== $amountMinor
            || $order->confirmation_reference !== $confirmationReference
        ) {
            throw new DomainException('Confirmed order cannot be replayed with different commercial facts.');
        }
    }

    /** @param array<string, mixed> $payload */
    private function record(CommercialOrder $order, ?int $actorUserId, string $eventType, array $payload): void
    {
        $occurredAt = now();

        CommercialLedgerEntry::query()->create([
            'order_id' => $order->getKey(),
            'organization_id' => $order->organization_id,
            'actor_user_id' => $actorUserId,
            'event_type' => $eventType,
            'payload' => $payload,
            'occurred_at' => $occurredAt,
        ]);

        $this->events->recordDomainEvent(
            $eventType,
            'commercial_order',
            (string) $order->getKey(),
            $payload,
            $order->organization_id,
            'commercial-order:'.$order->getKey().':'.$eventType,
            $occurredAt,
        );
    }
}
