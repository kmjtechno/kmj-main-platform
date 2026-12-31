<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelEvidence;
use App\Models\AiModelRule;
use App\Models\AiProvider;
use App\Models\User;

/**
 * Automated zero-spend preset rule seeding, exact-ID evidence seeding (for short
 * free model names like GLM-5.3 without weakening wildcard fences), expiring-rule
 * renewal, proactive daily/monthly & per-model quota soft-cap seeding (so
 * ModelFabricOwnerQuota shifts traffic at 75%-80% before free limits exhaust),
 * automatic chat+code capability tagging, and secret-free provider attention
 * alerts for ModelFabric across KMJ.
 *
 * Invariants:
 *  - Only allowlist presets with documented free tiers are seeded.
 *  - Never enables paid fallback or overrides an explicitly revoked rule/evidence row.
 *  - Never overwrites an owner-configured hourly/daily/monthly request cap.
 *  - Every wildcard pattern passes ModelFabricRuleApplier::patternError() and excludes NON_CHAT models.
 */
final class ModelFabricPresetRules
{
    public const EXPIRY_DAYS = 29;

    public const RENEWAL_WINDOW_DAYS = 7;

    private const NON_CHAT_EXACT = '/(embed|embedding|tts|whisper|audio|transcrib|speech|image|moderation|guard|rerank|flux|sdxl|dall-e|imagen|veo|sora)/i';

    private const CODING_CAPABLE_PATTERN = '/(coder|codestral|devstral|starcoder|deepseek|qwen3|qwen-3|qwen2\.5-72b|llama-3\.3-70b|llama-4|gpt-oss-120|glm-4|glm-5|kimi-k2|minimax-m[2-9]|gemini-2\.5|gemini-3|command-a|mistral-medium|mistral-large|magistral|nemotron-3)/i';

