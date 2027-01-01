<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AiModelEvidence;
use App\Models\AiModelRequest;
use App\Models\AiModelRule;
use App\Models\AiModelToken;
use App\Models\AiProvider;
use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\AiProviders\CooldownProbeService;
use App\Services\AiProviders\ModelFabricAutoSelector;
use App\Services\AiProviders\ModelFabricGateway;
use App\Services\AiProviders\ModelFabricOwnerQuota;
use App\Services\AiProviders\ModelFabricPresetRules;
use App\Services\AiProviders\ModelFabricRouter;
use App\Services\AiProviders\ModelFabricRuleApplier;
use App\Services\AiProviders\ProviderManager;
use App\Services\AiProviders\ResolvesAiProviderScope;
use App\Services\PlatformOwnerAccess;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner console for the verified-zero cloud AI router (ADR-004). It records current price evidence
 * and shows exactly which routes qualify. It has no switch that allows paid or unknown-cost inference.
 */
final class ModelFabricController extends Controller
{
    private const MAX_EVIDENCE_DAYS = 30;

    private const MAX_BULK_MODELS = 50;

    public function __construct(
        private readonly PlatformOwnerAccess $access,
        private readonly ResolvesAiProviderScope $scope,
        private readonly ProviderManager $manager,
        private readonly ModelFabricRouter $router,
        private readonly ModelFabricRuleApplier $rules,
        private readonly ModelFabricGateway $gateway,
        private readonly ModelFabricPresetRules $presetRules,
        private readonly ModelFabricAutoSelector $selector,
    ) {}

