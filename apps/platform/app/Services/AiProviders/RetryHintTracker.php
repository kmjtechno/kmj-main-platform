<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

/**
 * Aggregates upstream Retry-After back-off hints across a multi-provider failover chain.
 *
 * Design adopted from the MIT-licensed FreeLLMAPI project (server/src/lib/retry-hint.ts):
 * a Retry-After hint is only honest when EVERY attempted candidate was rate-limited with
 * an explicit delay, and then it returns the SOONEST moment any candidate recovers.
 */
final class RetryHintTracker
{
    private ?int $minSeconds = null;

    private bool $unknown = false;

    private int $attempts = 0;

    public function record(string $errorCode, ?int $retryAfterSeconds): void
    {
        $this->attempts++;

        if ($errorCode !== 'rate_limited' || $retryAfterSeconds === null || $retryAfterSeconds <= 0) {
            $this->unknown = true;

            return;
        }

        $this->minSeconds = $this->minSeconds === null
            ? $retryAfterSeconds
            : min($this->minSeconds, $retryAfterSeconds);
    }

    public function retryAfterSeconds(): ?int
    {
        if ($this->attempts === 0 || $this->unknown) {
            return null;
        }

        return $this->minSeconds;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }
}
