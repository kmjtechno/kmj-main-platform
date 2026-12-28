<?php

declare(strict_types=1);

use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\ProviderManager;
use App\Services\Kristi\KristiCapabilityRegistry;
use App\Services\Operations\OwnerSystemHealthSnapshot;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator/kristi')
    ->name('operator.kristi.')
    ->group(function (): void {
        Route::get('/', function (
            Request $request,
            PlatformOwnerAccess $access,
            KristiCapabilityRegistry $registry,
            OwnerSystemHealthSnapshot $healthSnapshot,
            ProviderManager $providerManager,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $capabilities = $registry->mobileCatalog();

            $connectedProviders = AiProvider::query()
                ->where('enabled', true)
                ->get();
            /** @var array<string, array{connected: bool, admitted: int, discovered: int}> $providerStats */
            $providerStats = [];
            $totalAdmittedModels = 0;
            $totalConnectedProviders = $connectedProviders->count();
            foreach ($connectedProviders as $provider) {
                $admittedCount = count($providerManager->admittedFreeModels($provider));
                $discoveredCount = is_array($provider->models_cache) ? count($provider->models_cache) : 0;
                $totalAdmittedModels += $admittedCount;
                $preset = (string) $provider->preset;
                if (! isset($providerStats[$preset])) {
                    $providerStats[$preset] = [
                        'connected' => true,
                        'admitted' => 0,
                        'discovered' => 0,
                    ];
                }
                $providerStats[$preset]['admitted'] += $admittedCount;
                $providerStats[$preset]['discovered'] += $discoveredCount;
            }

            $poolStatus = static function (string $preset) use ($providerStats): array {
                $stat = $providerStats[$preset] ?? null;
                if ($stat === null) {
                    return [
                        'configured' => false,
                        'admittedModels' => 0,
                        'statusLabel' => 'Not connected',
                    ];
                }
                if ($stat['admitted'] > 0) {
                    return [
                        'configured' => true,
                        'admittedModels' => $stat['admitted'],
                        'statusLabel' => sprintf('Connected · %d free admitted', $stat['admitted']),
                    ];
                }

                return [
                    'configured' => true,
                    'admittedModels' => 0,
                    'statusLabel' => $stat['discovered'] > 0
                        ? sprintf('Connected · %d discovered (needs evidence)', $stat['discovered'])
                        : 'Connected · Needs free-model evidence',
                ];
            };

            $modelfabricUrlConfigured = is_string(config('services.modelfabric.url')) && config('services.modelfabric.url') !== '';
            $modelfabricConfigured = $modelfabricUrlConfigured || $totalConnectedProviders > 0;
            $modelfabricStatusLabel = $totalAdmittedModels > 0
                ? sprintf('Active · %d free models (%d providers)', $totalAdmittedModels, $totalConnectedProviders)
                : ($totalConnectedProviders > 0
                    ? sprintf('Connected · %d providers (needs evidence)', $totalConnectedProviders)
                    : ($modelfabricUrlConfigured ? 'Gateway configured' : 'Not configured'));

            $freeLlmPool = [
                [
                    'priority' => 1,
                    'id' => 'modelfabric',
                    'name' => 'ModelFabric Gateway',
                    'tier' => 'Tier 1',
                    'quota' => 'Pooled zero-cost routing',
                    'privacy' => 'No training',
                    'sensitiveAllowed' => true,
                    'configured' => $modelfabricConfigured,
                    'admittedModels' => $totalAdmittedModels,
                    'statusLabel' => $modelfabricStatusLabel,
                    'notes' => 'Primary internal router before external free tiers.',
                ],
                [
                    'priority' => 2,
                    'id' => 'groq',
                    'name' => 'Groq Cloud Free',
                    'tier' => 'Tier 2',
                    'quota' => '~200K tok/day · 10-30 RPM',
                    'privacy' => 'No training',
                    'sensitiveAllowed' => true,
                    ...$poolStatus('groq'),
                    'notes' => 'Ultra-fast inference; routed via ModelFabric or local KMJ-elite key.',
                ],
                [
                    'priority' => 3,
                    'id' => 'cloudflare',
                    'name' => 'Cloudflare Workers AI',
                    'tier' => 'Tier 2',
                    'quota' => '10,000 Neurons/day',
                    'privacy' => 'No training',
                    'sensitiveAllowed' => true,
                    'configured' => false,
                    'admittedModels' => 0,
                    'statusLabel' => 'Optional direct tier',
                    'notes' => 'Zero-card free tier with auto-cooldown on 429.',
                ],
                [
                    'priority' => 4,
                    'id' => 'openrouter',
                    'name' => 'OpenRouter (:free)',
                    'tier' => 'Tier 2',
                    'quota' => '20 RPM · 50 req/day',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('openrouter'),
                    'notes' => 'Auto-skipped when request is marked sensitive.',
                ],
                [
                    'priority' => 5,
                    'id' => 'gemini',
                    'name' => 'Google AI Studio (Gemini Flash)',
                    'tier' => 'Tier 2',
                    'quota' => 'Free Flash / Flash-Lite / Gemma',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('gemini'),
                    'notes' => 'Auto-skipped when request is marked sensitive.',
                ],
                [
                    'priority' => 6,
                    'id' => 'nvidia',
                    'name' => 'NVIDIA NIM Free',
                    'tier' => 'Tier 2',
                    'quota' => '~40 RPM dev/prototyping',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('nvidia'),
                    'notes' => 'Auto-skipped when request is marked sensitive.',
                ],
                [
                    'priority' => 7,
                    'id' => 'ollama',
                    'name' => 'Ollama Local Fallback',
                    'tier' => 'Tier 3',
                    'quota' => 'Unlimited local compute',
                    'privacy' => 'Local private',
                    'sensitiveAllowed' => true,
                    'configured' => true,
                    'admittedModels' => 1,
                    'statusLabel' => 'Local fallback ready',
                    'notes' => 'Final private fallback when cloud tiers hit 429.',
                ],
            ];

            $supremeOrchestrator = [
                'version' => 'v4.5',
                'mode' => 'HUMAN_ON_THE_LOOP_L3_L4',
                'cycleIntervalMinutes' => 5,
                'hourlyAutoRetryCap' => 3,
                'escalationCooldownMinutes' => 30,
                'tiers' => [
                    [
                        'id' => 'A',
                        'label' => 'Tier A · Auto-Observe',
                        'ownerAction' => 'Zero effort',
                        'summary' => '24x7 HTTPS probes, host CPU/RAM/disk, SSL expiry, CI watch, and 10-project fleet health.',
                    ],
                    [
                        'id' => 'B',
                        'label' => 'Tier B · Bounded Auto-Heal',
                        'ownerAction' => 'Audit trail only',
                        'summary' => 'Auto-prunes expired approvals, auto-retries blocked missions (max 3/hr circuit-breaker), daily SEO/GEO audit, and 6h Dream consolidation.',
                    ],
                    [
                        'id' => 'C',
                        'label' => 'Tier C · 1-Tap Owner Decision',
                        'ownerAction' => '1-tap HMAC / Passkey',
                        'summary' => 'PR merges, service restarts, production activations, outbound mail, and cooldown-deduplicated critical alerts.',
                    ],
                    [
                        'id' => 'D',
                        'label' => 'Tier D · Hard-Locked',
                        'ownerAction' => 'Explicit owner CLI',
                        'summary' => 'Billing mutations, secret rotation, destructive deletes, and root shell remain permanently locked.',
                    ],
                ],
                'ecosystemProducts' => [
                    ['id' => 'kmj-main-platform', 'name' => 'KMJ Main Platform', 'host' => 'KMJ-elite', 'role' => 'Portal, Licensing & Super Admin'],
                    ['id' => 'kmj-kristi', 'name' => 'Kristi AI v4.5', 'host' => 'KMJ-elite', 'role' => 'Supreme Ecosystem Orchestrator & PWA'],
                    ['id' => 'kmj-codebridge', 'name' => 'KMJ CodeBridge', 'host' => 'KMJ-elite + P520', 'role' => 'Multi-Device AI Engineering Gateway'],
                    ['id' => 'kmj-omnidesk', 'name' => 'KMJ OmniDesk', 'host' => 'P520 / Prod', 'role' => 'Rust Remote Desktop & File Transfer'],
                    ['id' => 'kmj-mail-engine', 'name' => 'KMJ Mail Engine', 'host' => 'KMJ-elite', 'role' => 'Enterprise Mail & Attachment Security'],
                    ['id' => 'kmj-cloudos', 'name' => 'KMJ CloudOS', 'host' => 'KMJ-elite', 'role' => 'Cloud Infrastructure Control Plane'],
                    ['id' => 'kmj-calibration-studio', 'name' => 'KMJ Calibration Studio', 'host' => 'P520 Workstation', 'role' => 'Display Calibration Suite'],
                    ['id' => 'kmj-cinecore', 'name' => 'KMJ CineCore', 'host' => 'P520 Workstation', 'role' => 'Media & Cinema Processing Engine'],
                ],
            ];

            $response = Inertia::render('operator-kristi', [
                'owner' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'passkeyEnrolled' => $user->passkeys()->exists(),
                ],
                'policy' => [
                    'adr' => 'ADR-005 / ADR-009',
                    'paidFallback' => false,
                    'noFreeRouteStatus' => 'NO_FREE_ROUTE_AVAILABLE',
                ],
                'capabilities' => $capabilities,
                'freeLlmPool' => $freeLlmPool,
                'supremeOrchestrator' => $supremeOrchestrator,
                'systemHealth' => $healthSnapshot->capture(),
            ])->toResponse($request);
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        })->name('index');
    });
