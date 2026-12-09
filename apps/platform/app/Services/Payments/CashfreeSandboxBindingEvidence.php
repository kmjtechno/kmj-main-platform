<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\OperatorActionAudit;

/**
 * Bind a new sandbox order to the exact encrypted credential revision used
 * for provider creation. Rotation requires review, not silent adoption of
 * an identical merchant order ID belonging to another credential pair.
 * No private material or payment session is recorded.
 */
final class CashfreeSandboxBindingEvidence
{
    public function record(int $actorUserId, string $orderId, string $providerOrderId, int $amountMinor, string $revision): void
    {
        OperatorActionAudit::query()->create([
            'actor_user_id' => $actorUserId,
            'action' => 'payment_gateway.cashfree_sandbox_link',
            'outcome' => 'linked_sandbox_only',
            'metadata' => $this->metadata($orderId, $providerOrderId, $amountMinor, $revision),
        ]);
    }

    public function matches(string $orderId, string $providerOrderId, int $amountMinor, string $revision): bool
    {
        $receipts = OperatorActionAudit::query()
            ->where('action', 'payment_gateway.cashfree_sandbox_link')
            ->where('outcome', 'linked_sandbox_only')
            ->where('metadata->commercial_order_id', $orderId)
            ->limit(2)->get(['metadata']);
        if ($receipts->count() !== 1) {
            return false;
        }
        $actual = $receipts->first()?->getAttribute('metadata');
        if (! is_array($actual)) {
            return false;
        }

        foreach ($this->metadata($orderId, $providerOrderId, $amountMinor, $revision) as $name => $value) {
            if (($actual[$name] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, int|string> */
    private function metadata(string $orderId, string $providerOrderId, int $amountMinor, string $revision): array
    {
        return [
            'provider' => 'cashfree',
            'environment' => 'sandbox',
            'commercial_order_id' => $orderId,
            'provider_order_sha256' => hash('sha256', 'cashfree|'.$providerOrderId),
            'currency' => 'INR',
            'amount_minor' => $amountMinor,
            'credential_revision' => $revision,
        ];
    }
}
