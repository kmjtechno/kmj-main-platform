<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DomainOutboxMessage;
use App\Models\User;
use App\Services\Commerce\ProductionOrderEvidence;
use App\Services\Events\LaravelEventOutboxPublisher;
use App\Services\Events\OutboxDispatcher;
use App\Services\Mail\RegistrationMailReadiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use RuntimeException;
use Throwable;

/**
 * Narrow product-service ingress for an ALREADY persisted commerce event.
 *
 * Does not mint commerce facts, customer identities, arbitrary sender/recipient
 * addresses or credentials. Never claim SMTP acceptance or inbox delivery.
 * Every activation flag is off by default. Only the existing outbox dispatcher
 * may enqueue the independently gated customer notification.
 */
final class ProductMailOutboxController
{
    private const ROUTE = '/api/kmj-mail/v1/outbox/submit';

    private const EVENTS = [
        'commerce.order.requested' => 'requested',
        'commerce.order.confirmed' => 'confirmed',
        'commerce.order.cancelled' => 'cancelled',
    ];

    public function __invoke(
        Request $request,
        OutboxDispatcher $dispatcher,
        LaravelEventOutboxPublisher $publisher,
        RegistrationMailReadiness $readiness,
    ): JsonResponse {
        abort_unless(config('services.kmj_product_mail_service.enabled', false) === true, 404);

        $client = config('services.kmj_product_mail_service.client_id');
        $secretHex = config('services.kmj_product_mail_service.secret_hex');
        $allowedProducts = config('services.kmj_product_mail_service.product_ids');
        $allowedOrganizations = config('services.kmj_product_mail_service.organization_ids');
        abort_unless(is_string($client)
            && preg_match('/\A[a-z0-9][a-z0-9._-]{2,63}\z/D', $client) === 1
            && is_string($secretHex)
            && preg_match('/\A[a-f0-9]{64}\z/D', $secretHex) === 1
            && is_array($allowedProducts) && $allowedProducts !== []
            && count($allowedProducts) <= 100
            && array_reduce($allowedProducts, static fn (bool $ok, mixed $id): bool => $ok && is_string($id) && Str::isUuid($id), true)
            && is_array($allowedOrganizations) && $allowedOrganizations !== []
            && count($allowedOrganizations) <= 100
            && array_reduce($allowedOrganizations, static fn (bool $ok, mixed $id): bool => $ok && is_string($id) && Str::isUuid($id), true), 503);

        abort_unless($request->header('Content-Type') === 'application/json', 415);
        $raw = $request->getContent();
        abort_unless(strlen($raw) > 0 && strlen($raw) <= 2048, 413);

        $suppliedClient = (string) $request->header('X-KMJ-Mail-Service-Client');
        $timestamp = (string) $request->header('X-KMJ-Mail-Service-Timestamp');
        $signature = (string) $request->header('X-KMJ-Mail-Service-Signature');
        abort_unless(hash_equals($client, $suppliedClient)
            && preg_match('/\A[0-9]{10}\z/D', $timestamp) === 1
            && abs(now()->getTimestamp() - (int) $timestamp) <= 300
            && preg_match('/\A[a-f0-9]{64}\z/D', $signature) === 1, 401);

        $secret = hex2bin($secretHex);
        abort_unless(is_string($secret), 503);
        $signed = implode("\n", [
            'kmj-product-mail-outbox-v1', 'POST', self::ROUTE,
            $suppliedClient, $timestamp, hash('sha256', $raw),
        ]);
        abort_unless(hash_equals(hash_hmac('sha256', $signed, $secret), $signature), 401);

        try {
            $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            abort(422);
        }
        // The signed body is a flat object of exactly five string pairs.
        // PHP json_decode silently overwrites duplicate keys (including escaped
        // spellings); count lexical JSON strings before trusting its result.
        // The input already passed JSON parsing and the byte bound above.
        abort_unless(preg_match_all('~"(?:[^"\x5c]|\x5c.)*"~s', $raw) === 10, 422);
        abort_unless(is_array($data) && ! array_is_list($data)
            && count($data) === 5
            && is_string($data['outbox_id'] ?? null) && Str::isUuid($data['outbox_id'])
            && is_string($data['organization_id'] ?? null) && Str::isUuid($data['organization_id'])
            && is_string($data['product_id'] ?? null) && Str::isUuid($data['product_id'])
            && is_string($data['event_type'] ?? null)
            && isset(self::EVENTS[$data['event_type']])
            && is_string($data['idempotency_key'] ?? null)
            && preg_match('/\A[A-Za-z0-9._:-]{8,191}\z/D', $data['idempotency_key']) === 1
            && count(array_diff(array_keys($data), [
                'outbox_id', 'organization_id', 'product_id', 'event_type', 'idempotency_key',
            ])) === 0, 422);

        // A valid product-worker HMAC is not carte blanche to act for every
        // customer organization using that product. The exact tenant must be
        // provisioned to this service identity independently of signed input.
        abort_unless(in_array($data['product_id'], $allowedProducts, true)
            && in_array($data['organization_id'], $allowedOrganizations, true), 403);

        // Protect against a signed but prematurely activated service. A pending
        // outbox event must not be marked published while mail is disabled.
        $cutover = config('services.kmj_transactional_mail.not_before');
        abort_unless(config('services.kmj_transactional_mail.enabled', false) === true
            && is_string($cutover)
            && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/D', $cutover) === 1
            && $readiness->canAttemptDelivery(), 503);
        try {
            $notBefore = CarbonImmutable::parse($cutover, 'UTC');
        } catch (Throwable) {
            abort(503);
        }
        abort_unless($notBefore->format('Y-m-d\\TH:i:s\\Z') === $cutover
            && now()->greaterThanOrEqualTo($notBefore), 503);

        $event = DomainOutboxMessage::query()->whereKey($data['outbox_id'])->first();
        abort_unless($event instanceof DomainOutboxMessage
            && $event->aggregate_type === 'commercial_order'
            && $event->event_type === $data['event_type']
            && $event->organization_id === $data['organization_id']
            && $event->idempotency_key === $data['idempotency_key']
            && $event->occurred_at !== null
            && $event->occurred_at->greaterThanOrEqualTo($notBefore), 404);

        $order = CommercialOrder::query()->whereKey((string) $event->aggregate_id)->first();
        abort_unless($order instanceof CommercialOrder
            && $order->getAttribute('organization_id') === $data['organization_id']
            && $order->getAttribute('product_id') === $data['product_id']
            && $order->getAttribute('status') === self::EVENTS[$data['event_type']]
            && Product::query()->whereKey($data['product_id'])->exists(), 404);

        $payload = $event->getAttribute('payload');
        $expectedStatus = self::EVENTS[$data['event_type']];
        abort_unless(is_array($payload) && ($payload['status'] ?? null) === $expectedStatus, 404);
        if ($expectedStatus === 'requested') {
            abort_unless(($payload['product_id'] ?? null) === $data['product_id'], 404);
        }
        if ($expectedStatus === 'confirmed') {
            abort_unless(app(ProductionOrderEvidence::class)->permits((string) $order->getKey()), 404);
            abort_unless(($payload['amount_minor'] ?? null) === $order->getAttribute('amount_minor')
                && ($payload['currency'] ?? null) === $order->getAttribute('currency')
                && ($payload['confirmation_reference'] ?? null) === $order->getAttribute('confirmation_reference'), 404);
        }
        $recipient = User::query()->whereKey((int) $order->getAttribute('requester_user_id'))->first();
        abort_unless($recipient instanceof User && $recipient->hasVerifiedEmail(), 404);

        if ($event->published_at !== null) {
            return $this->receipt('already_published', 200);
        }

        try {
            $published = $dispatcher->publishOne((string) $event->getKey(), $publisher);
        } catch (RuntimeException) {
            // Never log SMTP/notification exception text or recipient details.
            return $this->receipt('outbox_unavailable', 503);
        }

        return $this->receipt($published ? 'outbox_published' : 'already_published', $published ? 202 : 200);
    }

    private function receipt(string $state, int $status): JsonResponse
    {
        // Publication is NOT a transport receipt or recipient inbox delivery.
        return response()->json(['state' => $state, 'recipient_delivered' => false], $status)
            ->header('Cache-Control', 'no-store, private');
    }
}
