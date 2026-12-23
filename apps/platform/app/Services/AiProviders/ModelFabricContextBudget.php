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
        $envelope = self::inputEnvelope($messages);

        return $envelope !== null && $envelope <= $verifiedContextLimit - $outputReserve;
    }

    /**
     * Advisory token headroom, never quota or a reason to truncate a prompt.
     *
     * @param  list<array{role: string, content: string}>  $messages
     */
    public static function routingReserve(array $messages, int $outputReserve): int
    {
        return max(2048, (self::inputEnvelope($messages) ?? 0) + $outputReserve);
    }

    /** @param  list<array{role: string, content: string}>  $messages */
    private static function inputEnvelope(array $messages): ?int
    {
        $encoded = json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (! is_string($encoded)) {
            return null;
        }

        // Byte upper-bound plus bounded per-turn/chat-template overhead. This
        // intentionally overestimates many languages rather than truncating.
        return strlen($encoded) + count($messages) * 8 + 512;
    }
}