    /**
     * Pre-vetted official free-tier chat patterns, exact short model IDs, and
     * conservative default daily/monthly soft-shift caps per allowlist preset.
     *
     * @var array<string, array{url: string, note: string, data_handling: string, patterns: list<string>, exact_models?: list<string>, default_daily_cap?: int, default_monthly_cap?: int}>
     */
    public const PRESET_SPECS = [
        'gemini' => [
            'url' => 'https://ai.google.dev/gemini-api/docs/pricing',
            'note' => 'Auto-seeded Google AI Studio free-tier Flash/Gemma chat rule (zero-spend; per-model & daily cap smart-shift enabled).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 1400,
            'patterns' => [
                'models/gemini-2.5-flash*',
                'models/gemini-2.0-flash*',
                'models/gemini-3-flash*',
                'models/gemini-3.5-flash*',
                'models/gemini-3.8-flash*',
                'models/gemini-flash-latest*',
                'models/gemini-flash-lite-latest*',
                'models/gemma-3-*',
                'models/gemma-3n-*',
                'models/gemma-4-*',
            ],
        ],
        'nvidia' => [
            'url' => 'https://build.nvidia.com/explore/discover',
            'note' => 'Auto-seeded NVIDIA NIM free prototyping chat rule (zero-spend; excludes non-chat models).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 800,
            'patterns' => [
                'meta/llama-3.3-*',
                'meta/llama-3.1-*',
                'meta/llama-4-*',
                'qwen/qwen2.5-coder-*',
                'qwen/qwen3-*',
                'qwen/qwen3.*',
                'deepseek-ai/deepseek-v3*',
                'deepseek-ai/deepseek-r1*',
                'moonshotai/kimi-k2*',
                'z-ai/glm-4*',
                'z-ai/glm-5*',
                'openai/gpt-oss-*',
                'google/gemma-3-*',
                'google/gemma-4-*',
                'nvidia/nemotron-3*',
                'nvidia/llama-3.3-*',
                'nvidia/cosmos-reason*',
                'bigcode/starcoder2-*',
                'mistralai/devstral-*',
                'mistralai/codestral-*',
                'mistralai/mistral-*',
                'mistralai/magistral-*',
                'minimaxai/minimax-m*',
            ],
        ],
        'huggingface' => [
            'url' => 'https://huggingface.co/docs/inference-providers/pricing',
            'note' => 'Auto-seeded Hugging Face router free-tier chat rule (zero-spend; excludes non-chat models).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 200,
            'patterns' => [
                'Qwen/Qwen2.5-72B-*',
                'Qwen/Qwen2.5-Coder-*',
                'Qwen/Qwen3-14B*',
                'Qwen/Qwen3-32B*',
                'Qwen/Qwen3-235B-*',
                'Qwen/Qwen3-Coder-*',
                'Qwen/Qwen3.5-*',
                'Qwen/Qwen3-Next-*',
                'meta-llama/Llama-3.3-*',
                'meta-llama/Llama-3.1-*',
                'meta-llama/Llama-4-*',
                'deepseek-ai/DeepSeek-R1*',
                'deepseek-ai/DeepSeek-V3*',
                'zai-org/GLM-4*',
                'zai-org/GLM-5*',
                'moonshotai/Kimi-K2*',
                'google/gemma-3-*',
                'google/gemma-4-*',
                'openai/gpt-oss-*',
                'CohereLabs/c4ai-command-*',
                'LiquidAI/LFM*',
                'mistralai/Devstral-*',
                'mistralai/Mistral-Small-*',
                'mistralai/Magistral-*',
                'MiniMaxAI/MiniMax-M*',
                'nvidia/Llama-3.3-*',
                'nvidia/NVIDIA-Nemotron-*',
            ],
        ],
        'cohere' => [
            'url' => 'https://docs.cohere.com/docs/rate-limits',
            'note' => 'Auto-seeded Cohere evaluation/free-tier chat rule (zero-spend; monthly 1000-call smart-shift cap enabled).',
            'data_handling' => 'may_train',
            'default_monthly_cap' => 900,
            'patterns' => [
                'command-a-03-*',
                'command-a-reasoning-*',
                'command-a-vision-*',
                'command-r-plus-*',
                'command-r-08-*',
                'c4ai-aya-expanse-*',
            ],
        ],
        'groq' => [
            'url' => 'https://console.groq.com/docs/rate-limits',
            'note' => 'Auto-seeded Groq free-tier no-train chat rule (zero-spend; per-model daily quota smart-shift enabled).',
            'data_handling' => 'no-training-documented',
            'default_daily_cap' => 900,
            'patterns' => [
                'llama-3.3-70b-*',
                'llama-3.1-8b-*',
                'openai/gpt-oss-*',
                'qwen/qwen3*',
                'meta-llama/llama-4-*',
                'moonshotai/kimi-k2*',
            ],
        ],
        'cerebras' => [
            'url' => 'https://inference-docs.cerebras.ai/rate-limits',
            'note' => 'Auto-seeded Cerebras free-tier chat rule (zero-spend; daily quota smart-shift enabled).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 500,
            'patterns' => [
                'llama-3.3-70b*',
                'llama3.1-8b*',
                'qwen-3-32b*',
                'qwen-3-235b*',
                'gpt-oss-120b*',
                'zai-glm-4.*',
            ],
        ],
        'mistral' => [
            'url' => 'https://docs.mistral.ai/getting-started/models/models_overview/',
            'note' => 'Auto-seeded Mistral free-tier chat rule (zero-spend; daily quota smart-shift enabled).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 500,
            'patterns' => [
                'mistral-small-*',
                'mistral-medium-*',
                'magistral-small-*',
                'ministral-*',
                'codestral-*',
                'devstral-small*',
                'devstral-medium*',
                'devstral-2*',
                'magistral-medium-*',
                'mistral-large-*',
                'pixtral-12b*',
                'open-mistral-*',
            ],
        ],
        'sambanova' => [
            'url' => 'https://docs.sambanova.ai/docs/en/models/rate-limits',
            'note' => 'Auto-seeded SambaNova free-tier chat rule (zero-spend; per-model 20-RPD smart-shift cap enabled across sibling models).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 90,
            'patterns' => [
                'MiniMax-M3*',
                'gemma-4-31B*',
                'gpt-oss-120*',
                'Meta-Llama-3.3-*',
                'Meta-Llama-3.1-*',
                'DeepSeek-R1*',
                'DeepSeek-V3*',
                'Qwen3-32B-*',
            ],
            'exact_models' => [
                'GLM-5.3',
            ],
        ],
    ];

