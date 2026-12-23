<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Read-only probe of an OpenAI-compatible API: GET {base}/models. OpenRouter alone
 * adds its documented max_price=0 catalog filter (admission still checks :free).
 * It never sends a prompt,
 * so a connection test cannot consume tokens or money. The key is sent only as a bearer
 * header to the pinned, validated address and is never placed in any result or error.
 */
final class OpenAiCompatibleAdapter
{
    private const KILO_BASE = 'https://ai-gateway.kilo.ai/api/v1';

    private const MAX_MODELS = 200;

    public static function kiloPublicModel(string $model): bool
    {
        $id = strtolower($model);

        return (str_ends_with($model, ':free') || $model === 'reflection/beam-free')
            && ! str_starts_with($id, 'nvidia/') && ! str_contains($id, 'nemotron')
            && ! str_starts_with($id, 'kilo-auto/');
    }

    /** @param array<string, mixed> $entry */
    private static function kiloCatalogFree(array $entry, string $id): bool
    {
        if (! self::kiloPublicModel($id) || ($entry['isFree'] ?? false) !== true
            || ! is_array($entry['pricing'] ?? null)
            || ! in_array('text', (array) ($entry['architecture']['input_modalities'] ?? []), true)
            || ! in_array('text', (array) ($entry['architecture']['output_modalities'] ?? []), true)) {
            return false;
        }
        $pricing = $entry['pricing'];
        if (! isset($pricing['prompt'], $pricing['completion'])) {
            return false;
        }
        foreach ($pricing as $price) {
            if (! self::exactCatalogZero($price)) {
                return false;
            }
        }
        $description = strtolower((string) ($entry['description'] ?? ''));
        $providers = array_map('strtolower', array_filter((array) ($entry['inference_provider_ids'] ?? []), 'is_string'));

        return ! str_contains($description, 'not suitable for production')
            && ! str_contains($description, 'trial use only')
            && ! in_array('nvidia', $providers, true);
    }

    /**
     * Never round a nonzero decimal price down to zero. JSON floating-point
     * values have already lost their original representation; reject them
     * rather than treating an underflowed numeric value as pricing evidence.
     */
    private static function exactCatalogZero(mixed $price): bool
    {
        return $price === 0
            || (is_string($price) && preg_match('/\A[+-]?(?:0+(?:\.0*)?|\.0+)(?:[eE][+-]?[0-9]+)?\z/', $price) === 1);
    }

    private const MAX_BODY = 2_000_000;

    private const MAX_COMPLETION_TOKENS = 1024;

    private const MAX_CODING_TOKENS = 4096;

    private const MAX_CODING_CHARS = 32768;

    public function __construct(private readonly EndpointGuard $guard) {}

