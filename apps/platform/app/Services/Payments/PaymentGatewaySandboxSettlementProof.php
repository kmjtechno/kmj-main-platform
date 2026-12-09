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
 * Record a current-vault sandbox provider report observation only. No bank
 * credit, recognized revenue, settlement authorization or customer access.
 */
final class PaymentGatewaySandboxSettlementProof
{
    public function __construct(
        private readonly OwnerPaymentGatewaySettings $settings,
        private readonly SandboxSettlementReader $reader,
        private readonly PlatformOwnerAccess $access,
    ) {}

    public function verify(User $actor, string $provider, string $orderId, string $paymentId, int $amountMinor, string $settlementDate): void
    {
        if (! $this->access->allows($actor)) {
            throw new DomainException('SANDBOX_SETTLEMENT_NOT_AUTHORIZED');
        }

        try {
            $credentials = $this->settings->sandboxCredentialSnapshot($provider);
            $evidence = $this->reader->verify($provider, $orderId, $paymentId, $amountMinor, $settlementDate, $credentials['client_id'], $credentials['client_secret']);
        } catch (Throwable) {
            // Provider exceptions and responses may contain merchant secrets,
            // UTRs and customer contact data. Never surface or persist them.
            throw new DomainException('SANDBOX_SETTLEMENT_UNVERIFIED');
        }

        DB::transaction(function () use ($actor, $provider, $orderId, $paymentId, $amountMinor, $settlementDate, $credentials, $evidence): void {
            $currentActor = User::query()->find($actor->getKey());
            if (! $currentActor instanceof User || ! $this->access->allows($currentActor)) {
                throw new DomainException('SANDBOX_SETTLEMENT_NOT_AUTHORIZED');
            }

            DB::table('payment_gateway_settings')->where('provider', $provider)->lockForUpdate()->first();
            try {
                $revision = $this->settings->sandboxCredentialSnapshot($provider)['revision'];
            } catch (Throwable) {
                throw new DomainException('SANDBOX_SETTLEMENT_CREDENTIALS_CHANGED');
            }
            if (! hash_equals($credentials['revision'], $revision)) {
                throw new DomainException('SANDBOX_SETTLEMENT_CREDENTIALS_CHANGED');
            }

            OperatorActionAudit::query()->create([
                'actor_user_id' => $actor->getKey(),
                'action' => 'payment_gateway.sandbox_settlement_report',
                'outcome' => 'provider_report_matched_read_only',
                'metadata' => [
                    'provider' => $provider,
                    'environment' => 'sandbox',
                    'credential_revision' => $revision,
                    'order_sha256' => hash('sha256', $provider.'|'.$orderId),
                    'payment_sha256' => hash('sha256', $provider.'|'.$paymentId),
                    'settlement_sha256' => $evidence['settlement_sha256'],
                    'utr_sha256' => $evidence['utr_sha256'],
                    'settlement_date_ist' => $settlementDate,
                    'currency' => 'INR',
                    'gross_minor' => $amountMinor,
                    'net_minor' => $evidence['net_minor'],
                    'deduction_minor' => $evidence['deduction_minor'],
                    'bank_credit_verified' => false,
                    'settlement_verified' => false,
                    'commercial_order_confirmed' => false,
                    'entitlement_issued' => false,
                    'live_charging_enabled' => false,
                ],
            ]);
        }, 3);
    }
}
