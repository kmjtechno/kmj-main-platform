<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelEvidence;
use App\Models\AiModelRequest;
use App\Models\AiProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Failover over verified-zero routes only (design ideas adopted from the MIT-licensed FreeLLMAPI
 * project: cooldowns, bounded retries, per-provider circuit breaking). It only ever walks routes
 * that ModelFabricRouter admits, so a failover can never reach a paid or unknown-cost model, and
 * ProviderManager re-checks admission on every call. Only metadata is logged.
 */
final class ModelFabricGateway
{
    public const MAX_ATTEMPTS = 3;

    private const RATE_LIMIT_COOLDOWN = 60;

    private const KILO_HOURLY_CAP = 200;

    private const KILO_COOLDOWN_KEY = 'modelfabric:kilo-free:shared-cooldown';

    private const SOFT_FAIL_COOLDOWN = 30;

    private const CIRCUIT_COOLDOWN = 300;

    private const AUTH_COOLDOWN = 3600;

    private const DEAD_MODEL_COOLDOWN = 21600;

    private const CIRCUIT_THRESHOLD = 3;

    private const STICKY_TTL = 1800;

    private const RESPONSE_CACHE_TTL = 120;

    public function __construct(
        private readonly ModelFabricRouter $router,
        private readonly ProviderManager $manager,
        private readonly TaskProfiler $profiler,
        private readonly RouteScorer $scorer,
    ) {}

