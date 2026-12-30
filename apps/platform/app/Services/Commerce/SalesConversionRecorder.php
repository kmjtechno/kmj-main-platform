<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;

/**
 * Owner-reviewed historical correlation only. No order creation, payment,
 * entitlement, mail, invoice issuance or enquiry-stage mutation. Public
 * contact email is not proof of identity; the owner selects the existing
 * order and the verified buyer's exact email and product must match.
 */
final class SalesConversionRecorder
{
    public function __construct(
        private readonly PlatformOwnerAccess $owners,
        private readonly BuyerInvoiceLedger $invoices,
    ) {}

    /** @return array<string, int|string> */
    public function record(User $actor, string $enquiryId, int $revision, string $orderId): array
    {
        $this->owners->require($actor);
        if (! Str::isUuid($enquiryId) || ! Str::isUuid($orderId) || $revision < 1) {
            throw new DomainException('SALES_CONVERSION_INVALID');
        }

        return DB::transaction(function () use ($actor, $enquiryId, $revision, $orderId): array {
            $fresh = User::query()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($fresh instanceof User, 403);
            $this->owners->require($fresh);

            $enquiry = DB::table('sales_enquiries')->where('id', $enquiryId)->lockForUpdate()->first();
            $order = DB::table('commerce_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (! $enquiry || ! $order || (int) $enquiry->revision !== $revision
                || $enquiry->stage !== 'proposal' || $order->status !== 'confirmed') {
                throw new DomainException('SALES_CONVERSION_SCOPE_INVALID');
            }

            $buyer = User::query()->whereKey($order->requester_user_id)->first();
            $slug = DB::table('products')->where('id', $order->product_id)->value('slug');
            try {
                $brief = json_decode(Crypt::decryptString($enquiry->brief), true, 8, JSON_THROW_ON_ERROR);
            } catch (DecryptException|JsonException) {
                throw new DomainException('SALES_CONVERSION_CONTACT_INVALID');
            }
            if (! $buyer instanceof User || ! $buyer->hasVerifiedEmail()
                || ! is_array($brief) || ($brief['contact_consent'] ?? null) !== true
                || ! is_string($brief['email'] ?? null) || $brief['email'] === ''
                || strcasecmp(trim($brief['email']), trim($buyer->email)) !== 0
                || ! is_string($slug) || $enquiry->product !== $slug) {
                throw new DomainException('SALES_CONVERSION_CONTACT_INVALID');
            }

            $invoice = $this->invoices->forBuyer($buyer, $orderId);
            $events = CommercialLedgerEntry::query()->where('order_id', $orderId)
                ->whereIn('event_type', [
                    'commerce.order.quote_approved',
                    'commerce.order.quote_accepted',
                    'commerce.order.confirmed',
                ])->orderBy('sequence')->limit(4)->get();
            if ($invoice === null || $events->count() !== 3) {
                throw new DomainException('SALES_CONVERSION_EVIDENCE_INVALID');
            }
            [$approved, $accepted, $confirmed] = $events->all();
            $quote = $approved->getAttribute('payload');
            if ($approved->event_type !== 'commerce.order.quote_approved'
                || $accepted->event_type !== 'commerce.order.quote_accepted'
                || $confirmed->event_type !== 'commerce.order.confirmed'
                || $approved->organization_id !== $order->organization_id
                || $accepted->organization_id !== $order->organization_id
                || $confirmed->organization_id !== $order->organization_id
                || (int) $accepted->actor_user_id !== $buyer->id
                || ! is_array($quote) || $accepted->getAttribute('payload') !== $quote
                || ($quote['currency'] ?? null) !== $invoice['currency']
                || ($quote['total_minor'] ?? null) !== $invoice['line_minor']
                || $invoice['reference'] !== 'INV-'.$confirmed->getKey()) {
                throw new DomainException('SALES_CONVERSION_EVIDENCE_INVALID');
            }

            $binding = [
                'enquiry_id' => $enquiryId,
                'order_id' => $orderId,
                'organization_id' => $order->organization_id,
                'product_id' => $order->product_id,
                'buyer_user_id' => $buyer->id,
                'enquiry_revision' => $revision,
                'approved_quote_sequence' => (int) $approved->getKey(),
                'accepted_quote_sequence' => (int) $accepted->getKey(),
                'confirmation_sequence' => (int) $confirmed->getKey(),
                'invoice_reference' => $invoice['reference'],
                'currency' => $invoice['currency'],
                'total_minor' => $invoice['line_minor'],
            ];
            $existing = DB::table('sales_conversion_records')->where('enquiry_id', $enquiryId)
                ->orWhere('order_id', $orderId)->lockForUpdate()->get();
            if ($existing->isNotEmpty()) {
                if ($existing->count() !== 1) {
                    throw new DomainException('SALES_CONVERSION_CONFLICT');
                }
                $row = $existing->first();
                foreach ($binding as $key => $value) {
                    if ((string) $row->{$key} !== (string) $value) {
                        throw new DomainException('SALES_CONVERSION_CONFLICT');
                    }
                }

                return $binding;
            }

            DB::table('sales_conversion_records')->insert([
                ...$binding,
                'recorded_by_user_id' => $fresh->id,
                'created_at' => now(),
            ]);

            return $binding;
        }, 3);
    }
}
