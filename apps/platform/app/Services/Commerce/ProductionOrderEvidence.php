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

    public function permits(string $orderId): bool
    {
        return $this->confirmedManualOrders()->where('commerce_orders.id', $orderId)->exists();
    }
}
