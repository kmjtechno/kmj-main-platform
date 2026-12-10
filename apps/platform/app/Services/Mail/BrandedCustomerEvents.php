<?php

namespace App\Services\Mail;

use App\Events\DomainOutboxPublished;
use App\Models\DomainOutboxMessage;
use App\Models\User;
use App\Notifications\BrandedCustomerNotification;
use App\Services\Commerce\ProductionOrderEvidence;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use Throwable;

/**
 * Event-driven notification wiring, disabled unless an owner explicitly
 * enables KMJ_TRANSACTIONAL_NOTIFICATIONS_ENABLED after real mail acceptance.
 *
 * Commerce messages originate exclusively from the existing idempotent
 * domain outbox and authoritative persisted order state; not from browser
 * callbacks, untrusted webhook payloads, or preview catalog products.
 */
final class BrandedCustomerEvents
{
    public static function register(): void
    {
        Event::listen(Verified::class, static function (Verified $event): void {
            if (! self::ready() || ! $event->user instanceof User || ! $event->user->hasVerifiedEmail()) {
                return;
            }

            try {
                $event->user->notify(new BrandedCustomerNotification('welcome'));
            } catch (Throwable $exception) {
                // Verification must never be rolled back by an optional
                // welcome-mail failure. No exception message/PII in logs.
                Log::warning('kmj_transactional_welcome_enqueue_failed', [
                    'category' => $exception::class,
                ]);
            }
        });

        Event::listen(DomainOutboxPublished::class, static function (DomainOutboxPublished $event): void {
            if (! self::ready() || $event->message->aggregate_type !== 'commercial_order'
                || ! self::matchesPersistedOutbox($event->message)) {
                return;
            }

            $activatedAt = self::activatedAt();
            if ($activatedAt === null || $event->message->occurred_at === null
                || $event->message->occurred_at->lessThan($activatedAt)) {
                // Never replay old, unsent commerce outbox history into customer inboxes.
                return;
            }

            $kind = match ($event->message->event_type) {
                'commerce.order.requested' => 'order_received',
                'commerce.order.confirmed' => 'order_confirmed',
                'commerce.order.cancelled' => 'order_cancelled',
                default => null,
            };
            if ($kind === null) {
                return;
            }

            $order = CommercialOrder::query()->whereKey((string) $event->message->aggregate_id)->first();
            if (! $order instanceof CommercialOrder) {
                return;
            }

            $expectedState = match ($kind) {
                'order_received' => 'requested',
                'order_confirmed' => 'confirmed',
                default => 'cancelled',
            };
            if ($order->getAttribute('status') !== $expectedState) {
                // A historical outbox event must not send a stale status.
                return;
            }

            // Only the authoritative commerce domain outbox can drive product
            // mail. A cross-organization, tampered or incomplete event must
            // never be allowed to trigger a notice to a real customer.
            $orderOrganizationId = (string) $order->getAttribute('organization_id');
            $eventOrganizationId = (string) $event->message->getAttribute('organization_id');
            // Read the cast Eloquent attribute rather than its raw string
            // representation; malformed or null payloads must fail closed.
            $payload = $event->message->getAttribute('payload');
            if ($orderOrganizationId === '' || $eventOrganizationId === ''
                || ! hash_equals($orderOrganizationId, $eventOrganizationId)
                || ! is_array($payload) || ($payload['status'] ?? null) !== $expectedState) {
                return;
            }
            if ($kind === 'order_received'
                && ($payload['product_id'] ?? null) !== $order->getAttribute('product_id')) {
                return;
            }
            if ($kind === 'order_confirmed'
                && (($payload['amount_minor'] ?? null) !== $order->getAttribute('amount_minor')
                    || ($payload['currency'] ?? null) !== $order->getAttribute('currency')
                    || ($payload['confirmation_reference'] ?? null) !== $order->getAttribute('confirmation_reference'))) {
                return;
            }

            if ($kind === 'order_confirmed' && app(ProductionOrderEvidence::class)->permits((string) $order->getKey()) === false) {
                return;
            }

            $user = User::query()->whereKey((int) $order->getAttribute('requester_user_id'))->first();
            $product = Product::query()->whereKey((string) $order->getAttribute('product_id'))->first();
            if (! $user instanceof User || ! $user->hasVerifiedEmail() || ! $product instanceof Product) {
                return;
            }

            $details = [
                'state' => $expectedState,
                'order' => (string) $order->getKey(),
                'product' => (string) $product->getAttribute('name'),
            ];

            // Queued notifications share the outbox dispatcher transaction.
            // Only one publish of the event schedules the notification.
            $user->notify(new BrandedCustomerNotification($kind, $details));

            $amountMinor = $order->getAttribute('amount_minor');
            $currency = $order->getAttribute('currency');
            $confirmationReference = $order->getAttribute('confirmation_reference');
            if ($kind === 'order_confirmed'
                && config('services.kmj_transactional_mail.send_payment_receipts', false) === true
                && is_int($amountMinor) && $amountMinor > 0
                && is_string($currency) && is_string($confirmationReference)) {
                $user->notify(new BrandedCustomerNotification('payment_receipt', [
                    ...$details,
                    'amount_minor' => $amountMinor,
                    'currency' => $currency,
                    'reference' => $confirmationReference,
                ]));
            }
        });
    }

    /**
     * Reject synthetic or altered events: only the exact persisted,
     * unpublished outbox row may generate a customer commerce notice.
     * This is an internal source-integrity check, not a delivery receipt.
     */
    private static function matchesPersistedOutbox(DomainOutboxMessage $message): bool
    {
        $id = $message->getKey();
        if (! is_string($id) || $id === '' || ! $message->exists) {
            return false;
        }

        $stored = DomainOutboxMessage::query()->whereKey($id)->first();
        if (! $stored instanceof DomainOutboxMessage || $stored->published_at !== null) {
            return false;
        }

        foreach (['event_type', 'aggregate_type', 'aggregate_id', 'organization_id', 'idempotency_key'] as $field) {
            if ($message->getAttribute($field) !== $stored->getAttribute($field)) {
                return false;
            }
        }

        $payload = $message->getAttribute('payload');
        if (! is_array($payload) || $payload !== $stored->getAttribute('payload')) {
            return false;
        }

        return $message->occurred_at !== null && $stored->occurred_at !== null
            && $message->occurred_at->equalTo($stored->occurred_at);
    }

    private static function ready(): bool
    {
        $activatedAt = self::activatedAt();

        return config('services.kmj_transactional_mail.enabled', false) === true
            && $activatedAt !== null
            && now()->greaterThanOrEqualTo($activatedAt)
            && app(RegistrationMailReadiness::class)->canAttemptDelivery();
    }

    private static function activatedAt(): ?CarbonImmutable
    {
        $value = config('services.kmj_transactional_mail.not_before', '');
        if (! is_string($value) || preg_match('/\\A\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}Z\\z/D', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }
}
