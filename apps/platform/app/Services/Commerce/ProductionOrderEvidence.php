<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Current production fulfillment only supports explicit manual payment evidence.
 * Gateway sandbox confirmations are not revenue or production access authority.
 * A future live gateway settlement contract must be integrated explicitly.
 */
final class ProductionOrderEvidence
{
    public function confirmedManualOrders(): Builder
    {
        return DB::table('commerce_orders')
            ->where('commerce_orders.status', 'confirmed')
            ->whereNotNull('commerce_orders.confirmation_reference')
            ->whereRaw("LOWER(confirmation_reference) NOT LIKE 'razorpay:%'")
            ->whereRaw("LOWER(confirmation_reference) NOT LIKE 'cashfree:%'")
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')->from('commerce_provider_orders')
                    ->whereColumn('commerce_provider_orders.commercial_order_id', 'commerce_orders.id');
            })
            ->whereNotExists(function (Builder $query): void {
                $query->selectRaw('1')->from('commerce_provider_order_intents')
                    ->whereColumn('commerce_provider_order_intents.commercial_order_id', 'commerce_orders.id');
            });
    }

    /**
     * Recorded manual evidence, not provider settlement or recognized revenue.
     * Keep the aggregate at order grain so multiple refunds cannot inflate gross.
     * A corrupt historical ledger suppresses net rather than silently guessing.
     *
     * @return array{confirmed_inr_revenue_minor:int,confirmed_inr_refunds_minor:int,confirmed_inr_net_recorded_minor:?int,confirmed_inr_refund_review_orders:int}
     */
    public function manualInrRevenueSummary(): array
    {
        $valid = 'r.organization_id = ro.organization_id AND r.currency = ro.currency AND r.amount_minor > 0';
        $refunds = DB::table('commerce_order_refund_records as r')
            ->join('commerce_orders as ro', 'ro.id', '=', 'r.order_id')
            ->groupBy('r.order_id')
            ->select('r.order_id')
            ->selectRaw('SUM(CASE WHEN '.$valid.' THEN r.amount_minor ELSE 0 END) AS refund_minor')
            ->selectRaw('SUM(CASE WHEN '.$valid.' THEN 0 ELSE 1 END) AS invalid_rows');

        $totals = $this->confirmedManualOrders()
            ->where('commerce_orders.currency', 'INR')
            ->leftJoinSub($refunds, 'refund_totals', 'refund_totals.order_id', '=', 'commerce_orders.id')
            ->selectRaw('COALESCE(SUM(commerce_orders.amount_minor), 0) AS gross_minor')
            ->selectRaw('COALESCE(SUM(COALESCE(refund_totals.refund_minor, 0)), 0) AS refunded_minor')
            ->selectRaw('COALESCE(SUM(CASE WHEN commerce_orders.amount_minor IS NULL OR commerce_orders.amount_minor <= 0 OR COALESCE(refund_totals.invalid_rows, 0) > 0 OR COALESCE(refund_totals.refund_minor, 0) > commerce_orders.amount_minor THEN 1 ELSE 0 END), 0) AS review_orders')
            ->first();

        $gross = (int) ($totals->gross_minor ?? 0);
        $refunded = (int) ($totals->refunded_minor ?? 0);
        $review = (int) ($totals->review_orders ?? 0);

        return [
            'confirmed_inr_revenue_minor' => $gross,
            'confirmed_inr_refunds_minor' => $refunded,
            'confirmed_inr_net_recorded_minor' => $review === 0 ? $gross - $refunded : null,
            'confirmed_inr_refund_review_orders' => $review,
        ];
    }

    public function permits(string $orderId): bool
    {
        return $this->confirmedManualOrders()->where('commerce_orders.id', $orderId)->exists();
    }
}
