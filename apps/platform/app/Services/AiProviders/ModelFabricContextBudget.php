<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

/**
 * No-LLM, no-network conservative preflight of an explicitly evidenced context
 * window. Unknown context windows stay UNKNOWN; this check does not attest one.
 * Actual provider tokenization can differ: the provider must still enforce its
 * own maximum and caller must preserve full task context on safe retry.
 */
final class ModelFabricContextBudget
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public static function fits(array $messages, ?int $verifiedContextLimit, int $outputReserve = 1024): bool
    {
        if ($verifiedContextLimit === null) {
            // Existing routes without a reviewed context window are unchanged;
            // callers must not present this as a context-capacity attestation.
            return true;
        }
        if ($verifiedContextLimit <= 0 || $outputReserve < 1 || $outputReserve >= $verifiedContextLimit) {
            return false;
        }
        $encoded = json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! is_string($encoded)) {
            return false;
        }
        // Byte upper-bound plus bounded per-turn/chat-template overhead. This
        // intentionally overestimates many languages rather than truncating.
        $envelope = strlen($encoded) + count($messages) * 8 + 512;

        return $envelope <= $verifiedContextLimit - $outputReserve;
    }
}
