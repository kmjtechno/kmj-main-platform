<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Read-only native admission verifier for owner-attested free-tier Groq models.
 * Performs only a pinned GET /models catalog check (no inference, no token spend)
 * and fails closed on non-canonical endpoints, inactive/missing models, or zero quota.
 */
final class NativeGroqAdmission
{
    private const BASE = 'https://api.groq.com/openai/v1';

    private const MAX_CATALOG_BYTES = 2_000_000;

    private const CONSERVATIVE_LIMIT = 100;

    private const CONSERVATIVE_REMAINING = 50;

    public function __construct(private readonly EndpointGuard $guard) {}

    /** @param list<string> $approvedHosts */
    public function verify(string $baseUrl, string $apiKey, array $approvedHosts, string $model): bool
    {
        return $this->remainingRequests($baseUrl, $apiKey, $approvedHosts, $model) > 0;
    }

    /** @param list<string> $approvedHosts */
    public function remainingRequests(string $baseUrl, string $apiKey, array $approvedHosts, string $model): int
    {
        return $this->verifiedQuota($baseUrl, $apiKey, $approvedHosts, $model)['remaining'] ?? 0;
    }

    /**
     * Live read-only authenticated check that the exact attested model is currently
     * active on Groq's canonical API endpoint and not rate-limited.
     *
     * @param  list<string>  $approvedHosts
     * @return array{limit: int, remaining: int}|null
     */
    public function verifiedQuota(string $baseUrl, string $apiKey, array $approvedHosts, string $model): ?array
    {
        if ($baseUrl !== self::BASE || $apiKey === '' || ! self::validModel($model) || ! defined('CURLOPT_RESOLVE')) {
            return null;
        }

        try {
            $target = $this->guard->validate(self::BASE, $approvedHosts);
            $catalog = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$target['host'].':443:'.$target['ip']]],
            ])->withToken($apiKey)->acceptJson()->timeout(10)->connectTimeout(5)->get(self::BASE.'/models');

            if ($catalog->status() !== 200 || strlen($catalog->body()) > self::MAX_CATALOG_BYTES) {
                return null;
            }
            if (! self::modelEligible($catalog->json('data'), $model)) {
                return null;
            }

            return self::parseQuota($catalog->header('x-ratelimit-limit-requests'), $catalog->header('x-ratelimit-remaining-requests'));
        } catch (ConnectionException|InvalidArgumentException) {
            return null;
        }
    }

    public static function modelEligible(mixed $catalog, string $model): bool
    {
        if (! self::validModel($model) || ! is_array($catalog) || ! array_is_list($catalog) || count($catalog) > 1000) {
            return false;
        }
        $matches = 0;
        foreach ($catalog as $row) {
            if (! is_array($row) || ($row['id'] ?? null) !== $model) {
                continue;
            }
            $matches++;
            if (array_key_exists('active', $row) && $row['active'] !== true) {
                return false;
            }
        }

        return $matches === 1;
    }

    /**
     * @return array{limit: int, remaining: int}|null
     */
    public static function parseQuota(?string $limitHeader, ?string $remainingHeader): ?array
    {
        $hasLimit = is_string($limitHeader) && trim($limitHeader) !== '';
        $hasRemaining = is_string($remainingHeader) && trim($remainingHeader) !== '';
        if (! $hasLimit && ! $hasRemaining) {
            return ['limit' => self::CONSERVATIVE_LIMIT, 'remaining' => self::CONSERVATIVE_REMAINING];
        }
        if (! $hasRemaining || preg_match('/\A\d{1,8}\z/', trim($remainingHeader)) !== 1) {
            return null;
        }
        $remaining = (int) trim($remainingHeader);
        if ($remaining <= 0) {
            return null;
        }
        if (! $hasLimit) {
            return ['limit' => max(self::CONSERVATIVE_LIMIT, $remaining), 'remaining' => $remaining];
        }
        if (preg_match('/\A[1-9]\d{0,7}\z/', trim($limitHeader)) !== 1) {
            return null;
        }
        $limit = (int) trim($limitHeader);
        if ($remaining > $limit) {
            return null;
        }

        return ['limit' => $limit, 'remaining' => $remaining];
    }

    private static function validModel(string $model): bool
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9._\/-]{0,127}\z/', $model) === 1;
    }
}
