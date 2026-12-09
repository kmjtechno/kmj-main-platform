<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Organizations\Services\OrganizationCapabilityContext;

/**
 * Internal owner-authorized Cashfree test-order binding. Reserve before HTTP
 * and retain uncertain reservations for review. Do not expose a checkout
 * session, enable customer checkout, collect money or grant access here.
 */
final class CashfreeCheckoutOrders
{
    public function __construct(
        private readonly OwnerPaymentGatewaySettings $settings,
        private readonly CashfreeSandboxOrderClient $client,
        private readonly AcceptedSandboxQuote $quotes,
        private readonly PlatformOwnerAccess $owners,
        private readonly OrganizationCapabilityContext $capabilities,
        private readonly CashfreeSandboxBindingEvidence $bindings,
    ) {}

    /** @return array{provider_order_id:string,amount_minor:int,currency:string} */
    public function open(User $actor, string $orderId, string $testPhone): array
    {
        if (! app()->environment(['local', 'testing', 'staging'])
            || ! Str::isUuid($orderId) || ! preg_match('/\\A[6-9][0-9]{9}\\z/D', $testPhone)) {
            throw new DomainException('CASHFREE_SANDBOX_ORDER_DENIED');
        }

        $providerOrderId = self::providerOrderId($orderId);

        $decision = DB::transaction(function () use ($actor, $orderId, $providerOrderId): array {
            $this->requireOwner((int) $actor->getKey());
            $order = CommercialOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            if ($order === null || $order->getAttribute('status') !== 'requested') {
                throw new DomainException('CASHFREE_SANDBOX_ORDER_NOT_OPENABLE');
            }
            $this->requireRequester($order);
            $amount = $this->quotes->amountMinor($order);
            $this->requireNoOtherGateway($orderId);

            $existing = DB::table('commerce_provider_orders')->where('commercial_order_id', $orderId)
                ->where('provider', 'cashfree')->first();
            $intent = DB::table('commerce_provider_order_intents')->where('commercial_order_id', $orderId)
                ->where('provider', 'cashfree')->first();
            if ($existing !== null) {
                if ($existing->provider_order_id !== $providerOrderId || $existing->environment !== 'sandbox'
                    || $existing->currency !== 'INR' || (int) $existing->amount_minor !== $amount
                    || $intent === null || $intent->creation_status !== 'linked'
                    || $intent->currency !== 'INR' || (int) $intent->amount_minor !== $amount) {
                    throw new DomainException('CASHFREE_SANDBOX_LINK_REVIEW_REQUIRED');
                }

                try {
                    $revision = $this->settings->sandboxCredentialSnapshot('cashfree')['revision'];
                } catch (InvalidArgumentException) {
                    throw new DomainException('CASHFREE_SANDBOX_CREDENTIALS_NOT_READY');
                }
                if (! $this->bindings->matches($orderId, $providerOrderId, $amount, $revision)) {
                    throw new DomainException('CASHFREE_SANDBOX_LINK_REVIEW_REQUIRED');
                }

                return ['amount' => $amount, 'credentials' => null];
            }

            if ($intent !== null) {
                throw new DomainException('CASHFREE_SANDBOX_CREATION_PENDING_REVIEW');
            }
            try {
                $credentials = $this->settings->sandboxCredentialSnapshot('cashfree');
            } catch (InvalidArgumentException) {
                throw new DomainException('CASHFREE_SANDBOX_CREDENTIALS_NOT_READY');
            }
            DB::table('commerce_provider_order_intents')->insert([
                'commercial_order_id' => $orderId,
                'provider' => 'cashfree',
                'amount_minor' => $amount,
                'currency' => 'INR',
                'creation_status' => 'creating',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['amount' => $amount, 'credentials' => $credentials];
        }, 3);

        $amount = $decision['amount'];
        $credentials = $decision['credentials'];
        if ($credentials === null) {
            return $this->shape($providerOrderId, $amount);
        }

        // Durable intent already committed. Network failure is uncertain,
        // and automatic retries may not create a second external order.
        $this->client->create(
            $providerOrderId,
            $amount,
            'INR',
            'kmj_sandbox_'.substr(hash('sha256', $orderId), 0, 24),
            $testPhone,
            $credentials['client_id'],
            $credentials['client_secret'],
        );

        return DB::transaction(function () use ($actor, $orderId, $providerOrderId, $amount, $credentials): array {
            $this->requireOwner((int) $actor->getKey());
            $order = CommercialOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            if ($order === null || $order->getAttribute('status') !== 'requested') {
                throw new DomainException('CASHFREE_SANDBOX_ORDER_NOT_OPENABLE');
            }
            $this->requireRequester($order);
            if ($this->quotes->amountMinor($order) !== $amount) {
                throw new DomainException('CASHFREE_SANDBOX_LINK_REVIEW_REQUIRED');
            }
            $this->requireNoOtherGateway($orderId);
            $intent = DB::table('commerce_provider_order_intents')->where('commercial_order_id', $orderId)
                ->where('provider', 'cashfree')->lockForUpdate()->first();
            if ($intent === null || $intent->creation_status !== 'creating'
                || $intent->currency !== 'INR' || (int) $intent->amount_minor !== $amount) {
                throw new DomainException('CASHFREE_SANDBOX_LINK_REVIEW_REQUIRED');
            }

            DB::table('payment_gateway_settings')->where('provider', 'cashfree')->lockForUpdate()->first();
            try {
                $revision = $this->settings->sandboxCredentialSnapshot('cashfree')['revision'];
            } catch (InvalidArgumentException) {
                throw new DomainException('CASHFREE_SANDBOX_CREDENTIALS_CHANGED');
            }
            if (! hash_equals($credentials['revision'], $revision)) {
                throw new DomainException('CASHFREE_SANDBOX_CREDENTIALS_CHANGED');
            }

            DB::table('commerce_provider_orders')->insert([
                'commercial_order_id' => $orderId,
                'provider' => 'cashfree',
                'provider_order_id' => $providerOrderId,
                'amount_minor' => $amount,
                'currency' => 'INR',
                'environment' => 'sandbox',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('commerce_provider_order_intents')->where('id', $intent->id)
                ->update(['creation_status' => 'linked', 'updated_at' => now()]);
            $this->bindings->record((int) $actor->getKey(), $orderId, $providerOrderId, $amount, $revision);

            return $this->shape($providerOrderId, $amount);
        }, 3);
    }

    public static function providerOrderId(string $orderId): string
    {
        if (! Str::isUuid($orderId)) {
            throw new DomainException('CASHFREE_SANDBOX_ORDER_DENIED');
        }

        return 'kmj_cf_'.str_replace('-', '', strtolower($orderId));
    }

    private function requireOwner(int $actorUserId): void
    {
        $actor = User::query()->find($actorUserId);
        if (! $actor instanceof User || ! $this->owners->allows($actor)) {
            throw new DomainException('CASHFREE_SANDBOX_ORDER_DENIED');
        }
    }

    private function requireRequester(CommercialOrder $order): void
    {
        $requester = User::query()->find($order->getAttribute('requester_user_id'));
        if (! $requester instanceof User || ! $requester->hasVerifiedEmail()
            || ! $this->capabilities->allows($requester->id, (string) $order->getAttribute('organization_id'), 'commerce.purchase')) {
            throw new DomainException('CASHFREE_SANDBOX_REQUESTER_REQUIRED');
        }
    }

    private function requireNoOtherGateway(string $orderId): void
    {
        foreach (['commerce_provider_orders', 'commerce_provider_order_intents'] as $table) {
            if (DB::table($table)->where('commercial_order_id', $orderId)->where('provider', '!=', 'cashfree')->exists()) {
                throw new DomainException('CASHFREE_SANDBOX_OTHER_GATEWAY_RESERVED');
            }
        }
    }

    /** @return array{provider_order_id:string,amount_minor:int,currency:string} */
    private function shape(string $providerOrderId, int $amount): array
    {
        return ['provider_order_id' => $providerOrderId, 'amount_minor' => $amount, 'currency' => 'INR'];
    }
}
