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
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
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

    public function prepare(int $actorUserId, string $orderId, string $reason): object
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new DomainException('CLOUDOS_PAID_TERM_REASON_REQUIRED');
        }

        return DB::transaction(function () use ($actorUserId, $orderId, $reason): object {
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
            if (! $start instanceof DateTimeInterface) {
                throw new DomainException('CLOUDOS_PAID_TERM_START_INVALID');
            }

            $term = $this->evidence->inspect($orderId, $organizationId, $start);
            // A priced plan must also exist in the current native license
            // authority. Do not prepare an order for an unsignable plan.
            $this->nativePlans->resolve([
                'product' => 'KMJ_CLOUDOS',
                'plan' => $term['plan'],
                'issuer_organization_id' => null,
            ]);
            if ($term['starts_at']->gt(now())) {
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
}
