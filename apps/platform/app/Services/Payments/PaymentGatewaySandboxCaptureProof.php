<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\PlatformOwnerAccess;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only provider capture evidence, tied to the exact current vault.
 * This is deliberately not settlement, commercial fulfillment or live readiness.
 */
final class PaymentGatewaySandboxCaptureProof
{
    public function __construct(
        private readonly OwnerPaymentGatewaySettings $settings,
        private readonly SandboxPaymentCaptureReader $reader,
        private readonly PlatformOwnerAccess $access,
    ) {}

    public function verify(User $actor, string $provider, string $orderId, string $paymentId, int $amountMinor, string $currency = 'INR'): void
    {
        if (! $this->access->allows($actor)) {
            throw new DomainException('SANDBOX_CAPTURE_NOT_AUTHORIZED');
        }

        try {
            $credentials = $this->settings->sandboxCredentialSnapshot($provider);
            $this->reader->verify($provider, $orderId, $paymentId, $amountMinor, $currency, $credentials['client_id'], $credentials['client_secret']);
        } catch (Throwable) {
            // Do not propagate provider exceptions containing request headers.
            throw new DomainException('SANDBOX_CAPTURE_NOT_VERIFIED');
        }

        DB::transaction(function () use ($actor, $provider, $orderId, $paymentId, $amountMinor, $currency, $credentials): void {
            DB::table('payment_gateway_settings')->where('provider', $provider)->lockForUpdate()->first();
            try {
                $revision = $this->settings->sandboxCredentialSnapshot($provider)['revision'];
            } catch (Throwable) {
                throw new DomainException('SANDBOX_CAPTURE_CREDENTIALS_CHANGED');
            }
            if (! hash_equals($credentials['revision'], $revision)) {
                throw new DomainException('SANDBOX_CAPTURE_CREDENTIALS_CHANGED');
            }

            OperatorActionAudit::query()->create([
                'actor_user_id' => $actor->getKey(),
                'action' => 'payment_gateway.sandbox_capture_proof',
                'outcome' => 'capture_verified_read_only',
                'metadata' => [
                    'provider' => $provider,
                    'credential_revision' => $revision,
                    'order_sha256' => hash('sha256', $provider.'|'.$orderId),
                    'payment_sha256' => hash('sha256', $provider.'|'.$paymentId),
                    'currency' => $currency,
                    'amount_minor' => $amountMinor,
                    'settlement_verified' => false,
                    'commercial_order_confirmed' => false,
                    'entitlement_issued' => false,
                    'live_charging_enabled' => false,
                ],
            ]);
        }, 3);
    }
}
