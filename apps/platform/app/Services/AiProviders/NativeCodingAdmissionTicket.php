<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelToken;
use App\Models\AiProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Read-only upstream verification followed by a short-lived single-use dispatch ticket.
 * Tickets bind the authenticated token, request digest and one exact provider/model.
 * No prompts, provider secrets or raw provider response are stored.
 */
final class NativeCodingAdmissionTicket
{
    private const TTL = 25;

    private const MAX_CANDIDATES = 3;

    public function __construct(
        private readonly ModelFabricRouter $router,
        private readonly ProviderManager $manager,
        private readonly NativeOpenRouterAdmission $admission,
        private readonly ModelFabricGateway $gateway,
    ) {}

    /** @return array<string, mixed>|null */
    public function issue(AiModelToken $token, string $digest): ?array
    {
        if (! $token->private_source || ! $token->isUsable() || preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1) {
            return null;
        }
        $routes = $this->router->plan($token->organization_id, 'code', true, true)['routes'];
        $normal = [];
        $near = [];
        foreach ($routes as $route) {
            $provider = AiProvider::query()->where('organization_id', $token->organization_id)->whereKey($route['provider_id'])->first();
            if ($provider === null || $provider->preset !== 'openrouter'
                || ($route['cost_class'] ?? null) !== 'free'
                || ! $this->gateway->nativePreflightAllowed($provider, (string) $route['model'])) {
                continue;
            }
            $model = (string) $route['model'];
            if ($this->gateway->nativeQuotaNear($provider, $model)) {
                $near[] = [$provider, $model];
            } else {
                $normal[] = [$provider, $model];
            }
        }
        // Choose the next eligible route BEFORE issuing a request-bound ticket.
        // Never replay source after a dispatched or uncertain private request.
        foreach (array_slice([...$normal, ...$near], 0, self::MAX_CANDIDATES) as [$provider, $model]) {
            $remaining = $this->admission->remainingRequests($provider->base_url, $provider->api_key, $this->manager->approvedHosts(), $model);
            // A positive remainingRequests is returned ONLY after the fixed
            // authenticated OpenRouter account/no-usage/quota checks AND exact
            // all-zero-priced :free catalog match pass. Re-read consent after
            // the network proof and recheck the local cap before issuing.
            $fresh = $token->fresh();
            if ($remaining <= 0 || $fresh === null || ! $fresh->isUsable()
                || ! $fresh->private_source || $fresh->organization_id !== $token->organization_id
                || ! $this->gateway->nativePreflightAllowed($provider, $model)) {
                continue;
            }
            $ticket = Str::random(64);
            $issued = (int) floor(microtime(true) * 1000);
            // A successful cache write binds the token, organization, exact
            // request and one native route. Never attest an unstored ticket.
            if (! Cache::add($this->key($ticket), [
                'token_id' => $fresh->id,
                'organization_id' => $fresh->organization_id,
                'digest' => $digest,
                'provider_id' => $provider->id,
                'model' => $model,
                'expires_at' => $issued + self::TTL * 1000,
            ], self::TTL)) {
                return null;
            }

            return [
                'source' => 'kmj_native_provider_admission',
                // These are the server's positive, request-time admission
                // facts, not assertions derived from catalog counts or a
                // caller's ticket. The consumed nativeRoute selects only
                // this provider/model and the strict adapter disables paid
                // fallback. Dispatch must still reverify price/quota/consent.
                'route_model' => 'modelfabric-auto',
                'route_kind' => 'verified-free-cloud',
                'account_no_charge_verified' => true,
                'exact_route_binding_verified' => true,
                'no_paid_fallback' => true,
                'private_source_approved' => true,
                'input_price_usd_per_token' => 0,
                'output_price_usd_per_token' => 0,
                'request_digest' => $digest,
                'ticket' => $ticket,
                'requests_remaining' => $remaining,
                'issued_at_ms' => $issued,
                'expires_at_ms' => $issued + self::TTL * 1000,
            ];
        }

        return null;
    }

    /** @return array{provider_id: string, model: string}|null */
    public function consume(AiModelToken $token, string $ticket, string $digest): ?array
    {
        if (preg_match('/\A[A-Za-z0-9]{64}\z/', $ticket) !== 1 || preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1) {
            return null;
        }
        $key = $this->key($ticket);

        return Cache::lock($key.':lock', 10)->get(function () use ($key, $token, $digest): ?array {
            $entry = Cache::get($key);
            $fresh = $token->fresh();
            if (! is_array($entry) || ($entry['token_id'] ?? null) !== $token->id
                || ($entry['organization_id'] ?? null) !== $token->organization_id
                || ! is_string($entry['digest'] ?? null) || ! hash_equals($entry['digest'], $digest)
                || ! is_int($entry['expires_at'] ?? null) || $entry['expires_at'] <= (int) floor(microtime(true) * 1000)
                || ! is_string($entry['provider_id'] ?? null) || ! is_string($entry['model'] ?? null)
                // Middleware's token object can be stale if an owner revoked
                // the token during the upstream read-only ticket preflight.
                // Re-read the exact token row within the consume lock.
                || $fresh === null || ! $fresh->isUsable() || ! $fresh->private_source
                || $fresh->organization_id !== $token->organization_id) {
                return null;
            }
            // A failed removal must never admit a replayable ticket. The
            // cache backend must confirm consumption before dispatch.
            if (! Cache::forget($key)) {
                return null;
            }

            return ['provider_id' => $entry['provider_id'], 'model' => $entry['model']];
        }) ?: null;
    }

    private function key(string $ticket): string
    {
        return 'modelfabric:native-ticket:'.hash('sha256', $ticket);
    }
}
