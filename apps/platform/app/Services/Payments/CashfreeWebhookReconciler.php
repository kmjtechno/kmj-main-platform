<?php

declare(strict_types=1);

namespace App\Services\Payments;

use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;

/**
 * Internal sandbox-only reconciliation of current signed Cashfree inbox rows.
 * The caller must already have a durable local provider order and intent.
 * No provider write, bank settlement claim, entitlement, or license is issued.
 */
final class CashfreeWebhookReconciler
{
    private const RETRY_SECONDS = 60;

    private const REVIEW_MINUTES = 60;

    public function __construct(
        private readonly OwnerPaymentGatewaySettings $settings,
        private readonly SandboxPaymentCaptureReader $reader,
        private readonly CommercialOrderService $orders,
        private readonly AcceptedSandboxQuote $quotes,
        private readonly CashfreeSandboxBindingEvidence $bindings,
    ) {}

    /** @return array{reconciled:int, unmatched:int, rejected:int, retry_later:int} */
    public function reconcilePending(int $limit = 25): array
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            throw new DomainException('CASHFREE_SANDBOX_RECONCILIATION_ENVIRONMENT_DENIED');
        }

        $totals = ['reconciled' => 0, 'unmatched' => 0, 'rejected' => 0, 'retry_later' => 0];
        $events = DB::table('payment_webhook_events')->where('provider', 'cashfree')
            ->where('event_type', 'PAYMENT_SUCCESS_WEBHOOK')
            ->where(static function (Builder $query): void {
                $query->where('processing_status', 'received')
                    ->orWhere(static function (Builder $retry): void {
                        $retry->whereIn('processing_status', ['awaiting_link', 'awaiting_provider'])
                            ->where('updated_at', '<=', now()->subSeconds(self::RETRY_SECONDS));
                    });
            })
            ->orderBy('id')->limit(max(1, min($limit, 100)))->get();

        foreach ($events as $event) {
            $outcome = $this->handle((array) $event);
            $totals[$outcome['bucket']]++;
            if ($outcome['status'] !== null) {
                DB::table('payment_webhook_events')->where('id', $event->id)
                    ->where('processing_status', $event->processing_status)
                    ->where('payload_sha256', $event->payload_sha256)
                    ->update([
                        'processing_status' => $outcome['status'],
                        'processing_note' => $outcome['note'],
                        'updated_at' => now(),
                    ]);
            }
        }

        return $totals;
    }

    /**
     * @param  array<string,mixed>  $event
     * @return array{bucket:'reconciled'|'unmatched'|'rejected'|'retry_later',status:?string,note:string}
     */
    private function handle(array $event): array
    {
        $orderRef = $event['provider_order_id'] ?? null;
        $paymentRef = $event['provider_payment_id'] ?? null;
        if (! is_string($orderRef) || ! preg_match('/\\A[A-Za-z0-9_-]{1,45}\\z/D', $orderRef)
            || ! is_string($paymentRef) || ! preg_match('/\\A[0-9]{1,40}\\z/D', $paymentRef)) {
            return ['bucket' => 'unmatched', 'status' => 'unmatched', 'note' => 'INVALID_LINK_REFERENCE'];
        }

        $verification = $this->settings->webhookVerificationSnapshot('cashfree');
        if ($verification === null || ! is_string($event['verifier_revision'] ?? null)
            || ! hash_equals($verification['revision'], $event['verifier_revision'])) {
            return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'VERIFIER_REVISION_REVIEW_REQUIRED'];
        }

        $link = DB::table('commerce_provider_orders')->where('provider', 'cashfree')
            ->where('provider_order_id', $orderRef)->first();
        if ($link === null) {
            return $this->retry($event, 'awaiting_link', 'LINK_PENDING');
        }
        if ($link->environment !== 'sandbox' || $link->currency !== 'INR'
            || (int) $link->amount_minor < 100 || (int) $link->amount_minor > 100000000
            || $orderRef !== CashfreeCheckoutOrders::providerOrderId((string) $link->commercial_order_id)) {
            return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'PROVIDER_LINK_REVIEW_REQUIRED'];
        }
        $intent = DB::table('commerce_provider_order_intents')->where('provider', 'cashfree')
            ->where('commercial_order_id', $link->commercial_order_id)->first();
        if ($intent === null || $intent->creation_status !== 'linked'
            || $intent->currency !== 'INR' || (int) $intent->amount_minor !== (int) $link->amount_minor) {
            return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'PROVIDER_INTENT_REVIEW_REQUIRED'];
        }

        $order = CommercialOrder::query()->whereKey($link->commercial_order_id)->first();
        if ($order === null) {
            return ['bucket' => 'unmatched', 'status' => 'unmatched', 'note' => 'ORDER_MISSING'];
        }
        if (! $this->matchesQuote($order, (int) $link->amount_minor)) {
            return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'QUOTE_REVIEW_REQUIRED'];
        }

        try {
            $credentials = $this->settings->sandboxCredentialSnapshot('cashfree');
            if (! $this->bindings->matches((string) $link->commercial_order_id, $orderRef, (int) $link->amount_minor, $credentials['revision'])) {
                return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'BINDING_CREDENTIAL_REVIEW_REQUIRED'];
            }
            $this->reader->verify('cashfree', $orderRef, $paymentRef, (int) $link->amount_minor, 'INR', $credentials['client_id'], $credentials['client_secret']);
        } catch (DomainException|InvalidArgumentException|ConnectionException) {
            // Unknown, refunded or unavailable provider evidence is never a
            // confirmation. Bound automatic retries; then require review.
            return $this->retry($event, 'awaiting_provider', 'CAPTURE_EVIDENCE_UNVERIFIED');
        }

        return DB::transaction(function () use ($event, $link, $orderRef, $paymentRef, $credentials, $verification): array {
            $order = CommercialOrder::query()->whereKey($link->commercial_order_id)->lockForUpdate()->first();
            if ($order === null) {
                return ['bucket' => 'unmatched', 'status' => 'unmatched', 'note' => 'ORDER_MISSING'];
            }
            $current = DB::table('commerce_provider_orders')->where('provider', 'cashfree')
                ->where('provider_order_id', $orderRef)->lockForUpdate()->first();
            $intent = DB::table('commerce_provider_order_intents')->where('provider', 'cashfree')
                ->where('commercial_order_id', $link->commercial_order_id)->lockForUpdate()->first();
            if ($current === null || $current->commercial_order_id !== $link->commercial_order_id
                || $current->environment !== 'sandbox' || $current->currency !== 'INR'
                || (int) $current->amount_minor !== (int) $link->amount_minor
                || $intent === null || $intent->creation_status !== 'linked'
                || $intent->currency !== 'INR' || (int) $intent->amount_minor !== (int) $link->amount_minor) {
                return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'LINK_CHANGED_REVIEW_REQUIRED'];
            }

            if (! $this->matchesQuote($order, (int) $link->amount_minor)) {
                return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'QUOTE_REVIEW_REQUIRED'];
            }

            // Serialize with vault changes. Evidence from replaced test keys
            // or a replaced webhook verifier must not confirm an order.
            DB::table('payment_gateway_settings')->where('provider', 'cashfree')->lockForUpdate()->first();
            try {
                $revision = $this->settings->sandboxCredentialSnapshot('cashfree')['revision'];
            } catch (InvalidArgumentException) {
                return $this->retry($event, 'awaiting_provider', 'CREDENTIALS_CHANGED');
            }
            $currentVerifier = $this->settings->webhookVerificationSnapshot('cashfree');
            if ($currentVerifier === null || ! hash_equals($verification['revision'], $currentVerifier['revision'])) {
                return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'VERIFIER_REVISION_REVIEW_REQUIRED'];
            }
            if (! hash_equals($credentials['revision'], $revision)) {
                return $this->retry($event, 'awaiting_provider', 'CREDENTIALS_CHANGED');
            }
            if (! $this->bindings->matches((string) $link->commercial_order_id, $orderRef, (int) $link->amount_minor, $revision)) {
                return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'BINDING_CREDENTIAL_REVIEW_REQUIRED'];
            }

            $inbox = DB::table('payment_webhook_events')->where('id', $event['id'])->lockForUpdate()->first();
            if ($inbox === null || $inbox->provider !== 'cashfree'
                || $inbox->event_type !== 'PAYMENT_SUCCESS_WEBHOOK'
                || $inbox->processing_status !== $event['processing_status']
                || $inbox->provider_order_id !== $orderRef || $inbox->provider_payment_id !== $paymentRef
                || $inbox->verifier_revision !== $verification['revision']
                || $inbox->payload_sha256 !== $event['payload_sha256']) {
                return ['bucket' => 'retry_later', 'status' => null, 'note' => 'INBOX_CHANGED_REVIEW_REQUIRED'];
            }

            try {
                $this->orders->confirm((string) $order->getKey(), (int) $order->getAttribute('requester_user_id'), 'INR', (int) $link->amount_minor, 'cashfree:'.$paymentRef);
            } catch (DomainException) {
                return ['bucket' => 'rejected', 'status' => 'rejected', 'note' => 'ORDER_NOT_CONFIRMABLE'];
            }

            DB::table('payment_webhook_events')->where('id', $inbox->id)->update([
                'processing_status' => 'reconciled',
                'processing_note' => 'CONFIRMED_SANDBOX_ONLY',
                'updated_at' => now(),
            ]);

            return ['bucket' => 'reconciled', 'status' => null, 'note' => 'CONFIRMED_SANDBOX_ONLY'];
        }, 3);
    }

    private function matchesQuote(CommercialOrder $order, int $amount): bool
    {
        if (! in_array($order->getAttribute('status'), ['requested', 'confirmed'], true)) {
            return false;
        }
        foreach (['commerce_provider_orders', 'commerce_provider_order_intents'] as $table) {
            if (DB::table($table)->where('commercial_order_id', $order->getKey())->where('provider', '!=', 'cashfree')->exists()) {
                return false;
            }
        }
        try {
            return $this->quotes->amountMinor($order) === $amount;
        } catch (DomainException) {
            return false;
        }
    }

    /**
     * @param  array<string,mixed>  $event
     * @return array{bucket:'unmatched'|'rejected'|'retry_later',status:string,note:string}
     */
    private function retry(array $event, string $status, string $note): array
    {
        if (Carbon::parse((string) $event['received_at'])->lte(now()->subMinutes(self::REVIEW_MINUTES))) {
            return $status === 'awaiting_link'
                ? ['bucket' => 'unmatched', 'status' => 'unmatched', 'note' => 'LINK_WINDOW_EXPIRED']
                : ['bucket' => 'rejected', 'status' => 'review_required', 'note' => 'CAPTURE_REVIEW_REQUIRED'];
        }

        return ['bucket' => 'retry_later', 'status' => $status, 'note' => $note];
    }
}