    /**
     * Conservative per-model daily soft cap for free-tier models with per-model limits.
     * ModelFabricOwnerQuota::modelPressure() shifts traffic away at 75% BEFORE exhaustion.
     */
    public static function modelDailyCap(string $preset, string $model): ?int
    {
        $normalized = strtolower($model);

        return match ($preset) {
            'sambanova' => 18,
            'openrouter' => str_ends_with($normalized, ':free') ? 45 : null,
            'gemini' => match (true) {
                str_contains($normalized, 'gemma-3') || str_contains($normalized, 'gemma-4') => 1000,
                str_contains($normalized, 'flash-lite') => 900,
                default => 200,
            },
            'groq' => str_contains($normalized, '8b') ? 10000 : 900,
            'huggingface' => 150,
            'nvidia' => 300,
            'mistral' => 400,
            'cerebras' => 450,
            'cohere' => 100,
            default => null,
        };
    }

    /**
     * Determine capabilities for an auto-seeded rule pattern or exact model ID.
     * Coding-capable models receive ['chat', 'code'] so ModelFabricRouter admits
     * them for coding workloads without manual per-rule editing.
     *
     * @return list<string>
     */
    public static function capabilitiesForPattern(string $patternOrModel): array
    {
        if (preg_match(self::CODING_CAPABLE_PATTERN, $patternOrModel) === 1) {
            return ['chat', 'code'];
        }

        return ['chat'];
    }

