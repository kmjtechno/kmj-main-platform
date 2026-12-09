<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\Staff\PlatformStaffAuthority;
use DomainException;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Entitlements\Services\EntitlementRevoker;

/**
 * Explicit owner action: after a full refund is recorded, revoke only the entitlement
 * issued for that exact order. Never infer ownership from organization/product alone.
 * Unlinked legacy grants require separate review. A refund does not move money here.
 */
final class RefundEntitlementRevoker
{
    public function __construct(
        private readonly PlatformStaffAuthority $authority,
        private readonly EntitlementRevoker $revoker,
        private readonly OrderRefundLedger $refunds,
    ) {}

    /** @return array{order_id: string, revoked: int, already_revoked: int} */
    public function revoke(int $actorUserId, string $orderId): array
    {
        $actor = User::query()->find($actorUserId);
        if (! $actor instanceof User || ! $this->authority->allows($actor, PlatformStaffAuthority::ENTITLEMENT_REVOKE_AFTER_REFUND)) {
            throw new DomainException('REFUND_REVOKE_NOT_AUTHORIZED');
        }

        return DB::transaction(function () use ($actorUserId, $orderId): array {
            $order = DB::table('commerce_orders')->where('id', $orderId)->lockForUpdate()->first();
            if ($order === null) {
                throw new DomainException('REFUND_REVOKE_ORDER_NOT_FOUND');
            }
            if ($order->status !== 'confirmed' || (int) $order->amount_minor < 1) {
                throw new DomainException('REFUND_REVOKE_FULL_REFUND_REQUIRED');
            }
            $refunded = $this->refunds->verifiedTotal($orderId, (string) $order->organization_id, (string) $order->currency, (int) $order->amount_minor);
            if ($refunded === null) {
                throw new DomainException('REFUND_REVOKE_LEDGER_REVIEW_REQUIRED');
            }
            if ($refunded < 1) {
                throw new DomainException('REFUND_REVOKE_REFUND_RECORD_REQUIRED');
            }
            if ($refunded !== (int) $order->amount_minor) {
                throw new DomainException('REFUND_REVOKE_FULL_REFUND_REQUIRED');
            }

            $entitlement = Entitlement::query()
                ->where('idempotency_key', 'commercial-order:'.$orderId)
                ->where('organization_id', $order->organization_id)
                ->where('product_id', $order->product_id)
                ->lockForUpdate()
                ->first();
            if ($entitlement === null) {
                throw new DomainException('REFUND_REVOKE_ORDER_ENTITLEMENT_REQUIRED');
            }
            if ($entitlement->getAttribute('status') === 'revoked') {
                return ['order_id' => $orderId, 'revoked' => 0, 'already_revoked' => 1];
            }
            if ($entitlement->getAttribute('status') !== 'active') {
                throw new DomainException('REFUND_REVOKE_NO_ACTIVE_ENTITLEMENT');
            }

            $this->revoker->revoke((string) $entitlement->getKey());

            OperatorActionAudit::query()->create([
                'actor_user_id' => $actorUserId,
                'action' => 'order.refund.entitlement_revoke',
                'outcome' => 'revoked',
                'metadata' => [
                    'order_id' => $orderId,
                    'organization_id' => (string) $order->organization_id,
                    'product_id' => (string) $order->product_id,
                    'entitlements_revoked' => 1,
                ],
            ]);

            return ['order_id' => $orderId, 'revoked' => 1, 'already_revoked' => 0];
        });
    }
}