    public function index(Request $request): Response
    {
        $scope = $this->owner($request, false);
        $orgId = $scope['organization_id'];

        $providers = AiProvider::query()->where('organization_id', $orgId)->orderBy('name')->get();
        $evidence = AiModelEvidence::query()->where('organization_id', $orgId)->orderBy('model_id')->get();
        $quotaUsage = ModelFabricOwnerQuota::usage($orgId);

        // Count catalog candidates only. No account probe or inference on page load.
        $nativeIds = $providers->whereIn('preset', ['openrouter', 'groq'])->pluck('id')->all();
        $candidates = $nativeIds === [] ? [] : $this->router->plan($orgId, 'code', true, true, false)['routes'];

        return Inertia::render('operator-modelfabric', [
            'nativeCount' => count(array_filter($candidates, static fn (array $route): bool => in_array($route['provider_id'], $nativeIds, true))),
            'status' => session('status'),
            'canManage' => $scope['can_manage'],
            'maxEvidenceDays' => self::MAX_EVIDENCE_DAYS,
            'initialTab' => match (true) {
                $request->query('tab') === 'tokens' => 'tokens',
                $request->query('tab') === 'providers', (bool) session('modelfabric_provider_tab') => 'providers',
                default => 'start',
            },
            'providerPresets' => collect($this->manager->presets())
                ->reject(fn (array $preset): bool => $preset['retired'] ?? false)
                ->map(fn (array $preset, string $key): array => [
                    'key' => $key,
                    'label' => $preset['label'],
                    'free_tier' => $preset['free_tier'],
                    'custom' => $preset['base_url'] === null,
                ])->values(),
            'providers' => $providers->map(function (AiProvider $provider) use ($quotaUsage): array {
                $presented = $this->manager->present($provider);
                $presented['discovered_models'] = array_slice($provider->models_cache ?? [], 0, 200);
                $presented['priority'] = (int) $provider->priority;
                $presented['daily_request_cap'] = $provider->daily_request_cap === null ? null : (int) $provider->daily_request_cap;
                $presented['hourly_request_cap'] = $provider->hourly_request_cap;
                $presented['monthly_request_cap'] = $provider->monthly_request_cap;
                $pressure = ModelFabricOwnerQuota::pressure($provider, $quotaUsage[$provider->id] ?? null);
                $presented['owner_pressure'] = $pressure['exhausted'] ?? ($pressure['near'] ? 'near' : 'normal');
                $presented['used_hourly'] = $quotaUsage[$provider->id]['hourly'] ?? 0;
                $presented['used_today'] = $quotaUsage[$provider->id]['daily'] ?? 0;
                $presented['used_monthly'] = $quotaUsage[$provider->id]['monthly'] ?? 0;
                $presented['quota_observations'] = $this->gateway->quotaObservations($provider, $presented['models']);
                if ($provider->preset === 'kilo-free') {
                    $presented['shared_hourly_quota'] = ModelFabricGateway::kiloQuotaSnapshot();
                }

                return $presented;
            })->values(),
            'evidence' => $evidence->map(fn (AiModelEvidence $row): array => [
                'id' => $row->id,
                'provider_id' => $row->ai_provider_id,
                'model_id' => $row->model_id,
                'price_evidence_url' => $row->price_evidence_url,
                'price_evidence_note' => $row->price_evidence_note,
                'verified_at' => $row->verified_at->toIso8601String(),
                'expires_at' => $row->expires_at->toIso8601String(),
                'data_handling' => $row->data_handling,
                'capabilities' => $row->capabilities ?? [],
                'cost_class' => $row->cost_class,
                'credit_daily_cap' => $row->credit_daily_cap,
                'current' => $row->isCurrent(),
                'revoked' => $row->revoked_at !== null,
            ])->values(),
            'rules' => AiModelRule::query()->where('organization_id', $orgId)->orderByDesc('created_at')->limit(50)->get()
                ->map(fn (AiModelRule $rule): array => [
                    'id' => $rule->id,
                    'provider_id' => $rule->ai_provider_id,
                    'model_pattern' => $rule->model_pattern,
                    'price_evidence_url' => $rule->price_evidence_url,
                    'expires_at' => $rule->expires_at->toIso8601String(),
                    'data_handling' => $rule->data_handling,
                    'capabilities' => $rule->capabilities ?? [],
                    'active' => $rule->isActive(),
                    'revoked' => $rule->revoked_at !== null,
                    'matches' => $this->providerMatches($rule, $providers->all()),
                ])->values(),
            'analytics' => $this->analytics($orgId, $providers->all()),
            'newToken' => session('modelfabric_new_token'),
            'tokens' => AiModelToken::query()->where('organization_id', $orgId)->orderByDesc('created_at')->limit(50)->get()
                ->map(fn (AiModelToken $t): array => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'prefix' => $t->token_prefix,
                    'private_source' => $t->private_source,
                    'expires_at' => $t->expires_at->toIso8601String(),
                    'last_used_at' => $t->last_used_at?->toIso8601String(),
                    'active' => $t->isUsable(),
                ])->values(),
            'plans' => [
                'chat' => $this->router->plan($orgId, 'chat', false),
                'privateSource' => $this->router->plan($orgId, 'code', true),
            ],
        ]);
    }

    public function storeEvidence(Request $request): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $data = $request->validate([
            'provider_id' => ['required', 'uuid'],
            'model_id' => ['required', 'string', 'max:128'],
            'price_evidence_url' => ['required', 'string', 'max:255', 'url:https'],
            'price_evidence_note' => ['required', 'string', 'min:10', 'max:280'],
            'valid_days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_EVIDENCE_DAYS],
            'data_handling' => ['required', Rule::in(['no-training-documented', 'unknown'])],
            'capabilities' => ['sometimes', 'array', 'max:4'],
            'capabilities.*' => [Rule::in(['chat', 'tools', 'code', 'vision'])],
            'context_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            // ADR-004 rev 2: credit-limited models need a KMJ-side daily cap and the owner's hard-cap attestation.
            'cost_class' => ['sometimes', Rule::in(['free', 'credit-limited'])],
            'credit_daily_cap' => ['exclude_unless:cost_class,credit-limited', 'required', 'integer', 'min:1', 'max:1000000'],
            'credit_hard_cap_attested' => ['accepted_if:cost_class,credit-limited'],
        ]);
        $creditLimited = ($data['cost_class'] ?? 'free') === 'credit-limited';

        $provider = AiProvider::query()
            ->where('organization_id', $scope['organization_id'])
            ->whereKey($data['provider_id'])
            ->first();
        if ($provider === null) {
            return back()->withErrors(['provider_id' => 'Provider not found.']);
        }

        // OpenRouter needs exact-model evidence for native coding, even though
        // its public free catalog is selected by suffix rather than an allowlist.
        // This records owner evidence only; live admission still checks account,
        // all pricing dimensions, quota and consent independently.
        $tier = $this->manager->presets()[$provider->preset]['free_tier'] ?? 'none';
        $openRouter = $provider->preset === 'openrouter' && $tier === 'model-suffix';
        if ($tier !== 'allowlist' && ! $openRouter) {
            return back()->withErrors(['model_id' => 'Evidence applies only to allowlist providers or exact OpenRouter free models; this provider is '.$tier.'.']);
        }
        if ($openRouter) {
            if ($creditLimited || preg_match('/\A[a-z0-9][a-z0-9._-]{0,62}\/[A-Za-z0-9][A-Za-z0-9._-]{0,80}:free\z/', $data['model_id']) !== 1) {
                return back()->withErrors(['model_id' => 'OpenRouter approval requires an exact discovered :free model, not credits or an alias.']);
            }
            $request->validate(['attest_pricing' => ['accepted']]);
        }
        if (! in_array($data['model_id'], $provider->models_cache ?? [], true)) {
            return back()->withErrors(['model_id' => 'Model not in the last discovery. Run Test connection first.']);
        }

        $now = now();
        AiModelEvidence::query()->updateOrCreate(
            ['ai_provider_id' => $provider->id, 'model_id' => $data['model_id']],
            [
                'organization_id' => $scope['organization_id'],
                'price_evidence_url' => $data['price_evidence_url'],
                'price_evidence_note' => $data['price_evidence_note'],
                'verified_at' => $now,
                'expires_at' => $now->copy()->addDays((int) $data['valid_days']),
                'data_handling' => $data['data_handling'],
                'capabilities' => array_values(array_unique($data['capabilities'] ?? ['chat'])),
                'context_limit' => $data['context_limit'] ?? null,
                'verified_by' => (int) $this->user($request)->id,
                'cost_class' => $creditLimited ? 'credit-limited' : 'free',
                'credit_daily_cap' => $creditLimited ? (int) $data['credit_daily_cap'] : null,
                'credit_hard_cap_attested_at' => $creditLimited ? $now : null,
                'revoked_at' => null,
            ],
        );

        $this->audit($request, 'model_fabric.evidence_saved', [
            'provider' => $provider->name,
            'model' => $data['model_id'],
            'valid_days' => (int) $data['valid_days'],
            'data_handling' => $data['data_handling'],
            'cost_class' => $creditLimited ? 'credit-limited' : 'free',
            'credit_daily_cap' => $creditLimited ? (int) $data['credit_daily_cap'] : null,
        ]);

        return back()->with('status', $creditLimited
            ? 'Credit-limited approval saved. KMJ applies the lowest current credit cap across this connection. Provider hard no-overage protection is still required.'
            : 'Price evidence saved. The model is routable until it expires or is revoked.');
    }

    /**
     * One attestation for several models of one provider (the same published free-tier page covers
     * them). Each model must be in the provider's last discovery; every row is written and audited.
     */
    public function bulkEvidence(Request $request): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $data = $request->validate([
            'provider_id' => ['required', 'uuid'],
            'model_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_BULK_MODELS],
            'model_ids.*' => ['required', 'string', 'max:128'],
            'price_evidence_url' => ['required', 'string', 'max:255', 'url:https'],
            'price_evidence_note' => ['required', 'string', 'min:10', 'max:280'],
            'valid_days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_EVIDENCE_DAYS],
            'data_handling' => ['required', Rule::in(['no-training-documented', 'unknown'])],
            'capabilities' => ['sometimes', 'array', 'max:4'],
            'capabilities.*' => [Rule::in(['chat', 'tools', 'code', 'vision'])],
            'attest_pricing' => ['accepted'],
        ]);

        $provider = AiProvider::query()
            ->where('organization_id', $scope['organization_id'])
            ->whereKey($data['provider_id'])
            ->first();
        if ($provider === null) {
            return back()->withErrors(['provider_id' => 'Provider not found.']);
        }
        $tier = $this->manager->presets()[$provider->preset]['free_tier'] ?? 'none';
        if ($tier !== 'allowlist') {
            return back()->withErrors(['model_ids' => 'Evidence applies only to allowlist providers; this provider is '.$tier.'.']);
        }
        $models = array_values(array_unique($data['model_ids']));
        $unknown = array_values(array_diff($models, $provider->models_cache ?? []));
        if ($unknown !== []) {
            return back()->withErrors(['model_ids' => 'Not in the last discovery: '.implode(', ', array_slice($unknown, 0, 3)).'. Run Test connection first.']);
        }

        $now = now();
        $userId = (int) $this->user($request)->id;
        DB::transaction(function () use ($models, $provider, $scope, $data, $now, $userId): void {
            foreach ($models as $modelId) {
                AiModelEvidence::query()->updateOrCreate(
                    ['ai_provider_id' => $provider->id, 'model_id' => $modelId],
                    [
                        'organization_id' => $scope['organization_id'],
                        'price_evidence_url' => $data['price_evidence_url'],
                        'price_evidence_note' => $data['price_evidence_note'],
                        'verified_at' => $now,
                        'expires_at' => $now->copy()->addDays((int) $data['valid_days']),
                        'data_handling' => $data['data_handling'],
                        'capabilities' => array_values(array_unique($data['capabilities'] ?? ['chat'])),
                        'verified_by' => $userId,
                        'cost_class' => 'free',
                        'credit_daily_cap' => null,
                        'credit_hard_cap_attested_at' => null,
                        'revoked_at' => null,
                    ],
                );
            }
        });

        $this->audit($request, 'model_fabric.evidence_bulk_saved', [
            'provider' => $provider->name,
            'models' => count($models),
            'valid_days' => (int) $data['valid_days'],
            'data_handling' => $data['data_handling'],
        ]);

        return back()->with('status', count($models).' models approved with one attestation. They stay routable until the evidence expires or is revoked.');
    }

    /** Re-attest still-valid-looking evidence for another period; revoked evidence is never revived here. */
    public function renewEvidence(Request $request, string $evidence): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $request->validate(['attest_pricing' => ['accepted'], 'credit_hard_cap_attested' => ['sometimes', 'boolean']]);
        $row = AiModelEvidence::query()
            ->where('organization_id', $scope['organization_id'])
            ->whereKey($evidence)
            ->first();
        if ($row === null) {
            return back()->withErrors(['evidence' => 'Evidence not found.']);
        }
        if ($row->revoked_at !== null) {
            return back()->withErrors(['evidence' => 'Revoked evidence cannot be renewed. Add it again with a fresh source.']);
        }
        // A credit-limited approval is renewed only with a fresh hard-cap attestation (ADR-004 rev 2).
        if ($row->cost_class === 'credit-limited' && ! $request->boolean('credit_hard_cap_attested')) {
            return back()->withErrors(['evidence' => 'Confirm again that the provider cannot bill beyond the credits before renewing.']);
        }

        $now = now();
        if ($row->cost_class === 'credit-limited') {
            $row->credit_hard_cap_attested_at = $now;
        }
        $row->verified_at = $now;
        $row->expires_at = $now->copy()->addDays(self::MAX_EVIDENCE_DAYS);
        $row->verified_by = (int) $this->user($request)->id;
        $row->save();

        $this->audit($request, 'model_fabric.evidence_renewed', ['model' => $row->model_id]);

        return back()->with('status', 'Evidence renewed for '.self::MAX_EVIDENCE_DAYS.' days.');
    }

    /**
     * An owner rule: every model the provider lists that matches a narrow pattern is free today.
     * It expires within 30 days, never covers non-chat models and only creates ordinary evidence.
     */
    public function storeRule(Request $request): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $data = $request->validate([
            'provider_id' => ['required', 'uuid'],
            'model_pattern' => ['required', 'string', 'max:96'],
            'price_evidence_url' => ['required', 'string', 'max:255', 'url:https'],
            'price_evidence_note' => ['required', 'string', 'min:10', 'max:250'],
            'valid_days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_EVIDENCE_DAYS],
            'data_handling' => ['required', Rule::in(['no-training-documented', 'unknown'])],
            'capabilities' => ['sometimes', 'array', 'max:4'],
            'capabilities.*' => [Rule::in(['chat', 'tools', 'code', 'vision'])],
            'attest_pricing' => ['accepted'],
        ]);
        $patternError = ModelFabricRuleApplier::patternError($data['model_pattern']);
        if ($patternError !== null) {
            return back()->withErrors(['model_pattern' => $patternError]);
        }
        $provider = AiProvider::query()->where('organization_id', $scope['organization_id'])->whereKey($data['provider_id'])->first();
        if ($provider === null) {
            return back()->withErrors(['provider_id' => 'Provider not found.']);
        }
        if (($this->manager->presets()[$provider->preset]['free_tier'] ?? 'none') !== 'allowlist') {
            return back()->withErrors(['model_pattern' => 'Rules apply only to allowlist providers; this provider is not one.']);
        }
        $count = count(ModelFabricRuleApplier::matches($data['model_pattern'], $provider->models_cache ?? []));
        if ($count === 0) {
            return back()->withErrors(['model_pattern' => 'No chat model in the last discovery matches. Run Test connection or fix the pattern.']);
        }
        if ($count > ModelFabricRuleApplier::MAX_MATCHES) {
            return back()->withErrors(['model_pattern' => "The pattern matches {$count} models; narrow it to at most ".ModelFabricRuleApplier::MAX_MATCHES.'.']);
        }

        $now = now();
        $rule = AiModelRule::query()->updateOrCreate(
            ['ai_provider_id' => $provider->id, 'model_pattern' => $data['model_pattern']],
            [
                'organization_id' => $scope['organization_id'],
                'price_evidence_url' => $data['price_evidence_url'],
                'price_evidence_note' => $data['price_evidence_note'],
                'data_handling' => $data['data_handling'],
                'capabilities' => array_values(array_unique($data['capabilities'] ?? ['chat'])),
                'attested_by' => (int) $this->user($request)->id,
                'attested_at' => $now,
                'expires_at' => $now->copy()->addDays((int) $data['valid_days']),
                'revoked_at' => null,
            ],
        );
        $this->audit($request, 'model_fabric.rule_saved', ['provider' => $provider->name, 'pattern' => $rule->model_pattern, 'matches' => $count, 'valid_days' => (int) $data['valid_days']]);
        $applied = $this->rules->apply($provider);

        return back()->with('status', "Rule saved. {$applied['approved']} model(s) approved now; new matching models are approved automatically until the rule expires.");
    }

    /** Re-attest a rule for another period; a revoked rule is never revived here. */
    public function renewRule(Request $request, string $rule): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $request->validate(['attest_pricing' => ['accepted']]);
        $row = AiModelRule::query()->where('organization_id', $scope['organization_id'])->whereKey($rule)->first();
        if ($row === null) {
            return back()->withErrors(['rule' => 'Rule not found.']);
        }
        if ($row->revoked_at !== null) {
            return back()->withErrors(['rule' => 'A revoked rule cannot be renewed. Create it again with a fresh source.']);
        }
        $now = now();
        $row->attested_by = (int) $this->user($request)->id;
        $row->attested_at = $now;
        $row->expires_at = $now->copy()->addDays(self::MAX_EVIDENCE_DAYS);
        $row->save();
        $this->audit($request, 'model_fabric.rule_renewed', ['pattern' => $row->model_pattern]);
        $provider = AiProvider::query()->whereKey($row->ai_provider_id)->first();
        if ($provider instanceof AiProvider) {
            $this->rules->apply($provider);
        }

        return back()->with('status', 'Rule renewed for '.self::MAX_EVIDENCE_DAYS.' days.');
    }

    public function revokeRule(Request $request, string $rule): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $row = AiModelRule::query()->where('organization_id', $scope['organization_id'])->whereKey($rule)->first();
        if ($row === null) {
            return back()->withErrors(['rule' => 'Rule not found.']);
        }
        $row->revoked_at = now();
        $row->save();
        $revoked = AiModelEvidence::query()->where('ai_model_rule_id', $row->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->audit($request, 'model_fabric.rule_revoked', ['pattern' => $row->model_pattern, 'models_revoked' => $revoked]);

        return back()->with('status', "Rule revoked. {$revoked} model(s) it approved are no longer routable.");
    }

    /**
     * @param  array<int, AiProvider>  $providers
     */
    private function providerMatches(AiModelRule $rule, array $providers): int
    {
        foreach ($providers as $provider) {
            if ($provider->id === $rule->ai_provider_id) {
                return count(ModelFabricRuleApplier::matches($rule->model_pattern, $provider->models_cache ?? []));
            }
        }

        return 0;
    }

    public function revokeEvidence(Request $request, string $evidence): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $row = AiModelEvidence::query()
            ->where('organization_id', $scope['organization_id'])
            ->whereKey($evidence)
            ->firstOrFail();
        $row->revoked_at = now();
        $row->save();

        $this->audit($request, 'model_fabric.evidence_revoked', ['model' => $row->model_id]);

        return back()->with('status', 'Evidence revoked. The model is no longer routable.');
    }

    /**
     * One deliberate public synthetic prompt, against the selected provider only.
     * This is not a billable balance query or automatic provider qualification.
     */
    public function verifyInference(Request $request, string $provider): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $request->validate(['public_prompts_confirmed' => ['accepted']]);
        $row = AiProvider::query()->where('organization_id', $scope['organization_id'])->whereKey($provider)->firstOrFail();
        $models = $this->manager->admittedFreeModels($row);
        if ($models === []) {
            return back()->withErrors(['provider' => 'No currently admitted verified-free model.']);
        }

        $model = is_string($row->default_model) && in_array($row->default_model, $models, true)
            ? $row->default_model
            : $models[0];
        $result = $this->gateway->completeSelected(
            $row,
            $model,
            [['role' => 'user', 'content' => 'Reply with KMJ-OK.']],
            publicPromptsConfirmed: true,
        );
        // A 200 from the provider is not evidence that the requested synthetic
        // output was produced. Reject reasoning-only, unrelated or partial
        // responses instead of marking the provider as inference-verified.
        if (! $result['ok'] || trim((string) ($result['content'] ?? '')) !== 'KMJ-OK') {
            return back()->withErrors(['provider' => 'Synthetic inference did not produce the expected KMJ-OK response. No inference verification was recorded.']);
        }
        $this->audit($request, 'model_fabric.synthetic_inference_passed', ['provider_id' => $row->id, 'model_id' => $model]);

        return back()->with('status', 'One synthetic public inference succeeded. This is not proof of remaining billing credits.');
    }

    public function updateProvider(Request $request, string $provider): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $data = $request->validate([
            'priority' => ['required', 'integer', 'min:1', 'max:999'],
            'daily_request_cap' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'hourly_request_cap' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'monthly_request_cap' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        $row = AiProvider::query()->where('organization_id', $scope['organization_id'])->whereKey($provider)->firstOrFail();
        $row->priority = (int) $data['priority'];
        $row->daily_request_cap = $data['daily_request_cap'] ?? null;
        foreach (['hourly_request_cap', 'monthly_request_cap'] as $window) {
            if (array_key_exists($window, $data)) {
                $row->setAttribute($window, $data[$window]);
            }
        }
        $row->save();

        $this->audit($request, 'model_fabric.provider_limits_saved', [
            'provider' => $row->name,
            'priority' => (int) $data['priority'],
            'daily_request_cap' => $row->daily_request_cap,
            'hourly_request_cap' => $row->hourly_request_cap,
            'monthly_request_cap' => $row->monthly_request_cap,
        ]);

        return back()->with('status', 'Provider limits saved. They apply to the next request.');
    }

    public function storeToken(Request $request): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'valid_days' => ['required', 'integer', 'min:1', 'max:90'],
            'private_source' => ['required', 'boolean'],
        ]);

        $plain = AiModelToken::PREFIX.Str::random(48);
        AiModelToken::query()->create([
            'organization_id' => $scope['organization_id'],
            'name' => $data['name'],
            'token_hash' => AiModelToken::hash($plain),
            'token_prefix' => substr($plain, 0, 12),
            'private_source' => (bool) $data['private_source'],
            'created_by' => (int) $this->user($request)->id,
            'expires_at' => now()->addDays((int) $data['valid_days']),
        ]);
        $this->audit($request, 'model_fabric.token_created', [
            'name' => $data['name'],
            'valid_days' => (int) $data['valid_days'],
            'private_source' => (bool) $data['private_source'],
        ]);

        // Flashed for exactly one page load; the plain token is never stored or logged.
        return back()->with('status', 'Token created. Copy it now: it is shown only once.')->with('modelfabric_new_token', $plain);
    }

    public function revokeToken(Request $request, string $token): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $row = AiModelToken::query()->where('organization_id', $scope['organization_id'])->whereKey($token)->firstOrFail();
        $row->revoked_at = now();
        $row->save();
        $this->audit($request, 'model_fabric.token_revoked', ['name' => $row->name]);

        return back()->with('status', 'Token revoked. It stops working immediately.');
    }

    /**
     * Last 24 hours of routed attempts per provider (metadata only).
     *
     * @param  array<int, AiProvider>  $providers
     * @return list<array<string, mixed>>
     */
    private function analytics(string $orgId, array $providers): array
    {
        $rows = AiModelRequest::query()
            ->where('organization_id', $orgId)
            ->where('created_at', '>=', now()->subDay())
            ->orderByDesc('created_at')
            ->limit(5000)
            ->get(['ai_provider_id', 'outcome', 'latency_ms', 'error_code']);

        $out = [];
        foreach ($providers as $provider) {
            $mine = $rows->where('ai_provider_id', $provider->id);
            $ok = $mine->where('outcome', 'ok');
            $latencies = $ok->pluck('latency_ms')->map(fn ($ms): int => (int) $ms)->sort()->values()->all();
            $cooling = ModelFabricGateway::coolingUntil($provider->id);
            $out[] = [
                'provider' => $provider->name,
                'requests' => $mine->count(),
                'ok' => $ok->count(),
                'p50_ms' => $this->percentile($latencies, 50),
                'p95_ms' => $this->percentile($latencies, 95),
                'last_error' => $mine->where('outcome', 'failed')->pluck('error_code')->first(),
                'error_counts' => $mine->where('outcome', 'failed')
                    ->pluck('error_code')
                    ->map(static fn ($code): string => is_string($code) && $code !== '' ? $code : 'unknown')
                    ->countBy()
                    ->sortDesc()
                    ->all(),
                'cooling_until' => $cooling === null ? null : date('c', $cooling),
            ];
        }

        return $out;
    }

    /** @param  array<int, int>  $sorted */
    private function percentile(array $sorted, int $p): ?int
    {
        if ($sorted === []) {
            return null;
        }

        return $sorted[(int) max(0, ceil(count($sorted) * $p / 100) - 1)];
    }

    /**
     * One-click owner autopilot sync: refreshes all enabled providers (read-only GET /models),
     * clears recoverable heuristic cooldowns, auto-seeds/renews official zero-spend preset rules,
     * applies rules, and reconciles default free model selection. Zero prompts, zero spend.
     */
    public function syncAll(Request $request): RedirectResponse
    {
        $scope = $this->owner($request, true);
        $actorId = (int) $this->user($request)->id;
        $providers = AiProvider::query()
            ->where('organization_id', $scope['organization_id'])
            ->where('enabled', true)
            ->orderBy('name')
            ->get();

        $healthy = 0;
        $admitted = 0;
        $recovered = 0;
        $failed = 0;

        foreach ($providers as $provider) {
            try {
                $tested = $this->manager->test($provider);
            } catch (DecryptException) {
                $provider->health = 'auth_failed';
                $provider->health_checked_at = now();
                $provider->last_error_code = 'credential_decrypt_failed';
                $provider->models_cache = null;
                $provider->models_checked_at = null;
                $provider->rate_limit = ['status' => 'unknown'];
                $provider->save();
                $failed++;

                continue;
            }

            if ($tested->health !== 'ok') {
                $failed++;

                continue;
            }

            $healthy++;
            $coolingUntil = Cache::get('modelfabric:cooldown:'.$tested->id);
            if (is_int($coolingUntil) && $coolingUntil > time() && ! CooldownProbeService::isAuthoritativeCooldown($tested->id)) {
                Cache::forget('modelfabric:cooldown:'.$tested->id);
                Cache::forget('modelfabric:fail:'.$tested->id);
                $recovered++;
            }

            $this->presetRules->ensureForProvider($tested, $actorId);
            $this->rules->apply($tested);
            $chosen = $this->selector->reconcile($tested);
            $admitted += $chosen['admitted'];
        }

        $this->audit($request, 'modelfabric_sync_all', [
            'providers_total' => $providers->count(),
            'providers_healthy' => $healthy,
            'providers_failed' => $failed,
            'models_admitted' => $admitted,
            'cooldowns_recovered' => $recovered,
        ]);

        $summary = "Autopilot sync complete: {$healthy}/{$providers->count()} providers healthy, {$admitted} free model(s) ready";
        if ($recovered > 0) {
            $summary .= ", {$recovered} cooldown(s) recovered";
        }
        $summary .= '.';

        return back()->with('status', $summary);
    }

    /** @return array{organization_id: string, can_manage: bool} */
    private function owner(Request $request, bool $mustManage): array
    {
        $user = $this->user($request);
        $this->access->require($user);
        $scope = $this->scope->for($user);
        abort_if($mustManage && ! $scope['can_manage'], 403);

        return $scope;
    }

    /** @param array<string, mixed> $metadata */
    private function audit(Request $request, string $action, array $metadata): void
    {
        OperatorActionAudit::query()->create([
            'actor_user_id' => (int) $this->user($request)->id,
            'action' => $action,
            'outcome' => 'saved',
            'metadata' => $metadata + ['paid_inference_enabled' => false],
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
