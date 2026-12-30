<?php

declare(strict_types=1);

use App\Models\AiProvider;
use App\Models\User;
use App\Services\AiProviders\ModelFabricGateway;
use App\Services\AiProviders\ModelFabricOwnerQuota;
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

            /** @var array<string, array<string, array{hourly: int, daily: int, monthly: int, recent: int}>> $orgUsage */
            $orgUsage = [];
            foreach ($connectedProviders->pluck('organization_id')->unique() as $orgId) {
                if (is_string($orgId) && $orgId !== '') {
                    $orgUsage[$orgId] = ModelFabricOwnerQuota::usage($orgId);
                }
            }

            /** @var array<string, array{connected: bool, admitted: int, discovered: int, nearCap: bool, exhausted: bool, cooling: bool, minHeadroomPct: ?int}> $providerStats */
            $providerStats = [];
            $totalAdmittedModels = 0;
            $totalConnectedProviders = $connectedProviders->count();
            $healthyProviders = 0;

            foreach ($connectedProviders as $provider) {
                $admittedCount = count($providerManager->admittedFreeModels($provider));
                $discoveredCount = is_array($provider->models_cache) ? count($provider->models_cache) : 0;
                $totalAdmittedModels += $admittedCount;

                $usage = $orgUsage[(string) $provider->organization_id][(string) $provider->id] ?? null;
                $pressure = ModelFabricOwnerQuota::pressure($provider, $usage);
                $cooling = ModelFabricGateway::coolingUntil((string) $provider->id) !== null;
                if ($provider->health === 'ok' && ! $cooling) {
                    $healthyProviders++;
                }

                $headroomPct = null;
                foreach ([
                    'hourly' => $provider->hourly_request_cap,
                    'daily' => $provider->daily_request_cap,
                    'monthly' => $provider->monthly_request_cap,
                ] as $window => $cap) {
                    if ($cap !== null && $cap > 0) {
                        $used = $usage[$window] ?? 0;
                        $pct = (int) max(0, min(100, round((($cap - $used) / $cap) * 100)));
                        $headroomPct = $headroomPct === null ? $pct : min($headroomPct, $pct);
                    }
                }

                $preset = (string) $provider->preset;
                if (! isset($providerStats[$preset])) {
                    $providerStats[$preset] = [
                        'connected' => true,
                        'admitted' => 0,
                        'discovered' => 0,
                        'nearCap' => false,
                        'exhausted' => false,
                        'cooling' => false,
                        'minHeadroomPct' => null,
                    ];
                }
                $providerStats[$preset]['admitted'] += $admittedCount;
                $providerStats[$preset]['discovered'] += $discoveredCount;
                $providerStats[$preset]['nearCap'] = $providerStats[$preset]['nearCap'] || $pressure['near'];
                $providerStats[$preset]['exhausted'] = $providerStats[$preset]['exhausted'] || $pressure['exhausted'] !== null;
                $providerStats[$preset]['cooling'] = $providerStats[$preset]['cooling'] || $cooling;
                if ($headroomPct !== null) {
                    $currentMin = $providerStats[$preset]['minHeadroomPct'];
                    $providerStats[$preset]['minHeadroomPct'] = $currentMin === null
                        ? $headroomPct
                        : min($currentMin, $headroomPct);
                }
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
                    if ($stat['cooling']) {
                        $label = sprintf('Connected · %d free · Cooling (shifting)', $stat['admitted']);
                    } elseif ($stat['exhausted']) {
                        $label = sprintf('Connected · %d free · Cap reached (shifted)', $stat['admitted']);
                    } elseif ($stat['nearCap']) {
                        $label = sprintf('Connected · %d free · Near cap (shifting)', $stat['admitted']);
                    } elseif ($stat['minHeadroomPct'] !== null) {
                        $label = sprintf('Connected · %d free · %d%% headroom', $stat['admitted'], $stat['minHeadroomPct']);
                    } else {
                        $label = sprintf('Connected · %d free admitted', $stat['admitted']);
                    }

                    return [
                        'configured' => true,
                        'admittedModels' => $stat['admitted'],
                        'statusLabel' => $label,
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
            $modelfabricDegraded = $totalConnectedProviders > 0 && $healthyProviders === 0;
            $modelfabricStatusLabel = $modelfabricDegraded
                ? sprintf('Degraded · 0/%d providers healthy', $totalConnectedProviders)
                : ($totalAdmittedModels > 0
                    ? sprintf('Active · %d free models (%d/%d healthy)', $totalAdmittedModels, $healthyProviders, $totalConnectedProviders)
                    : ($totalConnectedProviders > 0
                        ? sprintf('Connected · %d providers (needs evidence)', $totalConnectedProviders)
                        : ($modelfabricUrlConfigured ? 'Gateway configured' : 'Not configured')));

            $freeLlmPool = [
                [
                    'priority' => 1,
                    'id' => 'modelfabric',
                    'name' => 'ModelFabric v2 Gateway',
                    'tier' => 'Tier 1',
                    'quota' => 'Pooled zero-cost · 80% pre-limit shift',
                    'privacy' => 'No training',
                    'sensitiveAllowed' => true,
                    'configured' => $modelfabricConfigured,
                    'admittedModels' => $totalAdmittedModels,
                    'statusLabel' => $modelfabricStatusLabel,
                    'notes' => 'Primary internal smart router with proactive headroom shifting before limits hit.',
                ],
                [
                    'priority' => 2,
                    'id' => 'groq',
                    'name' => 'Groq Cloud Free',
                    'tier' => 'Tier 2',
                    'quota' => 'Daily token/req cap · 10-30 RPM',
                    'privacy' => 'No training',
                    'sensitiveAllowed' => true,
                    ...$poolStatus('groq'),
                    'notes' => 'Ultra-fast inference; proactively shifts at 80% of daily/RPM headroom.',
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
                    'notes' => 'Auto-skipped when request is marked sensitive; shifts before daily cap.',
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
                    'notes' => 'Auto-skipped when request is marked sensitive; shifts before daily cap.',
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
                    'id' => 'sambanova',
                    'name' => 'SambaNova Cloud Free',
                    'tier' => 'Tier 2',
                    'quota' => 'Daily free Llama/DeepSeek/Qwen',
                    'privacy' => 'No training',
                    'sensitiveAllowed' => true,
                    ...$poolStatus('sambanova'),
                    'notes' => 'Fast RDU free tier; proactively shifts before daily cap.',
                ],
                [
                    'priority' => 8,
                    'id' => 'cerebras',
                    'name' => 'Cerebras Free Cloud',
                    'tier' => 'Tier 2',
                    'quota' => '1M tok/day · ultra-fast',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('cerebras'),
                    'notes' => 'High-speed free inference; shifts proactively before daily cap.',
                ],
                [
                    'priority' => 9,
                    'id' => 'mistral',
                    'name' => 'Mistral La Plateforme Free',
                    'tier' => 'Tier 2',
                    'quota' => '1B tok/mo · 2 RPM',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('mistral'),
                    'notes' => 'Monthly-capped Experiment tier; shifts proactively before monthly cap.',
                ],
                [
                    'priority' => 10,
                    'id' => 'cohere',
                    'name' => 'Cohere Free Trial',
                    'tier' => 'Tier 2',
                    'quota' => '1,000 req/month · 20 RPM',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('cohere'),
                    'notes' => 'Monthly-capped Trial tier; shifts proactively at 80% monthly usage.',
                ],
                [
                    'priority' => 11,
                    'id' => 'huggingface',
                    'name' => 'Hugging Face Router Free',
                    'tier' => 'Tier 2',
                    'quota' => 'Monthly free inference quota',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('huggingface'),
                    'notes' => 'Multi-model free router; shifts proactively before monthly cap.',
                ],
                [
                    'priority' => 12,
                    'id' => 'kilo-free',
                    'name' => 'Kilo AI Gateway (Keyless)',
                    'tier' => 'Tier 2',
                    'quota' => '200 req/hour shared cap',
                    'privacy' => 'Skips sensitive',
                    'sensitiveAllowed' => false,
                    ...$poolStatus('kilo-free'),
                    'notes' => 'Zero-key public free gateway; shifts proactively at 80% hourly cap.',
                ],
                [
                    'priority' => 13,
                    'id' => 'ollama',
                    'name' => 'Ollama Local Fallback',
                    'tier' => 'Tier 3',
                    'quota' => 'Unlimited local compute',
                    'privacy' => 'Local private',
                    'sensitiveAllowed' => true,
                    'configured' => true,
                    'admittedModels' => 1,
                    'statusLabel' => 'Local fallback ready',
                    'notes' => 'Final private fallback when cloud tiers hit 429 or daily/monthly caps.',
                ],
            ];

            $supremeOrchestrator = [
                'version' => 'v5.1',
                'mode' => 'HUMAN_ON_THE_LOOP_L3_L4',
                'cycleIntervalMinutes' => 5,
                'hourlyAutoRetryCap' => 3,
                'escalationCooldownMinutes' => 30,
                'tiers' => [
                    [
                        'id' => 'A',
                        'label' => 'Tier A · Auto-Observe',
                        'ownerAction' => 'Zero effort',
                        'summary' => '24x7 HTTPS probes, host CPU/RAM/disk, SSL expiry, CI watch, ModelFabric health & quota headroom, and active fleet health.',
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
                    ['id' => 'kmj-kristi', 'name' => 'Kristi AI v5.1', 'host' => 'KMJ-elite', 'role' => 'Supreme Ecosystem Orchestrator & PWA'],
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