    /**
     * Preserve the workspace's explicit provider/model choice without bypassing
     * the shared gateway's admission, quota reservation and cooldown checks.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @return array{ok: bool, content: ?string, error_code: ?string, provider: ?string, model: ?string, attempts: int, profile: string}
     */
    public function completeSelected(AiProvider $provider, string $model, array $messages, bool $publicPromptsConfirmed = false): array
    {
        try {
            $this->manager->assertInferenceAllowed($provider, $model);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return $this->fail($exception->getMessage(), 0, $this->profiler->classify($messages, 'chat'));
        }

        return $this->complete($provider->organization_id, $messages, publicPromptsConfirmed: $publicPromptsConfirmed, selectedRoute: ['provider_id' => $provider->id, 'model' => $model]);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array{provider_id: string, model: string}|null  $selectedRoute
     * @param  array{provider_id: string, model: string}|null  $nativeRoute
     * @param  array<string, mixed>|null  $structuredSchema
     * @param  (\Closure(): bool)|null  $dispatchAllowed
     * @param  list<string>|null  $allowedToolNames
     * @return array{ok: bool, content: ?string, error_code: ?string, provider: ?string, model: ?string, attempts: int, profile: string, retry_after_seconds?: int, cache_hit?: bool, tool_calls?: list<array{id: string, type: 'function', function: array{name: string, arguments: string}}>, tool_call_dialect?: ?string}
     */
    public function complete(string $organizationId, array $messages, string $capability = 'chat', bool $privateSource = false, ?string $sessionKey = null, bool $strictFreeCloud = false, ?int $maxCodingTokens = null, ?array $nativeRoute = null, bool $publicPromptsConfirmed = false, ?array $selectedRoute = null, bool $privateMailConsent = false, bool $verifiedPublicCloudOnly = false, ?array $structuredSchema = null, ?\Closure $dispatchAllowed = null, ?array $allowedToolNames = null, bool $allowResponseCache = false): array
    {
        $profile = $this->profiler->classify($messages, $capability);
        if ($verifiedPublicCloudOnly && ($privateSource || $capability !== 'chat' || ! $publicPromptsConfirmed)) {
            return $this->fail('public_cloud_consent_required', 0, $profile);
        }
        // The preceding public-cloud admission already rejects private
        // payloads, non-chat capabilities and absent consent before routing.
        if ($structuredSchema !== null && ! $verifiedPublicCloudOnly) {
            return $this->fail('structured_policy_required', 0, $profile);
        }

        // Two distinct, consent-gated private workflows:
        // 1. Source-code generation requires strict-free-cloud and a consumed
        //    native ticket bound to the exact authenticated request.
        // 2. Internal Mail AI drafting requires fresh per-request human consent,
        //    plus the router's no-training evidence and free-price admission.
        // A bare private chat/code call, or an API caller's untrusted claim,
        // can never qualify as the internal mail workflow.
        if ($privateSource) {
            $nativeCoding = $capability === 'code' && $strictFreeCloud
                && $nativeRoute !== null && ! $privateMailConsent;
            $consentedMail = $capability === 'chat' && ! $strictFreeCloud
                && $nativeRoute === null && $privateMailConsent;
            if (! $nativeCoding && ! $consentedMail) {
                return $this->fail('native_admission_required', 0, $profile);
            }
        } elseif ($privateMailConsent) {
            return $this->fail('invalid_private_mail_policy', 0, $profile);
        }
        if ($strictFreeCloud && ($capability !== 'code' || ! $privateSource || ($maxCodingTokens !== null && ($maxCodingTokens < 1 || $maxCodingTokens > 4096)))) {
            return $this->fail('invalid_coding_policy', 0, $profile);
        }
        $plan = $this->router->plan($organizationId, $capability, $privateSource, $strictFreeCloud, $publicPromptsConfirmed, $verifiedPublicCloudOnly);
        if ($plan['status'] === ModelFabricRouter::NO_ROUTE) {
            return $this->fail(ModelFabricRouter::NO_ROUTE, 0, $profile);
        }
        if ($structuredSchema !== null) {
            // ModelFabric's structured product facts cannot be sent to a
            // generic, local, credited or non-schema provider as a fallback.
            $approved = AiProvider::query()->where('organization_id', $organizationId)
                ->where('preset', 'openrouter')
                ->where('base_url', 'https://openrouter.ai/api/v1')->pluck('id')->all();
            $plan['routes'] = array_values(array_filter($plan['routes'],
                static fn (array $route): bool => in_array($route['provider_id'], $approved, true)
                    && preg_match('/\A[a-z0-9][a-z0-9._-]{0,62}\/[A-Za-z0-9][A-Za-z0-9._-]{0,80}:free\z/', (string) $route['model']) === 1
            ));
            if ($plan['routes'] === []) {
                return $this->fail(ModelFabricRouter::NO_ROUTE, 0, $profile);
            }
        }
        if ($nativeRoute !== null) {
            if (! $strictFreeCloud) {
                return $this->fail('invalid_coding_policy', 0, $profile);
            }
            $plan['routes'] = array_values(array_filter($plan['routes'], static fn (array $route): bool => $route['provider_id'] === $nativeRoute['provider_id'] && $route['model'] === $nativeRoute['model']));
            if ($plan['routes'] === []) {
                return $this->fail(ModelFabricRouter::NO_ROUTE, 0, $profile);
            }
        }
        if ($selectedRoute !== null) {
            $plan['routes'] = array_values(array_filter($plan['routes'], static fn (array $route): bool => $route['provider_id'] === $selectedRoute['provider_id'] && $route['model'] === $selectedRoute['model']));
            if ($plan['routes'] === []) {
                return $this->fail(ModelFabricRouter::NO_ROUTE, 0, $profile);
            }
        }
        // Never discard a message to fit a different model. Reject only routes
        // with an independently evidenced context window too small for the
        // entire canonical message set and reserved output budget.
        $plan['routes'] = array_values(array_filter($plan['routes'], static fn (array $route): bool => ModelFabricContextBudget::fits(
            $messages,
            is_int($route['context_limit'] ?? null) ? $route['context_limit'] : null,
            $maxCodingTokens ?? 1024,
        )));
        if ($plan['routes'] === []) {
            return $this->fail('CONTEXT_TOO_LARGE', 0, $profile);
        }

        // Exact SHA-256 zero-token response cache for opt-in public short-turn chat.
        // Never caches private, strict-coding, structured, or tool-call requests.
        $responseCacheKey = ($allowResponseCache && ! $privateSource && ! $strictFreeCloud && $structuredSchema === null && $allowedToolNames === null && $capability === 'chat' && count($messages) <= 3)
            ? $this->responseCacheKey($organizationId, $capability, $messages)
            : null;
        if ($responseCacheKey !== null) {
            $cached = Cache::get($responseCacheKey);
            if (is_array($cached) && is_string($cached['content'] ?? null)) {
                return [
                    'ok' => true,
                    'content' => $cached['content'],
                    'error_code' => null,
                    'provider' => is_string($cached['provider'] ?? null) ? $cached['provider'] : null,
                    'model' => is_string($cached['model'] ?? null) ? $cached['model'] : null,
                    'attempts' => 0,
                    'profile' => $profile,
                    'cache_hit' => true,
                ];
            }
        }

        $limits = $this->providerLimits($organizationId);
        $modelUsed = ModelFabricOwnerQuota::modelUsage($organizationId);
        // Existing metadata ledger, scoped to this tenant and a bounded recent
        // window; no new provider inference or untrusted quality claims.
        $reliability = app(ModelFabricReliability::class)->recent($organizationId, $plan['routes']);
        $expectedTokens = ModelFabricContextBudget::routingReserve($messages, $structuredSchema !== null ? 4096 : ($maxCodingTokens ?? 1024));
        $plan['routes'] = $this->scorer->order($plan['routes'], $profile, function (string $id, string $model) use ($limits, $modelUsed, $reliability, $expectedTokens): array {
            $modelPressure = $this->modelQuotaPressure($id, $model, $limits[$id] ?? null, $modelUsed);

            return [
                'low' => $this->nearLimit($id, $model, (bool) ($limits[$id]['model_scoped'] ?? false), $expectedTokens)
                    || $this->nearOwnerCap($limits[$id] ?? null)
                    || $modelPressure['near'],
                'fails' => (int) Cache::get($this->failKey($id), 0),
                'priority' => (int) ($limits[$id]['priority'] ?? 100),
                'samples' => $reliability[$id.'|'.$model]['samples'] ?? 0,
                'success_pct' => $reliability[$id.'|'.$model]['success_pct'] ?? null,
                'p95_latency_ms' => $reliability[$id.'|'.$model]['p95_latency_ms'] ?? null,
                'headroom_pct' => $this->routeHeadroomPct($id, $model, $limits[$id] ?? null, $expectedTokens, $modelPressure['headroom_pct']),
            ];
        });

        // Count every local attempt against the most conservative current credit cap for a connection.
        // A request count is not a monetary balance. The provider's hard no-overage policy is still required.
        $creditUsed = $this->creditUsage($organizationId, $plan['routes']);
        // Sticky sessions are a preference only. Apply quota partitioning AFTER stickiness so
        // continuity and owner priority cannot keep sending work to a nearly exhausted route.
        $plan['routes'] = $this->preferSticky($plan['routes'], $organizationId, $sessionKey);
        $plan['routes'] = $this->sinkNearQuota($organizationId, $plan['routes'], $creditUsed, $limits, $expectedTokens, $modelUsed);

        $attempts = 0;
        $last = 'all_routes_cooling_down';
        $retryTracker = new RetryHintTracker;
        $hadNonRateLimitAttempt = false;
        foreach ($plan['routes'] as $route) {
            if ($attempts >= self::MAX_ATTEMPTS) {
                break;
            }
            $providerId = (string) $route['provider_id'];
            if (self::coolingUntil($providerId) !== null) {
                continue;
            }
            // A model-specific 429 or dead-model 404 should not disable sibling models at the same provider.
            if ($this->modelCoolingUntil($providerId, (string) $route['model']) !== null) {
                $last = 'model_rate_limited';

                continue;
            }
            if ($this->dailyQuotaExhausted($providerId, (string) $route['model'], (bool) ($limits[$providerId]['model_scoped'] ?? false))) {
                $last = 'provider_daily_quota_exhausted';

                continue;
            }
            // Per-model conservative cap: skip an exhausted model while keeping sibling models active.
            $modelPressure = $this->modelQuotaPressure($providerId, (string) $route['model'], $limits[$providerId] ?? null, $modelUsed);
            if ($modelPressure['exhausted'] !== null) {
                $last = $modelPressure['exhausted'];

                continue;
            }
            if (($route['cost_class'] ?? 'free') === 'credit-limited') {
                $cap = $this->sharedCreditCap($organizationId, $providerId, (int) ($route['credit_daily_cap'] ?? 0));
                if ($cap <= 0 || ($creditUsed[$providerId] ?? 0) >= $cap) {
                    $last = 'credit_cap_reached';

                    continue;
                }
            }
            // Local owner caps are independent of provider billing and reset windows.
            if (($limits[$providerId]['owner_exhausted'] ?? null) !== null) {
                $last = $limits[$providerId]['owner_exhausted'];

                continue;
            }
            // Reserve the attempt BEFORE the outbound request. A short database
            // transaction serializes reservations for the same provider, including
            // across PHP workers. A crash consumes the reservation conservatively.
            $reservation = $this->reserveAttempt($organizationId, $providerId, (string) $route['model'], $capability, $privateSource, $strictFreeCloud, $publicPromptsConfirmed, $verifiedPublicCloudOnly);
            if ($reservation['error'] !== null) {
                $last = $reservation['error'];

                continue;
            }
            $provider = $reservation['provider'];
            $attempt = $reservation['attempt'];

            $attempts++;
            $started = hrtime(true);
            $result = $this->manager->complete($provider, (string) $route['model'], $messages, $strictFreeCloud ? ($maxCodingTokens ?? 1024) : null, $attempt, $publicPromptsConfirmed, $privateSource, $structuredSchema, $dispatchAllowed);
            $latency = (int) ((hrtime(true) - $started) / 1_000_000);

            $attempt->update([
                'outcome' => $result['ok'] ? 'ok' : 'failed',
                'error_code' => $result['ok'] ? null : $result['error_code'],
                'latency_ms' => max(0, $latency),
            ]);
            $this->learnLimits($providerId, (string) $route['model'], (bool) ($limits[$providerId]['model_scoped'] ?? false), $result['rate'] ?? null);
            if ($result['ok']) {
                $rescued = null;
                if ($allowedToolNames !== null && $allowedToolNames !== [] && is_string($result['content'])) {
                    $rescued = ToolCallRescue::rescue($result['content'], $allowedToolNames);
                    if ($rescued['status'] === 'dead_turn') {
                        $last = 'malformed_tool_call';
                        $hadNonRateLimitAttempt = true;
                        $retryTracker->record($last, null);
                        $attempt->update([
                            'outcome' => 'failed',
                            'error_code' => $last,
                        ]);
                        $this->penalize($provider, (string) $route['model'], $last, $result['rate'] ?? null);
                        if ($structuredSchema !== null || $privateSource) {
                            break;
                        }

                        continue;
                    }
                }
                if ($provider->preset === 'openrouter') {
                    Cache::forget(OpenRouterThrottle::key($providerId, (string) $route['model']));
                    Cache::forget(OpenRouterThrottle::sourceKey($providerId));
                }
                Cache::forget($this->failKey($providerId));
                if ($sessionKey !== null) {
                    Cache::put($this->stickyKey($organizationId, $sessionKey), $providerId.'|'.(string) $route['model'], self::STICKY_TTL);
                }
                if ($responseCacheKey !== null && $rescued === null && is_string($result['content']) && $result['content'] !== '') {
                    Cache::put($responseCacheKey, [
                        'content' => $result['content'],
                        'provider' => $provider->name,
                        'model' => (string) $route['model'],
                    ], self::RESPONSE_CACHE_TTL);
                }
                $this->degradationStatus($organizationId);

                return [
                    'ok' => true,
                    'content' => $result['content'],
                    'error_code' => null,
                    'provider' => $provider->name,
                    'model' => (string) $route['model'],
                    'attempts' => $attempts,
                    'profile' => $profile,
                    ...($rescued !== null && $rescued['status'] === 'rescued' ? [
                        'tool_calls' => $rescued['tool_calls'],
                        'tool_call_dialect' => $rescued['dialect'],
                    ] : []),
                ];
            }

            $last = (string) ($result['error_code'] ?? 'unknown');
            if ($last !== 'rate_limited') {
                $hadNonRateLimitAttempt = true;
            }
            // Struggle escalation: drop sticky pin immediately when the pinned route fails.
            if ($sessionKey !== null) {
                Cache::forget($this->stickyKey($organizationId, $sessionKey));
            }
            $retryTracker->record($last, $result['rate']['retry_after'] ?? null);
            $this->penalize($provider, (string) $route['model'], $last, $result['rate'] ?? null);
            // Public non-streaming chat has not exposed the rejected reply, so
            // the existing bounded verified-free fallback can carry the full
            // original messages to another eligible model. Private-source and
            // structured work must not silently replay an ambiguous response.
            if ($structuredSchema !== null || $privateSource || $last === 'response_too_large') {
                break;
            }
        }

        // A retry hint is emitted only when a CURRENT, already-admitted
        // route is actually cooling. Account billing credits and unknown daily
        // reset windows are never guessed or represented as a Retry-After.
        $retryAfter = $retryTracker->retryAfterSeconds();
        if ($retryAfter === null && ! $hadNonRateLimitAttempt && in_array($last, ['rate_limited', 'model_rate_limited', 'all_routes_cooling_down'], true)) {
            $now = now()->getTimestamp();
            foreach ($plan['routes'] as $route) {
                $providerId = (string) $route['provider_id'];
                $until = max(
                    self::coolingUntil($providerId) ?? 0,
                    $this->modelCoolingUntil($providerId, (string) $route['model']) ?? 0,
                );
                if ($until > $now) {
                    $remaining = $until - $now;
                    $retryAfter = $retryAfter === null ? $remaining : min($retryAfter, $remaining);
                }
            }
        }

        return $this->fail($last, $attempts, $profile, $retryAfter);
    }

    /**
     * Owner priority/cap plus today's routed attempts (UTC day) per provider of this organization.
     *
     * @return array<string, array{preset: string, priority: int, hourly_cap: ?int, hourly_used: int, cap: ?int, used: int, monthly_cap: ?int, monthly_used: int, model_scoped: bool, keyless_near: bool, owner_near: bool, owner_exhausted: ?string}>
     */
    private function providerLimits(string $organizationId): array
    {
        $used = ModelFabricOwnerQuota::usage($organizationId);
        $out = [];
        foreach (AiProvider::query()->where('organization_id', $organizationId)->get(['id', 'preset', 'priority', 'hourly_request_cap', 'daily_request_cap', 'monthly_request_cap']) as $provider) {
            $pressure = ModelFabricOwnerQuota::pressure($provider, $used[$provider->id] ?? null);
            $out[$provider->id] = [
                'preset' => (string) $provider->preset,
                'priority' => (int) $provider->priority,
                'hourly_cap' => $provider->hourly_request_cap === null ? null : (int) $provider->hourly_request_cap,
                'hourly_used' => $used[$provider->id]['hourly'] ?? 0,
                'cap' => $provider->daily_request_cap === null ? null : (int) $provider->daily_request_cap,
                'used' => $used[$provider->id]['daily'] ?? 0,
                'monthly_cap' => $provider->monthly_request_cap === null ? null : (int) $provider->monthly_request_cap,
                'monthly_used' => $used[$provider->id]['monthly'] ?? 0,
                'owner_near' => $pressure['near'],
                'owner_exhausted' => $pressure['exhausted'],
                // Groq publishes per-model rate limits; unknown providers remain account-scoped.
                'model_scoped' => $provider->preset === 'groq',
                'keyless_near' => $provider->preset === 'kilo-free' && self::kiloHourlyUsage() >= 160,
            ];
        }

        return $out;
    }

    /**
     * Today's total routed attempts (UTC day) per connection, including non-credit models.
     *
     * @param  list<array<string, mixed>>  $routes
     * @return array<string, int>
     */
    private function creditUsage(string $organizationId, array $routes): array
    {
        $providerIds = [];
        foreach ($routes as $route) {
            if (($route['cost_class'] ?? 'free') === 'credit-limited') {
                $providerIds[(string) $route['provider_id']] = true;
            }
        }
        if ($providerIds === []) {
            return [];
        }

        $used = [];
        $rows = AiModelRequest::query()
            ->where('organization_id', $organizationId)
            ->whereIn('ai_provider_id', array_keys($providerIds))
            ->where('created_at', '>=', now()->utc()->startOfDay())
            ->selectRaw('ai_provider_id, count(*) as c')
            ->groupBy('ai_provider_id')
            ->toBase()
            ->get();
        foreach ($rows as $row) {
            $used[(string) $row->ai_provider_id] = (int) $row->c;
        }

        return $used;
    }

    /**
     * Stable partition: prefer healthy quota headroom, including per-model daily caps, owner caps, and provider-reported limits.
     *
     * @param  list<array<string, mixed>>  $routes
     * @param  array<string, int>  $creditUsed
     * @param  array<string, array{preset: string, priority: int, hourly_cap: ?int, hourly_used: int, cap: ?int, used: int, monthly_cap: ?int, monthly_used: int, model_scoped: bool, keyless_near: bool, owner_near: bool, owner_exhausted: ?string}>  $limits
     * @param  array<string, array{daily: int, recent: int}>  $modelUsed
     * @return list<array<string, mixed>>
     */
    private function sinkNearQuota(string $organizationId, array $routes, array $creditUsed, array $limits, int $expectedTokens, array $modelUsed = []): array
    {
        $normal = [];
        $near = [];
        foreach ($routes as $route) {
            $providerId = (string) $route['provider_id'];
            $model = (string) $route['model'];
            $cap = ($route['cost_class'] ?? 'free') === 'credit-limited'
                ? $this->sharedCreditCap($organizationId, $providerId, (int) ($route['credit_daily_cap'] ?? 0)) : 0;
            $used = $creditUsed[$providerId] ?? 0;
            $limit = $limits[$providerId] ?? null;
            $modelPressure = $this->modelQuotaPressure($providerId, $model, $limit, $modelUsed);
            $nearCreditCap = ($route['cost_class'] ?? 'free') === 'credit-limited' && $cap > 0 && $used * 10 >= $cap * 8;
            if ($nearCreditCap || ($limit['keyless_near'] ?? false) || $this->nearOwnerCap($limit)
                || $modelPressure['near']
                || $this->nearLimit($providerId, $model, (bool) ($limit['model_scoped'] ?? false), $expectedTokens)) {
                $near[] = $route;
            } else {
                $normal[] = $route;
            }
        }

        return [...$normal, ...$near];
    }

    /**
     * Evaluate per-model daily cap pressure so limited models shift proactively BEFORE exhaustion.
     *
     * @param  array{preset?: string}|null  $limit
     * @param  array<string, array{daily: int, recent: int}>  $modelUsed
     * @return array{near: bool, exhausted: ?string, headroom_pct: ?int}
     */
    private function modelQuotaPressure(string $providerId, string $model, ?array $limit, array $modelUsed): array
    {
        $preset = (string) ($limit['preset'] ?? '');
        if ($preset === '') {
            return ['near' => false, 'exhausted' => null, 'headroom_pct' => null];
        }

        $cap = ModelFabricPresetRules::modelDailyCap($preset, $model);

        return ModelFabricOwnerQuota::modelPressure($modelUsed[$providerId.'|'.$model] ?? null, $cap);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    private function responseCacheKey(string $organizationId, string $capability, array $messages): string
    {
        return 'modelfabric:resp-cache:'.hash('sha256', $organizationId.'|'.$capability.'|'.(json_encode($messages) ?: ''));
    }

    /**
     * Compute the tightest remaining quota percentage (0-100) across observed provider headers,
     * per-model daily caps, and owner daily/monthly caps so RouteScorer shifts traffic BEFORE hitting any cap.
     *
     * @param  array{hourly_cap?: ?int, hourly_used?: int, cap: ?int, used: int, monthly_cap: ?int, monthly_used: int, model_scoped: bool}|null  $limit
     */
    private function routeHeadroomPct(string $providerId, string $model, ?array $limit, int $expectedTokens, ?int $modelHeadroomPct = null): ?int
    {
        $pcts = [];
        if (is_int($modelHeadroomPct)) {
            $pcts[] = $modelHeadroomPct;
        }
        $modelScoped = (bool) ($limit['model_scoped'] ?? false);
        $daily = $modelScoped ? Cache::get($this->dailyRateKey($providerId, $model)) : null;
        $seen = Cache::get($this->rateKey($providerId, $model, $modelScoped));
        $forecast = ModelFabricQuotaRadar::forecast(
            is_array($seen) ? $seen : null,
            is_array($daily) ? $daily : null,
            expectedTokens: $expectedTokens,
        );
        if (is_array($daily) && is_int($daily['remaining'] ?? null) && is_int($daily['limit'] ?? null) && $daily['limit'] > 0) {
            $pcts[] = max(0, min(100, (int) floor((max(0, $daily['remaining']) / $daily['limit']) * 100)));
        } elseif ($forecast['hard_exhausted']) {
            $pcts[] = 0;
        } elseif ($forecast['near_limit']) {
            $pcts[] = 15;
        }
        $hourlyCap = $limit['hourly_cap'] ?? null;
        if (is_int($hourlyCap) && $hourlyCap > 0) {
            $pcts[] = max(0, min(100, (int) floor((max(0, $hourlyCap - ($limit['hourly_used'] ?? 0)) / $hourlyCap) * 100)));
        }
        $dailyCap = $limit['cap'] ?? null;
        if (is_int($dailyCap) && $dailyCap > 0) {
            $pcts[] = max(0, min(100, (int) floor((max(0, $dailyCap - ($limit['used'] ?? 0)) / $dailyCap) * 100)));
        }
        $monthlyCap = $limit['monthly_cap'] ?? null;
        if (is_int($monthlyCap) && $monthlyCap > 0) {
            $pcts[] = max(0, min(100, (int) floor((max(0, $monthlyCap - ($limit['monthly_used'] ?? 0)) / $monthlyCap) * 100)));
        }

        return $pcts === [] ? null : min($pcts);
    }

    private function stickyKey(string $organizationId, string $sessionKey): string
    {
        return 'modelfabric:sticky:'.hash('sha256', $organizationId.'|'.$sessionKey);
    }

    /**
     * @param  list<array<string, mixed>>  $routes
     * @return list<array<string, mixed>>
     */
    private function preferSticky(array $routes, string $organizationId, ?string $sessionKey): array
    {
        if ($sessionKey === null) {
            return $routes;
        }
        $last = Cache::get($this->stickyKey($organizationId, $sessionKey));
        if (! is_string($last)) {
            return $routes;
        }
        $first = [];
        $rest = [];
        foreach ($routes as $route) {
            if ($last === $route['provider_id'].'|'.$route['model']) {
                $first[] = $route;
            } else {
                $rest[] = $route;
            }
        }

        return [...$first, ...$rest];
    }

    /** @param  array{owner_near: bool}|null  $limit */
    private function nearOwnerCap(?array $limit): bool
    {
        return $limit['owner_near'] ?? false;
    }

    /**
     * Read-only local reservation preflight for native admission tickets.
     *
     * A ticket must not claim a coding route can dispatch when its provider,
     * exact model, observed daily quota, per-model daily cap, or owner daily cap already blocks it.
     * The actual transaction still rechecks every limit at dispatch: this
     * method neither reserves quota nor attests account billing.
     */
    public function nativePreflightAllowed(AiProvider $provider, string $model): bool
    {
        if (self::coolingUntil($provider->id) !== null
            || $this->modelCoolingUntil($provider->id, $model) !== null
            || $this->dailyQuotaExhausted($provider->id, $model, $provider->preset === 'groq')) {
            return false;
        }
        $usage = ModelFabricOwnerQuota::usage($provider->organization_id, $provider->id);
        if (ModelFabricOwnerQuota::pressure($provider, $usage[$provider->id] ?? null)['exhausted'] !== null) {
            return false;
        }
        $modelCap = ModelFabricPresetRules::modelDailyCap((string) $provider->preset, $model);
        if ($modelCap !== null && $modelCap > 0) {
            $modelUsed = ModelFabricOwnerQuota::modelUsage($provider->organization_id, $provider->id);
            if (ModelFabricOwnerQuota::modelPressure($modelUsed[$provider->id.'|'.$model] ?? null, $modelCap)['exhausted'] !== null) {
                return false;
            }
        }

        return true;
    }

    /** Advisory ranking only; it does not grant native admission. */
    public function nativeQuotaNear(AiProvider $provider, string $model): bool
    {
        $usage = ModelFabricOwnerQuota::usage($provider->organization_id, $provider->id);
        if (ModelFabricOwnerQuota::pressure($provider, $usage[$provider->id] ?? null)['near']) {
            return true;
        }
        $modelCap = ModelFabricPresetRules::modelDailyCap((string) $provider->preset, $model);
        if ($modelCap !== null) {
            $modelUsed = ModelFabricOwnerQuota::modelUsage((string) $provider->organization_id, $provider->id);
            if (ModelFabricOwnerQuota::modelPressure($modelUsed[$provider->id.'|'.$model] ?? null, $modelCap)['near']) {
                return true;
            }
        }

        return $this->nearLimit($provider->id, $model, $provider->preset === 'groq');
    }

    /** Unix time until which the provider is skipped, or null when it may be used. */
    public static function coolingUntil(string $providerId): ?int
    {
        $until = Cache::get('modelfabric:cooldown:'.$providerId);

        return is_int($until) && $until > now()->getTimestamp() ? $until : null;
    }

    /**
     * Evaluate hysteresis-guarded global degraded-mode state for an organization's enabled providers.
     *
     * @return array{state: 'normal'|'degraded', healthy_providers: int, total_providers: int, ratio: float, degraded_at: ?int}
     */
    public function degradationStatus(string $organizationId, ?int $nowTimestamp = null): array
    {
        $providers = AiProvider::query()
            ->where('organization_id', $organizationId)
            ->where('enabled', true)
            ->get(['id', 'health']);

        $total = $providers->count();
        $healthy = 0;
        foreach ($providers as $provider) {
            if ($provider->health === 'ok' && self::coolingUntil($provider->id) === null) {
                $healthy++;
            }
        }

        return app(DegradationTracker::class)->evaluate($organizationId, $healthy, $total, $nowTimestamp);
    }

    public function isDegraded(string $organizationId, ?int $nowTimestamp = null): bool
    {
        return $this->degradationStatus($organizationId, $nowTimestamp)['state'] === 'degraded';
    }

    /**
     * Pre-emptive shift: remember the provider's own remaining-quota headers for a short window so the
     * scorer moves work away BEFORE the limit is hit. Counts come only from what the provider reports.
     *
     * @param  array{requests_remaining: ?int, tokens_remaining: ?int, retry_after: ?int, daily_requests_limit?: int, daily_reset_seconds?: int, rate_limit_source?: string}|null  $rate
     */
    private function learnLimits(string $providerId, string $model, bool $modelScoped, ?array $rate): void
    {
        if ($rate === null || ($rate['requests_remaining'] === null && $rate['tokens_remaining'] === null)) {
            return;
        }
        // Groq's documented RPD window is independent of the short-lived TPM signal.
        // Never infer a daily reset for providers with undocumented header semantics.
        $dailyLimit = $rate['daily_requests_limit'] ?? null;
        $reset = $rate['daily_reset_seconds'] ?? null;
        if ($modelScoped && is_int($dailyLimit) && $dailyLimit > 0
            && is_int($reset) && $reset > 0 && $reset <= 86400
            && is_int($rate['requests_remaining']) && $rate['requests_remaining'] >= 0 && $rate['requests_remaining'] <= $dailyLimit) {
            Cache::put($this->dailyRateKey($providerId, $model), [
                'remaining' => $rate['requests_remaining'],
                'limit' => $dailyLimit,
                'reset_at' => now()->addSeconds($reset)->toIso8601String(),
            ], $reset);
        }
        $key = $this->rateKey($providerId, $model, $modelScoped);
        $seen = Cache::get($key);
        $maxRequests = max((int) ($rate['requests_remaining'] ?? 0), is_array($seen) ? (int) ($seen['max_requests'] ?? 0) : 0);
        Cache::put($key, [
            'requests' => $rate['requests_remaining'],
            'tokens' => $rate['tokens_remaining'],
            'max_requests' => $maxRequests,
            'observed_at' => now()->toIso8601String(),
        ], 120);
    }

    /**
     * Actual recent provider response headers only, not account billing credits or predicted quota.
     * Unknown, expired and unobserved values must stay unknown in the UI.
     *
     * @param  list<string>  $models
     * @return list<array<string, mixed>>
     */
    public function quotaObservations(AiProvider $provider, array $models): array
    {
        $modelScoped = $provider->preset === 'groq';
        // Show the owner's selected eligible model first; the directory can contain
        // more than twelve candidates and must not hide the model in actual use.
        $modelsToShow = $modelScoped ? $models : ['shared across models'];
        if ($modelScoped && is_string($provider->default_model) && in_array($provider->default_model, $models, true)) {
            $modelsToShow = [$provider->default_model, ...array_values(array_filter(
                $models,
                fn (string $model): bool => $model !== $provider->default_model,
            ))];
        }
        $providerCooling = self::coolingUntil($provider->id);
        $rateLimitSource = $provider->preset === 'openrouter'
            ? OpenRouterThrottle::allowlistedSource(Cache::get(OpenRouterThrottle::sourceKey($provider->id)))
            : null;
        $modelUsed = ModelFabricOwnerQuota::modelUsage((string) $provider->organization_id, $provider->id);
        $observations = [];
        foreach (array_slice($modelsToShow, 0, 12) as $model) {
            $observed = Cache::get($this->rateKey($provider->id, $model, $modelScoped));
            $daily = $modelScoped ? Cache::get($this->dailyRateKey($provider->id, $model)) : null;
            $modelCooling = $this->modelCoolingUntil($provider->id, $model);
            $modelCap = $modelScoped ? ModelFabricPresetRules::modelDailyCap((string) $provider->preset, $model) : null;
            $usedToday = $modelScoped ? ($modelUsed[$provider->id.'|'.$model]['daily'] ?? 0) : 0;
            $modelCapActive = $modelCap !== null && $modelCap > 0 && $usedToday * 4 >= $modelCap * 3;
            $cooling = max($providerCooling ?? 0, $modelCooling ?? 0);
            if (! is_array($observed) && ! is_array($daily) && $cooling === 0 && $rateLimitSource === null && ! $modelCapActive) {
                continue;
            }
            // Forecast is advisory only, not proof of price, billing credit,
            // upstream global capacity or a permitted inference route.
            $forecast = ModelFabricQuotaRadar::forecast(
                is_array($observed) ? $observed : null,
                is_array($daily) ? $daily : null,
                modelCap: $modelCapActive ? $modelCap : null,
                modelUsed: $modelCapActive ? $usedToday : 0,
            );
            $observations[] = [
                'pressure_status' => $forecast['status'],
                'near_limit' => $forecast['near_limit'],
                'request_headroom' => $forecast['request_headroom'],
                'pressure_reasons' => $forecast['reasons'],
                'cooling_until' => $cooling > 0 ? date('c', $cooling) : null,
                'cooldown_scope' => $cooling === 0 ? null : ($modelCooling !== null && $modelCooling >= ($providerCooling ?? 0) ? 'model' : 'provider'),
                'rate_limit_source' => $rateLimitSource,
                'model' => $model,
                'scope' => $modelScoped ? 'model' : 'provider',
                'requests_remaining' => is_array($observed) && is_int($observed['requests'] ?? null) ? $observed['requests'] : null,
                'tokens_remaining' => is_array($observed) && is_int($observed['tokens'] ?? null) ? $observed['tokens'] : null,
                'observed_at' => is_array($observed) ? ($observed['observed_at'] ?? null) : null,
                'daily_remaining' => is_array($daily) && is_int($daily['remaining'] ?? null) ? $daily['remaining'] : null,
                'daily_limit' => is_array($daily) && is_int($daily['limit'] ?? null) ? $daily['limit'] : null,
                'daily_reset_at' => is_array($daily) ? ($daily['reset_at'] ?? null) : null,
            ];
        }

        if (! $modelScoped) {
            foreach (array_slice($models, 0, 12) as $model) {
                $modelCooling = $this->modelCoolingUntil($provider->id, $model);
                $modelCap = ModelFabricPresetRules::modelDailyCap((string) $provider->preset, $model);
                $usedToday = $modelUsed[$provider->id.'|'.$model]['daily'] ?? 0;
                $modelCapActive = $modelCap !== null && $modelCap > 0 && $usedToday * 4 >= $modelCap * 3;
                if ($modelCooling === null && ! $modelCapActive) {
                    continue;
                }
                $forecast = ModelFabricQuotaRadar::forecast(
                    null,
                    null,
                    modelCap: $modelCapActive ? $modelCap : null,
                    modelUsed: $modelCapActive ? $usedToday : 0,
                );
                $observations[] = [
                    'pressure_status' => $forecast['status'],
                    'near_limit' => $forecast['near_limit'],
                    'request_headroom' => $forecast['request_headroom'],
                    'pressure_reasons' => $forecast['reasons'],
                    'cooling_until' => $modelCooling !== null ? date('c', $modelCooling) : null,
                    'cooldown_scope' => $modelCooling !== null ? 'model' : null,
                    'rate_limit_source' => $rateLimitSource,
                    'model' => $model,
                    'scope' => 'model',
                    'requests_remaining' => null,
                    'tokens_remaining' => null,
                    'observed_at' => null,
                    'daily_remaining' => $modelCapActive ? max(0, $modelCap - $usedToday) : null,
                    'daily_limit' => $modelCapActive ? $modelCap : null,
                    'daily_reset_at' => null,
                ];
            }
        }

        return $observations;
    }

    private function nearLimit(string $providerId, string $model, bool $modelScoped, int $expectedTokens = 2048): bool
    {
        $daily = $modelScoped ? Cache::get($this->dailyRateKey($providerId, $model)) : null;
        $seen = Cache::get($this->rateKey($providerId, $model, $modelScoped));

        return ModelFabricQuotaRadar::forecast(
            is_array($seen) ? $seen : null,
            is_array($daily) ? $daily : null,
            expectedTokens: $expectedTokens,
        )['near_limit'];
    }

    /** @param array{requests_remaining: ?int, tokens_remaining: ?int, retry_after: ?int, daily_requests_limit?: int, daily_reset_seconds?: int, rate_limit_source?: string}|null $rate */
    private function penalize(AiProvider $provider, string $model, string $code, ?array $rate = null): void
    {
        // Evict deprecated/missing upstream models for 6h without cooling sibling models.
        if ($code === 'model_not_found') {
            Cache::put(
                $this->modelCooldownKey($provider->id, $model),
                now()->getTimestamp() + self::DEAD_MODEL_COOLDOWN,
                self::DEAD_MODEL_COOLDOWN,
            );

            return;
        }
        $retryAfter = $rate['retry_after'] ?? null;
        if ($code === 'rate_limited' && $provider->preset === 'openrouter') {
            // Soft ranking only, after the mandatory provider cooldown expires.
            $ttl = max(5, $retryAfter ?? self::RATE_LIMIT_COOLDOWN) + 7200;
            Cache::put(OpenRouterThrottle::key($provider->id, $model), true, $ttl);
            $source = OpenRouterThrottle::allowlistedSource($rate['rate_limit_source'] ?? null) ?? OpenRouterThrottle::SOURCE_UNKNOWN;
            Cache::put(OpenRouterThrottle::sourceKey($provider->id), $source, $ttl);
        }
        if ($code === 'rate_limited' && $provider->preset === 'kilo-free') {
            // All anonymous Kilo requests share the same Elite egress-IP quota.
            $seconds = max(60, $retryAfter ?? 3600);
            Cache::put(self::KILO_COOLDOWN_KEY, true, $seconds);
        }
        // A verified Groq model's exhausted quota or a per-model-capped preset's 429
        // must not cool sibling healthy models on the same provider.
        $hasPerModelCap = $provider->preset !== 'gemini'
            && $provider->preset !== 'groq'
            && ModelFabricPresetRules::modelDailyCap((string) $provider->preset, $model) !== null;
        if ($code === 'rate_limited' && (($provider->preset === 'groq' && ($rate['requests_remaining'] ?? null) === 0) || $hasPerModelCap)) {
            $seconds = $retryAfter !== null ? max(5, $retryAfter) : self::RATE_LIMIT_COOLDOWN;
            Cache::put($this->modelCooldownKey($provider->id, $model), now()->getTimestamp() + $seconds, $seconds);

            return;
        }
        $seconds = match ($code) {
            'rate_limited' => $retryAfter !== null ? max(5, $retryAfter) : self::RATE_LIMIT_COOLDOWN,
            'auth_failed' => self::AUTH_COOLDOWN,
            'provider_unavailable', 'connection_failed', 'empty_response', 'incomplete_response', 'unexpected_status', 'response_too_large', 'malformed_tool_call' => $this->softFailure($provider->id),
            // Admission refusals (zero_spend_blocked, model_not_discovered, ...) are not provider faults.
            default => 0,
        };
        if ($code === 'auth_failed') {
            // A rejected key is not routed again until the owner re-tests the connection.
            $provider->health = 'auth_failed';
            $provider->last_error_code = 'auth_failed';
            $provider->save();
        }
        if ($seconds > 0) {
            // A late, shorter response must not erase a known provider reset.
            $key = 'modelfabric:cooldown:'.$provider->id;
            Cache::lock($key.':write', 5)->block(2, static function () use ($provider, $seconds, $key): void {
                $now = now()->getTimestamp();
                $until = max(self::coolingUntil($provider->id) ?? 0, $now + $seconds);
                Cache::put($key, $until, $until - $now);
            });
            if (($code === 'rate_limited' && $retryAfter !== null && $retryAfter > 0) || $code === 'auth_failed') {
                CooldownProbeService::markAuthoritativeCooldown($provider->id, $seconds);
            }
            $organizationId = $provider->getAttribute('organization_id');
            if (is_string($organizationId) && $organizationId !== '') {
                $this->degradationStatus($organizationId);
            }
        }
    }

    private function rateKey(string $providerId, string $model, bool $modelScoped): string
    {
        return 'modelfabric:rate:'.($modelScoped ? hash('sha256', $providerId.'|'.$model) : $providerId);
    }

    private function dailyRateKey(string $providerId, string $model): string
    {
        return 'modelfabric:daily-rate:'.hash('sha256', $providerId.'|'.$model);
    }

    private function dailyQuotaExhausted(string $providerId, string $model, bool $modelScoped): bool
    {
        $daily = $modelScoped ? Cache::get($this->dailyRateKey($providerId, $model)) : null;

        return is_array($daily) && ($daily['remaining'] ?? null) === 0;
    }

    private function modelCooldownKey(string $providerId, string $model): string
    {
        return 'modelfabric:model-cooldown:'.hash('sha256', $providerId.'|'.$model);
    }

    private function modelCoolingUntil(string $providerId, string $model): ?int
    {
        $until = Cache::get($this->modelCooldownKey($providerId, $model));

        return is_int($until) && $until > now()->getTimestamp() ? $until : null;
    }

    private function softFailure(string $providerId): int
    {
        $failures = (int) Cache::get($this->failKey($providerId), 0) + 1;
        Cache::put($this->failKey($providerId), $failures, 900);

        return $failures >= self::CIRCUIT_THRESHOLD ? self::CIRCUIT_COOLDOWN : self::SOFT_FAIL_COOLDOWN;
    }

    /**
     * @return array{provider: ?AiProvider, attempt: ?AiModelRequest, error: ?string}
     */
    private function reserveAttempt(string $organizationId, string $providerId, string $model, string $capability, bool $privateSource, bool $strictFreeCloud, bool $publicPromptsConfirmed, bool $verifiedPublicCloudOnly): array
    {
        return DB::transaction(function () use ($organizationId, $providerId, $model, $capability, $privateSource, $strictFreeCloud, $publicPromptsConfirmed, $verifiedPublicCloudOnly): array {
            $deny = static fn (string $code): array => ['provider' => null, 'attempt' => null, 'error' => $code];
            $provider = AiProvider::query()->where('organization_id', $organizationId)->whereKey($providerId)->lockForUpdate()->first();
            if ($provider === null) {
                return $deny('provider_unavailable');
            }

            if ($provider->preset === 'kilo-free') {
                // Serialize all Kilo reservations across organizations on the production PostgreSQL database.
                $driver = DB::connection()->getDriverName();
                if ($driver === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(1263356999)');
                } elseif ($driver !== 'sqlite') {
                    return $deny('shared_quota_unavailable');
                }
                if (Cache::has(self::KILO_COOLDOWN_KEY) || self::kiloHourlyUsage() >= self::KILO_HOURLY_CAP) {
                    return $deny('keyless_hourly_quota_exhausted');
                }
            }

            // Re-evaluate the current plan under the reservation lock. Never
            // reserve a previously admitted but now revoked or expired route.
            $current = null;
            foreach ($this->router->plan($organizationId, $capability, $privateSource, $strictFreeCloud, $publicPromptsConfirmed, $verifiedPublicCloudOnly)['routes'] as $candidate) {
                if ($candidate['provider_id'] === $providerId && $candidate['model'] === $model) {
                    $current = $candidate;
                    break;
                }
            }
            if ($current === null) {
                return $deny(ModelFabricRouter::NO_ROUTE);
            }
            if (self::coolingUntil($providerId) !== null || $this->modelCoolingUntil($providerId, $model) !== null) {
                return $deny('all_routes_cooling_down');
            }

            if ($this->dailyQuotaExhausted($providerId, $model, $provider->preset === 'groq')) {
                return $deny('provider_daily_quota_exhausted');
            }

            $today = AiModelRequest::query()
                ->where('organization_id', $organizationId)
                ->where('ai_provider_id', $providerId)
                ->where('created_at', '>=', now()->utc()->startOfDay());
            $usage = ModelFabricOwnerQuota::usage($organizationId, $providerId);
            $exhausted = ModelFabricOwnerQuota::pressure($provider, $usage[$providerId] ?? null)['exhausted'];
            if ($exhausted !== null) {
                return $deny($exhausted);
            }
            // Atomic per-model daily cap check under lockForUpdate() prevents concurrent workers
            // from overshooting a tight per-model free allowance (e.g. SambaNova 18/20 RPD).
            $modelDailyCap = ModelFabricPresetRules::modelDailyCap((string) $provider->preset, $model);
            if ($modelDailyCap !== null && $modelDailyCap > 0) {
                if ((clone $today)->where('model_id', $model)->count() >= $modelDailyCap) {
                    return $deny('model_daily_cap_reached');
                }
            }
            if (($current['cost_class'] ?? 'free') === 'credit-limited') {
                $cap = $this->sharedCreditCap($organizationId, $providerId, (int) ($current['credit_daily_cap'] ?? 0));
                if ($cap <= 0 || (clone $today)->count() >= $cap) {
                    return $deny('credit_cap_reached');
                }
            }

            // Metadata only. Failed or interrupted reservations count against
            // the cap; never release an ambiguous upstream attempt automatically.
            $attempt = AiModelRequest::query()->create([
                'organization_id' => $organizationId,
                'ai_provider_id' => $providerId,
                'model_id' => $model,
                'outcome' => 'failed',
                'error_code' => 'attempt_reserved',
                'latency_ms' => 0,
            ]);

            if ($provider->preset === 'kilo-free') {
                // Keep the shared IP budget independent of provider or tenant deletion.
                // Both rows commit under the same PostgreSQL advisory lock.
                DB::table('ai_shared_quota_reservations')->insert([
                    'id' => $attempt->id,
                    'scope' => 'kilo-free',
                    'created_at' => now(),
                ]);
                DB::table('ai_shared_quota_reservations')->where('scope', 'kilo-free')
                    ->where('created_at', '<', now()->subHours(2))->delete();
            }

            return ['provider' => $provider, 'attempt' => $attempt, 'error' => null];
        });
    }

    private function sharedCreditCap(string $organizationId, string $providerId, int $routeCap): int
    {
        if ($routeCap <= 0) {
            return 0;
        }

        $cap = $routeCap;
        foreach (AiModelEvidence::query()->where('organization_id', $organizationId)
            ->where('ai_provider_id', $providerId)->where('cost_class', 'credit-limited')
            ->whereNull('revoked_at')->where('expires_at', '>', now())->get() as $proof) {
            if ($proof->credit_hard_cap_attested_at === null || $proof->credit_daily_cap === null || $proof->credit_daily_cap <= 0) {
                return 0;
            }
            $cap = min($cap, $proof->credit_daily_cap);
        }

        return $cap;
    }

    /** @return array{used: int, limit: int, cooling: bool} */
    public static function kiloQuotaSnapshot(): array
    {
        return [
            'used' => self::kiloHourlyUsage(),
            'limit' => self::KILO_HOURLY_CAP,
            'cooling' => Cache::has(self::KILO_COOLDOWN_KEY),
        ];
    }

    private static function kiloHourlyUsage(): int
    {
        $since = now()->subHour();
        $ledger = DB::table('ai_shared_quota_reservations')->where('scope', 'kilo-free');
        // Count any pre-ledger history once, without double-counting new reservations.
        $legacy = AiModelRequest::query()
            ->whereIn('ai_provider_id', AiProvider::query()->select('id')->where('preset', 'kilo-free'))
            ->whereNotIn('id', (clone $ledger)->select('id'))
            ->where('created_at', '>=', $since)
            ->count();

        return $legacy + (clone $ledger)->where('created_at', '>=', $since)->count();
    }

    private function failKey(string $providerId): string
    {
        return 'modelfabric:fail:'.$providerId;
    }

    /** @return array{ok: bool, content: ?string, error_code: ?string, provider: ?string, model: ?string, attempts: int, profile: string, retry_after_seconds?: int} */
    private function fail(string $code, int $attempts, string $profile, ?int $retryAfterSeconds = null): array
    {
        return [
            'ok' => false,
            'content' => null,
            'error_code' => $code,
            'provider' => null,
            'model' => null,
            'attempts' => $attempts,
            'profile' => $profile,
            ...($retryAfterSeconds === null ? [] : ['retry_after_seconds' => $retryAfterSeconds]),
        ];
    }
}
