<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\ModelFabricAutoSelector;
use App\Services\AiProviders\ModelFabricRuleApplier;
use App\Services\AiProviders\OpenRouterConnect;
use App\Services\AiProviders\ProviderManager;
use App\Services\AiProviders\ResolvesAiProviderScope;
use App\Services\PlatformOwnerAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class AiProviderController extends Controller
{
    public function __construct(
        private readonly ResolvesAiProviderScope $scope,
        private readonly ProviderManager $manager,
        private readonly OpenRouterConnect $openRouter,
        private readonly ModelFabricAutoSelector $selector,
        private readonly PlatformOwnerAccess $access,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        $scope = $this->scope->for($user);

        // Platform owners have a single canonical workspace; organization
        // users retain their scoped provider view and existing permissions.
        if ($this->access->allows($user)) {
            return redirect()->route('operator.modelfabric.index', ['tab' => 'providers']);
        }

        return Inertia::render('services/ai-providers', [
            'status' => session('status'),
            'canManage' => $scope['can_manage'],
            'presets' => collect($this->manager->presets())
                ->reject(fn (array $preset): bool => $preset['retired'] ?? false)
                ->map(fn (array $preset, string $key): array => [
                    'key' => $key,
                    'label' => $preset['label'],
                    'free_tier' => $preset['free_tier'],
                    'custom' => $preset['base_url'] === null,
                ])->values(),
            'providers' => AiProvider::query()
                ->where('organization_id', $scope['organization_id'])
                ->orderBy('name')->get()
                ->map(fn (AiProvider $provider): array => $this->manager->present($provider))->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $scope = $this->managing($request);
        $data = $request->validate([
            // Optional: when empty the provider's own label is used (made unique automatically).
            'name' => ['nullable', 'string', 'min:2', 'max:80', 'regex:/\A[\pL\pN ._@+()\/&\'-]+\z/u',
                Rule::unique('ai_providers', 'name')->where('organization_id', $scope['organization_id'])],
            'preset' => ['required', Rule::in(array_keys($this->manager->presets())), Rule::notIn(['kilo-free', 'horde-anonymous'])],
            'base_url' => ['nullable', 'string', 'max:255'],
            'api_key' => ['required', 'string', 'min:8', 'max:512', 'regex:/\A\S+\z/'],
            'verify_connection' => ['sometimes', 'boolean'],
            // Zero-spend is global: billed inference cannot be enabled from this page.
            'free_only' => ['prohibited'],
        ]);

        try {
            $label = (string) ($this->manager->presets()[$data['preset']]['label'] ?? 'Provider');
            $data['name'] = filled($data['name'] ?? null) ? $data['name'] : $this->freeName($scope['organization_id'], $label);
            $created = $this->manager->create($scope['organization_id'], (int) $this->user($request)->id, $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['base_url' => 'Endpoint rejected: '.$exception->getMessage()]);
        } catch (UniqueConstraintViolationException) {
            // A duplicate submission that raced past the validator.
            return back()->withErrors(['name' => 'A provider with this name already exists.']);
        }

        if (! ($data['verify_connection'] ?? false)) {
            return back()->with('status', 'Provider added. Run Test connection to verify it.');
        }

        // GET /models only. Never send a prompt, charge tokens or enable billed inference.
        $tested = $this->manager->test($created);
        if ($tested->health !== 'ok') {
            return back()->with('status', 'Provider saved, but connection not verified: '.$tested->health.'. No inference enabled.');
        }

        $free = $this->verifiedFreeModels($tested);
        if ($free !== []) {
            $this->manager->update($tested, ['default_model' => $free[0]]);
        }

        return back()->with('status', 'Provider connection verified. '.count($free).' approved free model(s) found.'
            .($free === [] ? ' Inference remains blocked until free-model admission is configured.' : ' Default free model selected.'));
    }

    public function connectKiloFree(Request $request): RedirectResponse
    {
        $scope = $this->managing($request);
        $request->validate(['public_prompts_confirmed' => ['accepted']]);
        $existing = AiProvider::query()->where('organization_id', $scope['organization_id'])
            ->where('preset', 'kilo-free')->first();
        if ($existing instanceof AiProvider) {
            return back()->with('status', 'Kilo Gateway already connected. Manage its existing connection.');
        }

        try {
            $provider = $this->manager->create($scope['organization_id'], (int) $this->user($request)->id, [
                'preset' => 'kilo-free',
                'name' => 'Kilo Gateway (public)',
                'api_key' => '',
            ]);
        } catch (InvalidArgumentException|UniqueConstraintViolationException) {
            return back()->withErrors(['provider' => 'Cannot connect Kilo Gateway. Check existing connections and retry.']);
        }

        $tested = $this->manager->test($provider);
        $this->selector->reconcile($tested);
        $count = count($this->manager->admittedFreeModels($tested));

        return back()->with('status', $tested->health === 'ok'
            ? 'Kilo Gateway connected. '.$count.' free public-chat models admitted. No prompt sent.'
            : 'Kilo Gateway saved; connection verification pending. No inference enabled.');
    }

    public function connectHordeAnonymous(Request $request): RedirectResponse
    {
        $scope = $this->managing($request);
        $request->validate(['community_terms_confirmed' => ['accepted']]);
        $existing = AiProvider::query()->where('organization_id', $scope['organization_id'])
            ->where('preset', 'horde-anonymous')->first();
        if ($existing instanceof AiProvider) {
            return back()->with('status', 'AI Horde already connected. Manage or recheck its existing connection.');
        }

        try {
            $provider = $this->manager->create($scope['organization_id'], (int) $this->user($request)->id, [
                'preset' => 'horde-anonymous',
                'name' => 'AI Horde (community)',
                'api_key' => '0000000000',
            ]);
        } catch (InvalidArgumentException|UniqueConstraintViolationException) {
            return back()->withErrors(['provider' => 'Cannot connect AI Horde. Check existing connections and retry.']);
        }

        $tested = $this->manager->test($provider);

        return back()->with('status', $tested->health === 'ok'
            ? 'AI Horde catalog verified. Community inference remains blocked pending qualification.'
            : 'AI Horde saved; catalog verification pending. No inference enabled.');
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        $model = $this->find($request, $provider, true);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:80', 'regex:/\A[\pL\pN ._@+()\/&\'-]+\z/u',
                Rule::unique('ai_providers', 'name')->where('organization_id', $model->organization_id)->ignore($model->id)],
            'api_key' => ['sometimes', 'nullable', 'string', 'min:8', 'max:512', 'regex:/\A\S+\z/'],
            'enabled' => ['sometimes', 'boolean'],
            'verify_connection' => ['sometimes', 'boolean'],
            'free_only' => ['prohibited'],
            'default_model' => ['sometimes', 'nullable', 'string', 'max:128'],
            'fallback_models' => ['sometimes', 'array', 'max:5'],
            'fallback_models.*' => ['string', 'max:128'],
        ]);

        try {
            $this->manager->update($model, $data);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['provider' => 'Not saved: '.$exception->getMessage()]);
        }

        if (($data['verify_connection'] ?? false) && filled($data['api_key'] ?? null)) {
            $tested = $this->manager->test($model);
            if ($tested->health !== 'ok') {
                return back()->with('status', 'Key replaced; connection not verified: '.$tested->health.'. No inference enabled.');
            }

            return back()->with('status', 'Key replaced and connection verified; '.count($tested->models_cache ?? []).' models discovered. Account-specific approvals require fresh evidence.');
        }

        return back()->with('status', 'Provider updated.');
    }

    /** Start the OpenRouter sign-in (Google/GitHub there); the key comes back to the callback. */
    public function connectOpenRouter(Request $request): SymfonyResponse
    {
        $scope = $this->managing($request);
        $request->validate(['return_to' => ['nullable', 'in:modelfabric']]);
        try {
            // OpenRouter only redirects back to https; behind the proxy the request scheme may be http.
            $flow = $this->openRouter->begin((string) preg_replace('#\Ahttp://#', 'https://', route('ai-providers.openrouter.callback')));
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['provider' => 'Cannot start sign-in: '.$exception->getMessage()]);
        }
        $request->session()->put('ai_provider_oauth', [
            'verifier' => $flow['verifier'],
            'state' => $flow['state'],
            'user' => (int) $this->user($request)->id,
            'organization' => $scope['organization_id'],
            'return_to' => $request->input('return_to') === 'modelfabric' ? 'modelfabric' : null,
            'expires' => time() + 600,
        ]);

        return Inertia::location($flow['url']);
    }

    public function openRouterCallback(Request $request): RedirectResponse
    {
        $scope = $this->managing($request);
        // Single use: a replayed or forged callback finds nothing to redeem.
        $pending = $request->session()->pull('ai_provider_oauth');
        $index = redirect()->route(is_array($pending) && ($pending['return_to'] ?? null) === 'modelfabric' ? 'operator.modelfabric.index' : 'ai-providers.index');
        if (is_array($pending) && ($pending['return_to'] ?? null) === 'modelfabric') {
            $index->with('modelfabric_provider_tab', true);
        }
        if (! is_array($pending) || ($pending['expires'] ?? 0) < time()
            || ($pending['user'] ?? null) !== (int) $this->user($request)->id
            || ($pending['organization'] ?? null) !== $scope['organization_id']) {
            return $index->withErrors(['provider' => 'Sign-in expired or was not started here. Start again.']);
        }

        if ($request->query('error') !== null) {
            return $index->withErrors(['provider' => 'Authorization was declined or canceled. No provider was added.']);
        }

        // PKCE binds the code to its verifier. State additionally binds this
        // successful callback to the exact single-use owner browser session.
        $returnedState = $request->query('state');
        $expectedState = $pending['state'] ?? null;
        if (! is_string($returnedState) || ! is_string($expectedState)
            || ! hash_equals($expectedState, $returnedState)) {
            return $index->withErrors(['provider' => 'Sign-in session mismatch. Start again.']);
        }

        // Query parameters are untrusted: PHP array-valued code/verifier input
        // must fail closed before any cast, network exchange or key creation.
        $code = $request->query('code');
        $verifier = $pending['verifier'] ?? null;
        if (! is_string($code) || ! is_string($verifier)) {
            return $index->withErrors(['provider' => 'Invalid sign-in response. Start again.']);
        }

        try {
            $key = $this->openRouter->exchange($code, $verifier);
            $provider = $this->manager->create($scope['organization_id'], (int) $this->user($request)->id, [
                'preset' => 'openrouter',
                'name' => $this->freeName($scope['organization_id'], 'OpenRouter'),
                'api_key' => $key,
            ]);
        } catch (InvalidArgumentException $exception) {
            return $index->withErrors(['provider' => 'OpenRouter sign-in failed: '.$exception->getMessage()]);
        }
        $tested = $this->manager->test($provider);
        if ($tested->health !== 'ok') {
            return $index->with('status', 'OpenRouter account authorized and key stored securely. Free-model verification is pending: '.$tested->health.'. No inference enabled.');
        }

        $free = $this->verifiedFreeModels($tested);
        if ($free !== []) {
            $this->manager->update($tested, ['default_model' => $free[0]]);
        }

        return $index->with('status', 'OpenRouter account connected. '.count($free).' ":free" model(s) discovered.'
            .($free === [] ? ' No inference admitted until a free model is verified.' : ' First verified-free model selected.'));
    }

    /**
     * Count only discovered IDs that the existing provider zero-spend policy
     * allows. GET /models is not proof of pricing or available credits.
     *
     * @return list<string>
     */
    private function verifiedFreeModels(AiProvider $provider): array
    {
        $tier = $this->manager->presets()[$provider->preset]['free_tier'] ?? 'none';
        $models = array_values(array_filter((array) ($provider->models_cache ?? []), 'is_string'));
        if ($tier === 'model-suffix') {
            return array_values(array_filter($models, static fn (string $model): bool => str_ends_with($model, ':free')));
        }
        if ($tier === 'allowlist') {
            $allowed = (array) config('ai_providers.free_models.'.$provider->preset, []);

            return array_values(array_filter($models, static fn (string $model): bool => in_array($model, $allowed, true)));
        }

        return [];
    }

    private function freeName(string $organizationId, string $base): string
    {
        for ($i = 1; $i <= 20; $i++) {
            $name = $i === 1 ? $base : $base.' '.$i;
            if (! AiProvider::query()->where('organization_id', $organizationId)->where('name', $name)->exists()) {
                return $name;
            }
        }

        return $base.' '.bin2hex(random_bytes(3));
    }

    public function test(Request $request, string $provider, ModelFabricRuleApplier $rules): RedirectResponse
    {
        $tested = $this->manager->test($this->find($request, $provider, true));
        if ($tested->health !== 'ok') {
            return back()->with('status', 'Connection check finished: '.$tested->health.'.');
        }

        $applied = $rules->apply($tested);
        $this->selector->reconcile($tested);
        $admitted = $this->manager->admittedFreeModels($tested);

        return back()->with('status', 'Connection verified; '.count($tested->models_cache ?? []).' models discovered; '
            .count($admitted).' free models admitted; '.$applied['approved'].' newly approved by current owner rules.');
    }

    public function destroy(Request $request, string $provider): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:DELETE']]);
        $this->manager->delete($this->find($request, $provider, true));

        return back()->with('status', 'Provider and its stored key were deleted.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** @return array{organization_id: string, can_manage: bool} */
    private function managing(Request $request): array
    {
        $scope = $this->scope->for($this->user($request));
        abort_unless($scope['can_manage'], 403);

        return $scope;
    }

    private function find(Request $request, string $id, bool $manage): AiProvider
    {
        $scope = $manage ? $this->managing($request) : $this->scope->for($this->user($request));
        abort_unless(preg_match('/\A[0-9a-f-]{36}\z/', $id) === 1, 404);

        // The organization filter is the tenant boundary: another tenant's id is a 404.
        return AiProvider::query()
            ->where('organization_id', $scope['organization_id'])
            ->whereKey($id)->firstOrFail();
    }
}
