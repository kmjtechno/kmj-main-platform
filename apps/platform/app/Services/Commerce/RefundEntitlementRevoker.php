<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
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
        private readonly KslpLicenseControlPlane $nativeLicenses,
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
            $status = $entitlement->getAttribute('status');
            if (! in_array($status, ['active', 'revoked'], true)) {
                throw new DomainException('REFUND_REVOKE_NO_ACTIVE_ENTITLEMENT');
            }

            // Linked native records must be revoked under the same order lock.
            // Never select a native license by customer or plan alone.
            $term = DB::table('cloudos_paid_order_terms')->where('order_id', $orderId)->first();
            $native = DB::table('kslp_licenses')->where('commercial_order_id', $orderId)->lockForUpdate()->first();
            $nativeRevoked = false;
            if ($term !== null || $native !== null) {
                if ($term === null || $native === null
                    || $term->entitlement_id !== $entitlement->getKey()
                    || $term->organization_id !== $order->organization_id
                    || $term->product_id !== $order->product_id
                    || $native->customer_id !== $order->organization_id
                    || $native->product !== 'KMJ_CLOUDOS'
                    || $native->issuer_organization_id !== null
                    || $native->plan !== $term->plan
                    || $entitlement->getAttribute('capability') !== CloudOSProductCatalog::CAPABILITY
                    || ! in_array($native->status, ['active', 'revoked'], true)) {
                    throw new DomainException('REFUND_REVOKE_LINK_REVIEW_REQUIRED');
                }

                if ($native->status !== 'revoked' || $native->revoked_at === null) {
                    $this->nativeLicenses->revoke((string) $native->id, (string) $actorUserId, 'Full refund for linked commercial order');
                    $nativeRevoked = true;
                }
            }

            if ($status === 'revoked' && ! $nativeRevoked) {
                return ['order_id' => $orderId, 'revoked' => 0, 'already_revoked' => 1];
            }
            if ($status === 'active') {
                $this->revoker->revoke((string) $entitlement->getKey());
            }

            OperatorActionAudit::query()->create([
                'actor_user_id' => $actorUserId,
                'action' => 'order.refund.entitlement_revoke',
                'outcome' => 'revoked',
                'metadata' => [
                    'order_id' => $orderId,
                    'organization_id' => (string) $order->organization_id,
                    'product_id' => (string) $order->product_id,
                    'entitlements_revoked' => $status === 'active' ? 1 : 0,
                    'native_licenses_revoked' => $nativeRevoked ? 1 : 0,
                ],
            ]);

            return ['order_id' => $orderId, 'revoked' => $status === 'active' ? 1 : 0, 'already_revoked' => $status === 'revoked' ? 1 : 0];
        });
    }
}
