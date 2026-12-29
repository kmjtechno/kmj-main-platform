<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use Illuminate\Support\Facades\DB;

/**
 * One fail-closed interpretation of recorded refund evidence.
 * Mutation callers must hold the corresponding commercial order row lock.
 */
final class OrderRefundLedger
{
    public function verifiedTotal(string $orderId, string $organizationId, string $currency, int $confirmedAmount): ?int
    {
        if ($confirmedAmount < 1 || trim($orderId) === '' || trim($organizationId) === '' || trim($currency) === '') {
            return null;
        }

        $row = DB::table('commerce_order_refund_records')->where('order_id', $orderId)
            ->selectRaw('COALESCE(SUM(amount_minor), 0) AS total_minor')
            ->selectRaw('COALESCE(SUM(CASE WHEN organization_id = ? AND currency = ? AND amount_minor > 0 THEN 0 ELSE 1 END), 0) AS invalid_rows', [$organizationId, $currency])
            ->selectRaw('CASE WHEN COALESCE(SUM(amount_minor), 0) > ? THEN 1 ELSE 0 END AS over_limit', [$confirmedAmount])
            ->first();

        if ($row === null || (int) $row->invalid_rows !== 0 || (int) $row->over_limit !== 0) {
            return null;
        }

        $total = (int) $row->total_minor;

        return $total >= 0 && $total <= $confirmedAmount ? $total : null;
    }
}
