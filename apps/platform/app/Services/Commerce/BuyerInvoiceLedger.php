<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Organizations\Services\OrganizationCapabilityContext;

/**
 * Read-only projection. One confirmed order represents one product line.
 * No invoice issuance, tax calculation, provider call or credit mutation.
 */
final class BuyerInvoiceLedger
{
    public function __construct(
        private readonly ProductionOrderEvidence $evidence,
        private readonly OrganizationCapabilityContext $capabilities,
        private readonly OrderRefundLedger $refunds,
    ) {}

    /** @return array{reference:string,product:string,currency:string,quantity:int,unit_minor:int,line_minor:int,credits:list<array{reference:string,amount_minor:int}>,credited_minor:int,net_minor:int}|null */
    public function forBuyer(User $buyer, string $id): ?array
    {
        if (! $buyer->hasVerifiedEmail()) {
            return null;
        }

        return DB::transaction(function () use ($buyer, $id): ?array {
            $order = $this->evidence->confirmedManualOrders()
                ->where('id', $id)->where('requester_user_id', $buyer->id)
                ->lockForUpdate()->first();
            if (! $order || ! $this->capabilities->allows($buyer->id, $order->organization_id, 'commerce.purchase')
                || ! preg_match('/^[A-Z]{3}$/D', (string) $order->currency)
                || ! $order->confirmed_at || trim((string) $order->confirmation_reference) === '') {
                return null;
            }

            $events = DB::table('commerce_ledger')->where('order_id', $order->id)
                ->whereIn('event_type', ['commerce.order.requested', 'commerce.order.confirmed'])
                ->orderBy('sequence')->limit(3)->get();
            if ($events->count() !== 2) {
                return null;
            }
            [$request, $confirmation] = $events->all();
            $line = json_decode($request->payload, true);
            $payment = json_decode($confirmation->payload, true);
            $gross = (int) $order->amount_minor;
            if ($request->event_type !== 'commerce.order.requested'
                || $confirmation->event_type !== 'commerce.order.confirmed'
                || $request->organization_id !== $order->organization_id
                || $confirmation->organization_id !== $order->organization_id
                || (int) $request->actor_user_id !== $buyer->id
                || ($line['product_id'] ?? null) !== $order->product_id
                || ($payment['amount_minor'] ?? null) !== $gross
                || ($payment['currency'] ?? null) !== $order->currency
                || ($payment['confirmation_reference'] ?? null) !== $order->confirmation_reference) {
                return null;
            }

            $total = $this->refunds->verifiedTotal($order->id, $order->organization_id, $order->currency, $gross);
            if ($total === null) {
                return null;
            }
            $remaining = $gross;
            $credits = [];
            foreach (DB::table('commerce_order_refund_records')->where('order_id', $order->id)
                ->orderBy('id')->get(['id', 'amount_minor', 'currency', 'organization_id']) as $row) {
                $amount = (int) $row->amount_minor;
                if ($amount < 1 || $amount > $remaining || $row->currency !== $order->currency
                    || $row->organization_id !== $order->organization_id) {
                    return null;
                }
                $remaining -= $amount;
                $credits[] = ['reference' => 'CN-'.$row->id, 'amount_minor' => $amount];
            }
            if ($gross - $remaining !== $total) {
                return null;
            }

            return [
                'reference' => 'INV-'.$confirmation->sequence,
                'product' => $order->product_id,
                'currency' => $order->currency,
                'quantity' => 1,
                'unit_minor' => $gross,
                'line_minor' => $gross,
                'credits' => $credits,
                'credited_minor' => $total,
                'net_minor' => $remaining,
            ];
        });
    }
}
