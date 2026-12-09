<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Models\User;
use App\Services\Licensing\Kslp\KslpEntitlementResolver;
use App\Services\PlatformOwnerAccess;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Organizations\Services\OrganizationCapabilityContext;

/**
 * Persist an explicitly prepared initial paid term, not an entitlement grant.
 * A future fulfillment operation must revalidate the order under its lock
 * and atomically link the resulting entitlement and KSLP license.
 */
final class CloudOSPaidOrderTermPreparation
{
    public function __construct(
        private readonly PlatformOwnerAccess $owners,
        private readonly OrganizationCapabilityContext $capabilities,
        private readonly CloudOSPaidOrderEvidence $evidence,
        private readonly KslpEntitlementResolver $nativePlans,
    ) {}

    public function prepare(int $actorUserId, string $orderId, string $reason, ?string $previousOrderId = null, string $transition = 'standard'): object
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new DomainException('CLOUDOS_PAID_TERM_REASON_REQUIRED');
        }

        if (! in_array($transition, ['standard', 'scheduled_renewal', 'scheduled_upgrade'], true)
            || ($transition !== 'standard' && $previousOrderId === null)) {
            throw new DomainException('CLOUDOS_PAID_TRANSITION_INVALID');
        }

        if (! Str::isUuid($orderId) || ($previousOrderId !== null
            && (! Str::isUuid($previousOrderId) || $previousOrderId === $orderId))) {
            throw new DomainException('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID');
        }

        return DB::transaction(function () use ($actorUserId, $orderId, $reason, $previousOrderId, $transition): object {
            $actor = User::query()->find($actorUserId);
            if (! $actor instanceof User || ! $this->owners->allows($actor)) {
                throw new DomainException('CLOUDOS_PAID_TERM_OWNER_REQUIRED');
            }

            // Serialize with refund recording, including conflicting retries.
            $order = CommercialOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            if ($order === null) {
                throw new DomainException('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
            }

            $organizationId = (string) $order->getAttribute('organization_id');
            $organization = DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->first();
            $requester = User::query()->find($order->getAttribute('requester_user_id'));
            if ($organization === null || ! $requester instanceof User
                || ! $requester->hasVerifiedEmail()
                || ! $this->capabilities->allows($requester->id, $organizationId, 'commerce.purchase')) {
                throw new DomainException('CLOUDOS_PAID_TERM_REQUESTER_REQUIRED');
            }

            // Initial term starts at recorded confirmation; renewals require
            // a separate contract, never a fresh arbitrary start on replay.
            $start = $order->getAttribute('confirmed_at');
            if (! $start instanceof DateTimeInterface || CarbonImmutable::instance($start)->gt(now())) {
                throw new DomainException('CLOUDOS_PAID_TERM_START_INVALID');
            }

            $term = $this->evidence->inspect($orderId, $organizationId, $start);
            $effectiveStart = $this->assertRenewalPredecessor(
                $orderId,
                $previousOrderId,
                $organizationId,
                (string) $order->getAttribute('product_id'),
                $term['plan'],
                $start,
                $transition,
            );
            $term = $this->evidence->inspect($orderId, $organizationId, $effectiveStart);
            // A priced plan must also exist in the current native license
            // authority. Do not prepare an order for an unsignable plan.
            $this->nativePlans->resolve([
                'product' => 'KMJ_CLOUDOS',
                'plan' => $term['plan'],
                'issuer_organization_id' => null,
            ]);
            if ($transition === 'standard' && $term['starts_at']->gt(now())) {
                throw new DomainException('CLOUDOS_PAID_TERM_START_INVALID');
            }
            if ($term['expires_at']->lte(now())) {
                throw new DomainException('CLOUDOS_PAID_TERM_EXPIRED');
            }
            $reference = $order->getAttribute('confirmation_reference');
            if (! is_string($reference) || trim($reference) === '') {
                throw new DomainException('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
            }

            $record = [
                'previous_order_id' => $previousOrderId,
                'transition' => $transition,
                'organization_id' => $organizationId,
                'product_id' => (string) $order->getAttribute('product_id'),
                'plan' => $term['plan'],
                'period' => $term['period'],
                'starts_at' => $term['starts_at']->utc()->format('Y-m-d H:i:s'),
                'expires_at' => $term['expires_at']->utc()->format('Y-m-d H:i:s'),
                'currency' => 'INR',
                'amount_minor' => (int) $order->getAttribute('amount_minor'),
                'confirmation_sha256' => hash('sha256', $reference),
            ];

            $existing = DB::table('cloudos_paid_order_terms')->where('order_id', $orderId)->first();
            if ($existing !== null) {
                foreach ($record as $field => $value) {
                    $actual = match ($field) {
                        'starts_at', 'expires_at' => CarbonImmutable::parse($existing->{$field}, 'UTC')->utc()->format('Y-m-d H:i:s'),
                        'amount_minor' => (int) $existing->{$field},
                        default => $existing->{$field},
                    };
                    if ($actual !== $value) {
                        throw new DomainException('CLOUDOS_PAID_TERM_PREPARATION_CONFLICT');
                    }
                }

                return $existing;
            }

            DB::table('cloudos_paid_order_terms')->insert($record + [
                'order_id' => $orderId,
                'prepared_by_user_id' => $actorUserId,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return DB::table('cloudos_paid_order_terms')->where('order_id', $orderId)->firstOrFail();
        }, 3);
    }

    private function assertRenewalPredecessor(
        string $orderId,
        ?string $previousOrderId,
        string $organizationId,
        string $productId,
        string $plan,
        DateTimeInterface $start,
        string $transition,
    ): DateTimeInterface {
        $previousTerms = DB::table('cloudos_paid_order_terms')
            ->where('organization_id', $organizationId)->where('product_id', $productId)
            ->whereNotNull('entitlement_id')->where('order_id', '!=', $orderId);
        if ($previousOrderId === null) {
            if ($previousTerms->exists()) {
                throw new DomainException('CLOUDOS_PAID_RENEWAL_PREDECESSOR_REQUIRED');
            }

            return $start;
        }

        $previousOrder = CommercialOrder::query()->whereKey($previousOrderId)
            ->where('organization_id', $organizationId)->lockForUpdate()->first();
        $previous = $previousTerms->orderByDesc('expires_at')->orderByDesc('order_id')->first();
        if ($previousOrder === null || $previous === null || $previous->order_id !== $previousOrderId
            || $previousOrder->getAttribute('product_id') !== $productId
            || ($transition === 'scheduled_upgrade'
                ? ($previous->plan !== 'professional' || $plan !== 'business')
                : $previous->plan !== $plan)
            || ($transition === 'standard' && CarbonImmutable::parse($previous->expires_at, 'UTC')->gt($start))) {
            throw new DomainException('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID');
        }

        // A scheduled successor is fully paid at the published price and
        // begins no earlier than the predecessor's expiry. No mid-term
        // conversion, proration, credit or old-license mutation is implied.
        $previousStart = $previousOrder->getAttribute('confirmed_at');
        $previousReference = $previousOrder->getAttribute('confirmation_reference');
        $policy = app(CommercialFulfillmentPolicy::class)->forProduct($productId);
        if (! $previousStart instanceof DateTimeInterface || ! is_string($previousReference)
            || trim($previousReference) === '' || $policy === null
            || $previous->currency !== $previousOrder->getAttribute('currency')
            || (int) $previous->amount_minor !== $previousOrder->getAttribute('amount_minor')
            || ! hash_equals(hash('sha256', $previousReference), (string) $previous->confirmation_sha256)) {
            throw new DomainException('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID');
        }
        $expected = $this->evidence->inspect($previousOrderId, $organizationId,
            $this->evidence->effectiveStartForPreparedTerm($previousOrder, (array) $previous));

        $grant = Entitlement::query()->whereKey($previous->entitlement_id)->lockForUpdate()->first();
        $native = DB::table('kslp_licenses')->where('commercial_order_id', $previousOrderId)->lockForUpdate()->first();
        if ($grant === null || $native === null
            || $expected['plan'] !== $previous->plan || $expected['period'] !== $previous->period
            || $expected['starts_at']->getTimestamp() !== CarbonImmutable::parse($previous->starts_at, 'UTC')->getTimestamp()
            || $expected['expires_at']->getTimestamp() !== CarbonImmutable::parse($previous->expires_at, 'UTC')->getTimestamp()
            || $grant->getAttribute('organization_id') !== $organizationId
            || $grant->getAttribute('product_id') !== $productId
            || $grant->getAttribute('policy_id') !== $policy->getKey()
            || $grant->getAttribute('capability') !== CloudOSProductCatalog::CAPABILITY
            || $grant->getAttribute('idempotency_key') !== 'commercial-order:'.$previousOrderId
            || $grant->getAttribute('status') !== 'active'
            || $grant->getAttribute('starts_at')?->getTimestamp() !== $expected['starts_at']->getTimestamp()
            || $grant->getAttribute('ends_at')?->getTimestamp() !== $expected['expires_at']->getTimestamp()
            || $native->customer_id !== $organizationId || $native->product !== 'KMJ_CLOUDOS'
            || $native->issuer_organization_id !== null || $native->plan !== $previous->plan
            || $native->status !== 'active' || $native->revoked_at !== null || $native->grace_until !== null
            || CarbonImmutable::parse($native->starts_at, 'UTC')->getTimestamp() !== $expected['starts_at']->getTimestamp()
            || CarbonImmutable::parse($native->expires_at, 'UTC')->getTimestamp() !== $expected['expires_at']->getTimestamp()) {
            throw new DomainException('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID');
        }

        if (DB::table('cloudos_paid_order_terms')->where('previous_order_id', $previousOrderId)
            ->where('order_id', '!=', $orderId)->exists()) {
            throw new DomainException('CLOUDOS_PAID_RENEWAL_ALREADY_PREPARED');
        }

        $previousEnd = CarbonImmutable::parse($previous->expires_at, 'UTC');

        return $previousEnd->gt($start) ? $previousEnd : $start;
    }
}