    /**
     * @param  list<string>  $approvedHosts
     * @return array{health: string, models: list<string>, rate_limit: array<string, mixed>, error_code: ?string, retry_after: ?int}
     */
    public function probe(string $baseUrl, string $apiKey, array $approvedHosts): array
    {
        try {
            $target = $this->guard->validate($baseUrl, $approvedHosts);
        } catch (InvalidArgumentException $exception) {
            return $this->result('blocked', [], [], $exception->getMessage());
        }

        if (! defined('CURLOPT_RESOLVE')) {
            // Without cURL the connection cannot be pinned to the validated address.
            return $this->result('blocked', [], [], 'pinning_unavailable');
        }

        // OpenRouter's documented server-side filter reduces the catalog sent
        // to this fixed 2 MB / 200-ID reader. A zero prompt-price result is NOT
        // authorization for inference: only the existing :free rule admits it.
        $keyless = $target['base'] === self::KILO_BASE && $apiKey === '';
        $catalogUrl = $target['base'].'/models';
        if ($target['host'] === 'openrouter.ai') {
            $catalogUrl .= '?max_price=0';
        }
        // GitHub Models lists its catalog at a sibling path and returns a bare JSON list.
        $github = $target['host'] === 'models.github.ai';
        if ($github) {
            $catalogUrl = 'https://models.github.ai/catalog/models';
        }

        try {
            $request = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$target['host'].':443:'.$target['ip']]],
            ]);
            if (! $keyless) {
                $request->withToken($apiKey);
            }
            $response = $request->acceptJson()->withHeaders($github ? ['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'] : [])->timeout(10)->connectTimeout(5)->get($catalogUrl);
        } catch (ConnectionException) {
            return $this->result('unreachable', [], [], 'connection_failed');
        }

        $rate = $this->rateLimit($response->headers());
        $status = $response->status();
        if ($status === 401 || $status === 403) {
            return $this->result('auth_failed', [], $rate, 'auth_failed');
        }
        if ($status === 429) {
            return $this->result('rate_limited', [], $rate, 'rate_limited', $this->responseRetryAfter($response, $target['host']));
        }
        if ($status >= 300) {
            return $this->result('unreachable', [], $rate, $status >= 500 ? 'provider_unavailable' : 'unexpected_status');
        }
        if (strlen($response->body()) > self::MAX_BODY) {
            return $this->result('unreachable', [], $rate, 'response_too_large');
        }

        $data = $github ? $response->json() : $response->json('data');
        if (! is_array($data) || ! array_is_list($data)) {
            // An HTTP 200 with an error payload is not a successful catalog.
            return $this->result('unreachable', [], $rate, $github ? $this->githubShapeCode($response->header('Content-Type'), $data, strlen($response->body())) : 'invalid_catalog');
        }

        // Some catalogs list paid models before free variants. Scan the
        // already size-limited response before applying the 200-ID cache cap.
        // Only OpenRouter suffix variants get priority. Other providers keep
        // the prior first-200 order; inference still requires FreePolicy.
        $free = [];
        $other = [];
        $seenKeyless = [];
        foreach ($data as $entry) {
            $id = is_array($entry) ? ($entry['id'] ?? null) : null;
            if (! is_string($id) || preg_match('/\A[A-Za-z0-9._:\/-]{1,128}\z/', $id) !== 1) {
                continue;
            }
            if ($keyless) {
                // Conflicting duplicate catalog entries are not proof of a
                // free route, regardless of which entry appears first.
                if (isset($seenKeyless[$id])) {
                    unset($free[$id]);

                    continue;
                }
                $seenKeyless[$id] = true;
                if (! self::kiloCatalogFree($entry, $id)) {
                    continue;
                }
            }
            if ($keyless || ($target['host'] === 'openrouter.ai' && str_ends_with($id, ':free'))) {
                $free[$id] = true;
            } else {
                $other[$id] = true;
            }
        }
        $models = array_slice(array_merge(array_keys($free), array_keys($other)), 0, self::MAX_MODELS);
        sort($models);

        return $this->result('ok', $models, $rate, null);
    }

    /**
     * One bounded, non-streaming chat completion. The CALLER must have passed the zero-spend
     * admission guard first. The key goes only to the pinned, validated address; the result
     * carries a content string or a short error code, never raw provider output.
     *
     * @param  list<string>  $approvedHosts
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>|null  $structuredSchema
     * @param  (\Closure(): bool)|null  $dispatchAllowed
     * @return array{ok: bool, content: ?string, error_code: ?string, rate?: array{requests_remaining: ?int, tokens_remaining: ?int, retry_after: ?int, daily_requests_limit?: int, daily_reset_seconds?: int, rate_limit_source?: string}}
     */
    public function complete(string $baseUrl, string $apiKey, array $approvedHosts, string $model, array $messages, ?int $strictCodingTokens = null, bool $privateData = false, ?array $structuredSchema = null, ?\Closure $dispatchAllowed = null): array
    {
        if ($strictCodingTokens !== null && ($strictCodingTokens < 1 || $strictCodingTokens > self::MAX_CODING_TOKENS)) {
            return ['ok' => false, 'content' => null, 'error_code' => 'invalid_output_limit'];
        }
        try {
            $target = $this->guard->validate($baseUrl, $approvedHosts);
        } catch (InvalidArgumentException $exception) {
            return ['ok' => false, 'content' => null, 'error_code' => $exception->getMessage()];
        }
        if (! defined('CURLOPT_RESOLVE')) {
            return ['ok' => false, 'content' => null, 'error_code' => 'pinning_unavailable'];
        }

        if ($structuredSchema !== null) {
            $encoded = json_encode($structuredSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($strictCodingTokens !== null || $target['base'] !== 'https://openrouter.ai/api/v1'
                || ($structuredSchema['type'] ?? null) !== 'object'
                || ! is_string($encoded) || strlen($encoded) > 16000
                || ! (new NativeOpenRouterAdmission($this->guard))->verify($target['base'], $apiKey, $approvedHosts, $model)) {
                return ['ok' => false, 'content' => null, 'error_code' => 'structured_route_unverified'];
            }
        }
        $keyless = $target['base'] === self::KILO_BASE && $apiKey === '';
        if ($keyless && ($strictCodingTokens !== null || ! self::kiloPublicModel($model))) {
            return ['ok' => false, 'content' => null, 'error_code' => 'zero_spend_blocked'];
        }

        $body = [
            'model' => $model,
            'messages' => $messages,
            'max_tokens' => $strictCodingTokens ?? self::MAX_COMPLETION_TOKENS,
            'stream' => false,
        ];
        // For ALL OpenRouter requests, not only private-source coding, constrain the
        // upstream provider selector to zero-priced inference. A stale :free listing
        // or provider price change must fail closed instead of spending credits.
        if ($target['host'] === 'openrouter.ai') {
            $body['provider'] = [
                'allow_fallbacks' => false,
                'max_price' => ['prompt' => 0, 'completion' => 0, 'request' => 0, 'image' => 0],
            ];
        }
        // A tenant's consented private correspondence needs the same endpoint-level
        // retention and training restrictions as code, even without the native
        // coding ticket. Otherwise a free OpenRouter model could route a private
        // email to a backend that retains or trains on the prompt.
        if ($privateData && $target['host'] === 'openrouter.ai') {
            $body['provider']['data_collection'] = 'deny';
            $body['provider']['zdr'] = true;
        }
        if ($structuredSchema !== null) {
            $body['max_tokens'] = 4096;
            $body['temperature'] = 0.3;
            $body['usage'] = ['include' => true];
            $body['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'kmj_structured_product_draft',
                    'strict' => true,
                    'schema' => $structuredSchema,
                ],
            ];
            $body['provider'] = [
                'allow_fallbacks' => false,
                'require_parameters' => true,
                'data_collection' => 'deny',
                'zdr' => true,
                'max_price' => ['prompt' => 0, 'completion' => 0, 'request' => 0, 'image' => 0],
            ];
        }
        if ($strictCodingTokens !== null) {
            // Independently verify this exact account and model before sending source.
            // Do not route unsupported providers through the general chat path.
            if ($target['base'] === 'https://openrouter.ai/api/v1') {
                if (! (new NativeOpenRouterAdmission($this->guard))->verify($target['base'], $apiKey, $approvedHosts, $model)) {
                    return ['ok' => false, 'content' => null, 'error_code' => 'native_account_unverified'];
                }
                $body['provider'] = [
                    'allow_fallbacks' => false,
                    'require_parameters' => true,
                    'data_collection' => 'deny',
                    'zdr' => true,
                    'max_price' => ['prompt' => 0, 'completion' => 0, 'request' => 0, 'image' => 0],
                ];
                // Request exact usage accounting inline to avoid a later network
                // receipt lookup when the provider supports usage.cost. An absent
                // or unverifiable receipt still fails closed after completion.
                $body['usage'] = ['include' => true];
            } elseif ($target['base'] === 'https://api.groq.com/openai/v1'
                && Config::get('ai_providers.native_coding_attested_groq_enabled') === true) {
                if (! (new NativeGroqAdmission($this->guard))->verify($target['base'], $apiKey, $approvedHosts, $model)) {
                    return ['ok' => false, 'content' => null, 'error_code' => 'native_account_unverified'];
                }
            } else {
                return ['ok' => false, 'content' => null, 'error_code' => 'native_account_unverified'];
            }
        }

        try {
            $request = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$target['host'].':443:'.$target['ip']]],
            ]);
            if (! $keyless) {
                $request->withToken($apiKey);
            }
            // Re-read device consent after price/quota admission, directly before upstream I/O.
            if ($dispatchAllowed !== null && $dispatchAllowed() !== true) {
                return ['ok' => false, 'content' => null, 'error_code' => 'native_device_consent_invalid'];
            }
            $response = $request->acceptJson()->timeout(45)->connectTimeout(5)->post($target['base'].'/chat/completions', $body);
        } catch (ConnectionException) {
            return ['ok' => false, 'content' => null, 'error_code' => 'connection_failed'];
        }

        $limit = $this->rateLimit($response->headers());
        $rate = [
            'requests_remaining' => $limit['requests_remaining'] ?? null,
            'tokens_remaining' => $limit['tokens_remaining'] ?? null,
            'retry_after' => $this->responseRetryAfter($response, $target['host']),
        ];
        // Only Groq's documented request headers are known to describe its daily window.
        if ($target['host'] === 'api.groq.com') {
            $total = $response->header('x-ratelimit-limit-requests');
            $reset = $this->dailyResetSeconds($response->header('x-ratelimit-reset-requests'));
            if (preg_match('/\\A[1-9]\\d{0,8}\\z/', $total) === 1
                && $reset !== null && is_int($rate['requests_remaining']) && $rate['requests_remaining'] <= (int) $total) {
                $rate['daily_requests_limit'] = (int) $total;
                $rate['daily_reset_seconds'] = $reset;
            }
        }
        $status = $response->status();
        if ($target['host'] === 'openrouter.ai' && $status === 429) {
            $limitSource = strlen($response->body()) <= self::MAX_BODY
                ? $response->json('error.metadata.limit_source')
                : null;
            $rate['rate_limit_source'] = OpenRouterThrottle::classifyLimitSource($limitSource);
        }
        $fail = static fn (string $code): array => ['ok' => false, 'content' => null, 'error_code' => $code, 'rate' => $rate];
        if ($status === 401 || $status === 403) {
            return $fail('auth_failed');
        }
        if ($status === 429) {
            return $fail('rate_limited');
        }
        if ($structuredSchema !== null && in_array($status, [400, 404, 422], true)) {
            return $fail('FREE_CLOUD_NO_COMPATIBLE_ENDPOINT');
        }
        if ($structuredSchema !== null && $status === 402) {
            return $fail('FREE_CLOUD_QUOTA_UNAVAILABLE');
        }
        if ($status >= 300) {
            return $fail($status >= 500 ? 'provider_unavailable' : 'unexpected_status');
        }
        if (strlen($response->body()) > self::MAX_BODY) {
            return $fail('response_too_large');
        }
        $content = $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            return $fail('empty_response');
        }

        if ($strictCodingTokens !== null) {
            // A coding patch must not be silently clipped or marked complete after an interrupted reply.
            if ($response->json('choices.0.finish_reason') !== 'stop' || mb_strlen($content) > self::MAX_CODING_CHARS || str_contains($content, "\0")) {
                return $fail('incomplete_coding_output');
            }
            // Catalog pricing and account quota are PRE-dispatch facts, not a
            // receipt for this completion. Never mark a source-code patch
            // successful without provider-reported exact zero charged cost.
            // Use the existing bounded, pinned OpenRouter receipt verifier;
            // it cannot start a second inference request or paid fallback.
            if ($dispatchAllowed !== null && $dispatchAllowed() !== true) {
                return $fail('native_device_consent_invalid');
            }
            if ($target['base'] === 'https://openrouter.ai/api/v1') {
                $receiptError = $this->structuredZeroReceipt($response, $target['base'], $target['host'], $target['ip'], $apiKey);
                if ($receiptError !== null) {
                    return $fail($receiptError);
                }
            } elseif ($target['base'] === 'https://api.groq.com/openai/v1'
                && Config::get('ai_providers.native_coding_attested_groq_enabled') === true) {
                $inlineCost = $response->json('usage.cost');
                if ($inlineCost !== null && ! self::exactCostZero($inlineCost)) {
                    return $fail(self::priceNumber($inlineCost) ? 'RESPONSE_COST_REPORTED_NONZERO' : 'RESPONSE_COST_NOT_VERIFIED_ZERO');
                }
            } else {
                return $fail('RESPONSE_COST_NOT_VERIFIED_ZERO');
            }

            return ['ok' => true, 'content' => $content, 'error_code' => null, 'rate' => $rate];
        }

        // Never turn a provider's explicit token-limit interruption into a successful
        // completed chat, and never silently truncate the answer returned to KMJ clients.
        // Some OpenAI-compatible providers omit finish_reason on older API versions;
        // reject any explicitly non-final reason while preserving those integrations.
        $finishReason = $response->json('choices.0.finish_reason');
        if (($finishReason !== null && $finishReason !== 'stop') || str_contains($content, "\0")) {
            return $fail('incomplete_response');
        }
        if (mb_strlen($content) > 8000) {
            return $fail('response_too_large');
        }
        if ($structuredSchema !== null) {
            if ($finishReason !== 'stop') {
                return $fail('CLOUD_DRAFT_INCOMPLETE');
            }
            $receiptError = $this->structuredZeroReceipt($response, $target['base'], $target['host'], $target['ip'], $apiKey);
            if ($receiptError !== null) {
                return $fail($receiptError);
            }
            try {
                $decoded = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return $fail('CLOUD_DRAFT_INVALID');
            }
            if (! is_array($decoded) || array_is_list($decoded)) {
                return $fail('CLOUD_DRAFT_INVALID');
            }
        }

        return ['ok' => true, 'content' => $content, 'error_code' => null, 'rate' => $rate];
    }

    /** Single pinned read-only billing witness, never a second inference. */
    private function structuredZeroReceipt(
        Response $response,
        string $base,
        string $host,
        string $ip,
        string $apiKey,
    ): ?string {
        $inline = $response->json('usage.cost');
        if ($inline !== null) {
            return self::exactCostZero($inline)
                ? null : (self::priceNumber($inline) ? 'RESPONSE_COST_REPORTED_NONZERO' : 'RESPONSE_COST_NOT_VERIFIED_ZERO');
        }

        $id = $response->json('id');
        if (! is_string($id) || preg_match('/\Agen-[A-Za-z0-9_-]{8,120}\z/', $id) !== 1) {
            return 'RESPONSE_COST_NOT_VERIFIED_ZERO';
        }
        try {
            $receipt = Http::withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$host.':443:'.$ip]],
            ])->withToken($apiKey)->acceptJson()->timeout(10)->connectTimeout(5)
                ->get($base.'/generation', ['id' => $id]);
        } catch (ConnectionException) {
            return 'RESPONSE_COST_NOT_VERIFIED_ZERO';
        }
        if (! $receipt->successful() || strlen($receipt->body()) > 50000
            || $receipt->json('data.id') !== $id
            || $receipt->json('data.is_byok') !== false) {
            return 'RESPONSE_COST_NOT_VERIFIED_ZERO';
        }
        $cost = $receipt->json('data.total_cost');
        $usage = $receipt->json('data.usage');
        if (! self::priceNumber($cost) || ($usage !== null && ! self::priceNumber($usage))) {
            return 'RESPONSE_COST_NOT_VERIFIED_ZERO';
        }

        return self::exactCostZero($cost) && ($usage === null || self::exactCostZero($usage))
            ? null : 'RESPONSE_COST_REPORTED_NONZERO';
    }

    private static function priceNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value)
            || (is_string($value) && is_numeric($value));
    }

    private static function exactCostZero(mixed $value): bool
    {
        return $value === 0
            || (is_string($value)
                && preg_match('/\A[+-]?(?:0+(?:\.0*)?|\.0+)(?:[eE][+-]?[0-9]+)?\z/', $value) === 1);
    }

    /**
     * Only counts the provider actually reports are "verified"; everything else stays unknown.
     *
     * @param  array<string, array<int, string>>  $headers
     * @return array<string, mixed>
     */
    private function rateLimit(array $headers): array
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $number = static function (string $name) use ($headers): ?int {
            $value = $headers[$name][0] ?? null;

            return is_string($value) && preg_match('/\A\d{1,12}\z/', $value) === 1 ? (int) $value : null;
        };
        $requests = $number('x-ratelimit-remaining-requests');
        $tokens = $number('x-ratelimit-remaining-tokens');

        return [
            'status' => $requests !== null || $tokens !== null ? 'verified' : 'unknown',
            'requests_remaining' => $requests,
            'tokens_remaining' => $tokens,
        ];
    }

    /** Parse Groq's documented duration, e.g. 2m59.56s; reject ambiguous or excessive windows. */
    private function dailyResetSeconds(?string $value): ?int
    {
        if (! is_string($value) || preg_match('/\\A(?:(\\d{1,2})h)?(?:(\\d{1,2})m)?(?:(\\d{1,2}(?:\\.\\d{1,9})?)s)?\\z/', $value, $parts) !== 1 || $value === '') {
            return null;
        }
        $seconds = (int) ceil((int) ($parts[1] ?? 0) * 3600 + (int) ($parts[2] ?? 0) * 60 + (float) ($parts[3] ?? 0));

        return $seconds > 0 && $seconds <= 86400 ? $seconds : null;
    }

    private function responseRetryAfter(Response $response, string $host): ?int
    {
        $hint = $this->retryAfter($response->header('Retry-After'));
        if ($host !== 'openrouter.ai' || $response->status() !== 429) {
            return $hint;
        }

        return OpenRouterThrottle::delay(
            $hint,
            $response->header('X-RateLimit-Remaining'),
            $response->header('X-RateLimit-Reset'),
            now()->getTimestamp(),
        );
    }

    private function retryAfter(?string $value): ?int
    {
        if ($value === null || strlen($value) > 64) {
            return null;
        }
        $value = trim($value, " \t");
        if (preg_match('/\A\d{1,6}\z/', $value) === 1) {
            return max(1, (int) $value);
        }
        // IMF-fixdate only. Reject normalized invalid dates and relative expressions.
        if (strlen($value) !== 29 || str_contains($value, "\0")) {
            return null;
        }
        $utc = new \DateTimeZone('GMT');
        $date = \DateTimeImmutable::createFromFormat('!'.DATE_RFC7231, $value, $utc);
        if ($date === false || $date->format(DATE_RFC7231) !== $value) {
            return null;
        }
        $seconds = $date->getTimestamp() - now()->getTimestamp();

        return $seconds > 0 && $seconds <= 999999 ? $seconds : null;
    }

    /**
     * Shape-only diagnostic for a GitHub catalog that is not a JSON list: content type, JSON type and key
     * names (never values or body text), cut to the 48-character error-code column.
     */
    private function githubShapeCode(string $contentType, mixed $data, int $length): string
    {
        $type = strtolower(explode(';', $contentType)[0]);
        $shape = is_array($data)
            ? 'obj:'.implode(',', array_slice(array_map('strval', array_keys($data)), 0, 3))
            : 'txt:'.$length;

        return substr('invalid_catalog:'.(string) preg_replace('/[^a-z0-9:,_+.\/|-]/', '', strtolower($type.'|'.$shape)), 0, 48);
    }

    /**
     * @param  list<string>  $models
     * @param  array<string, mixed>  $rate
     * @return array{health: string, models: list<string>, rate_limit: array<string, mixed>, error_code: ?string, retry_after: ?int}
     */
    private function result(string $health, array $models, array $rate, ?string $code, ?int $retryAfter = null): array
    {
        return [
            'health' => $health,
            'models' => $models,
            'rate_limit' => $rate === [] ? ['status' => 'unknown', 'requests_remaining' => null, 'tokens_remaining' => null] : $rate,
            'error_code' => $code,
            'retry_after' => $retryAfter,
        ];
    }
}