    /**
     * Ensure official zero-spend preset rules, exact short-ID evidence rows, and
     * conservative daily/monthly soft-shift caps exist and are renewed before expiry.
     *
     * @return array{created: int, renewed: int, skipped: bool}
     */
    public function ensureForProvider(AiProvider $provider, ?int $actorUserId = null): array
    {
        if (! $provider->enabled || $provider->health !== 'ok' || ! is_array($provider->models_cache) || $provider->models_cache === []) {
            return ['created' => 0, 'renewed' => 0, 'skipped' => true];
        }

        $spec = self::PRESET_SPECS[$provider->preset] ?? null;
        if ($spec === null) {
            return ['created' => 0, 'renewed' => 0, 'skipped' => true];
        }

        $attestedBy = $actorUserId ?? $provider->created_by ?? User::query()->where('is_platform_owner', true)->value('id');
        if (! is_int($attestedBy) || $attestedBy <= 0) {
            return ['created' => 0, 'renewed' => 0, 'skipped' => true];
        }

        // Auto-seed conservative daily/monthly caps ONLY when not yet configured
        // by the owner (plus auto-upgrade legacy SambaNova 18-call provider cap to 90
        // now that per-model 18-RPD caps enforce each sibling model individually).
        $capUpdated = false;
        if (isset($spec['default_daily_cap'])) {
            $isLegacySambaNovaCap = $provider->preset === 'sambanova' && $provider->daily_request_cap === 18;
            if ($provider->daily_request_cap === null || $isLegacySambaNovaCap) {
                $provider->daily_request_cap = $spec['default_daily_cap'];
                $capUpdated = true;
            }
        }
        if (isset($spec['default_monthly_cap']) && $provider->monthly_request_cap === null) {
            $provider->monthly_request_cap = $spec['default_monthly_cap'];
            $capUpdated = true;
        }
        if ($capUpdated) {
            $provider->save();
        }

        $created = 0;
        $renewed = 0;
        $now = now();
        $renewBefore = $now->copy()->addDays(self::RENEWAL_WINDOW_DAYS);
        $newExpiry = $now->copy()->addDays(self::EXPIRY_DAYS);

        foreach ($spec['patterns'] as $pattern) {
            if (ModelFabricRuleApplier::patternError($pattern) !== null) {
                continue;
            }
            if (ModelFabricRuleApplier::matches($pattern, $provider->models_cache) === []) {
                continue;
            }

            $desiredCapabilities = self::capabilitiesForPattern($pattern);
            $existing = AiModelRule::query()
                ->where('ai_provider_id', $provider->id)
                ->where('model_pattern', $pattern)
                ->first();

            if ($existing instanceof AiModelRule) {
                // An explicitly revoked rule always wins over automation.
                if ($existing->revoked_at !== null) {
                    continue;
                }
                $needsHandlingUpgrade = $existing->data_handling === 'no_training' && $spec['data_handling'] === 'no-training-documented';
                $existingCaps = is_array($existing->capabilities) ? $existing->capabilities : ['chat'];
                $needsCapabilityUpgrade = in_array('code', $desiredCapabilities, true) && ! in_array('code', $existingCaps, true);
                if ($existing->expires_at->lessThanOrEqualTo($renewBefore) || $needsHandlingUpgrade || $needsCapabilityUpgrade) {
                    $existing->attested_at = $now;
                    $existing->expires_at = $newExpiry;
                    if ($needsHandlingUpgrade) {
                        $existing->data_handling = $spec['data_handling'];
                    }
                    if ($needsCapabilityUpgrade) {
                        $existing->capabilities = array_values(array_unique([...$existingCaps, 'code']));
                    }
                    $existing->save();
                    $renewed++;
                }

                continue;
            }

            AiModelRule::query()->create([
                'organization_id' => $provider->organization_id,
                'ai_provider_id' => $provider->id,
                'model_pattern' => $pattern,
                'price_evidence_url' => $spec['url'],
                'price_evidence_note' => $spec['note'],
                'data_handling' => $spec['data_handling'],
                'capabilities' => $desiredCapabilities,
                'attested_by' => $attestedBy,
                'attested_at' => $now,
                'expires_at' => $newExpiry,
                'revoked_at' => null,
            ]);
            $created++;
        }

        // Exact short model IDs (e.g. SambaNova "GLM-5.3") are seeded directly as
        // verified AiModelEvidence rows without weakening wildcard MIN_LITERAL_PREFIX.
        foreach ($spec['exact_models'] ?? [] as $exactModel) {
            if (! in_array($exactModel, $provider->models_cache, true)) {
                continue;
            }
            if (preg_match(self::NON_CHAT_EXACT, $exactModel) === 1) {
                continue;
            }

            $desiredCapabilities = self::capabilitiesForPattern($exactModel);
            $existingEvidence = AiModelEvidence::query()
                ->where('ai_provider_id', $provider->id)
                ->where('model_id', $exactModel)
                ->first();

            if ($existingEvidence instanceof AiModelEvidence) {
                if ($existingEvidence->revoked_at !== null) {
                    continue;
                }
                $existingCaps = is_array($existingEvidence->capabilities) ? $existingEvidence->capabilities : ['chat'];
                $needsCapabilityUpgrade = in_array('code', $desiredCapabilities, true) && ! in_array('code', $existingCaps, true);
                if ($existingEvidence->expires_at->lessThanOrEqualTo($renewBefore) || $needsCapabilityUpgrade) {
                    $existingEvidence->verified_at = $now;
                    $existingEvidence->expires_at = $newExpiry;
                    if ($needsCapabilityUpgrade) {
                        $existingEvidence->capabilities = array_values(array_unique([...$existingCaps, 'code']));
                    }
                    $existingEvidence->save();
                    $renewed++;
                }

                continue;
            }

            AiModelEvidence::query()->create([
                'organization_id' => $provider->organization_id,
                'ai_provider_id' => $provider->id,
                'model_id' => $exactModel,
                'cost_class' => 'free',
                'price_evidence_url' => $spec['url'],
                'price_evidence_note' => $spec['note'],
                'data_handling' => $spec['data_handling'],
                'capabilities' => $desiredCapabilities,
                'verified_by' => $attestedBy,
                'verified_at' => $now,
                'expires_at' => $newExpiry,
                'revoked_at' => null,
            ]);
            $created++;
        }

        return ['created' => $created, 'renewed' => $renewed, 'skipped' => false];
    }

    /**
     * Secret-free reconnect / attention alert list for enabled providers that cannot serve traffic.
     *
     * @return list<array{id: string, name: string, preset: string, health: string, error: ?string, action: string}>
     */
    public function healthAlerts(): array
    {
        $alerts = [];
        $providers = AiProvider::query()
            ->where('enabled', true)
            ->whereIn('health', ['auth_failed', 'blocked', 'error'])
            ->orderBy('name')
            ->get();

        foreach ($providers as $provider) {
            $action = match ($provider->health) {
                'auth_failed' => 'Reconnect or rotate API token in /operator/modelfabric',
                'blocked' => 'Provider is retired or blocked by policy',
                default => 'Check provider status and retry Recheck models',
            };

            $alerts[] = [
                'id' => (string) $provider->id,
                'name' => (string) $provider->name,
                'preset' => (string) $provider->preset,
                'health' => (string) $provider->health,
                'error' => $provider->last_error_code,
                'action' => $action,
            ];
        }

        return $alerts;
    }
}
