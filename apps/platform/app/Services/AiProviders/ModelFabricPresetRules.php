<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelRule;
use App\Models\AiProvider;
use App\Models\User;

/**
 * Automated zero-spend preset rule seeding, expiring-rule renewal, proactive
 * daily/monthly quota soft-cap seeding (so ModelFabricOwnerQuota shifts traffic
 * at 80% before free limits exhaust), and secret-free provider attention alerts
 * for ModelFabric across the KMJ ecosystem.
 *
 * Invariants:
 *  - Only allowlist presets with documented free tiers are seeded.
 *  - Never enables paid fallback or overrides an explicitly revoked rule/evidence row.
 *  - Never overwrites an owner-configured hourly/daily/monthly request cap.
 *  - Every pattern passes ModelFabricRuleApplier::patternError() and excludes NON_CHAT models.
 */
final class ModelFabricPresetRules
{
    public const EXPIRY_DAYS = 29;

    public const RENEWAL_WINDOW_DAYS = 7;

    /**
     * Pre-vetted official free-tier chat patterns and conservative default
     * daily/monthly soft-shift caps per allowlist preset.
     *
     * @var array<string, array{url: string, note: string, data_handling: string, patterns: list<string>, default_daily_cap?: int, default_monthly_cap?: int}>
     */
    public const PRESET_SPECS = [
        'gemini' => [
            'url' => 'https://ai.google.dev/gemini-api/docs/pricing',
            'note' => 'Auto-seeded Google AI Studio free-tier Flash/Gemma chat rule (zero-spend; daily cap smart-shift enabled).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 1400,
            'patterns' => [
                'models/gemini-2.5-flash*',
                'models/gemini-2.0-flash*',
                'models/gemini-3-flash*',
                'models/gemini-3.5-flash*',
                'models/gemini-3.8-flash*',
                'models/gemma-3-*',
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
                'qwen/qwen2.5-coder-*',
                'google/gemma-3-*',
                'nvidia/nemotron-3*',
                'nvidia/cosmos-reason*',
                'bigcode/starcoder2-*',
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
                'Qwen/Qwen3-235B-*',
                'CohereLabs/c4ai-command-*',
                'LiquidAI/LFM*',
            ],
        ],
        'cohere' => [
            'url' => 'https://docs.cohere.com/docs/rate-limits',
            'note' => 'Auto-seeded Cohere evaluation/free-tier chat rule (zero-spend; monthly 1000-call smart-shift cap enabled).',
            'data_handling' => 'may_train',
            'default_monthly_cap' => 900,
            'patterns' => ['command-a-03-*', 'command-r-plus-*', 'command-r-08-*'],
        ],
        'groq' => [
            'url' => 'https://console.groq.com/docs/rate-limits',
            'note' => 'Auto-seeded Groq free-tier no-train chat rule (zero-spend; daily quota smart-shift enabled).',
            'data_handling' => 'no_training',
            'default_daily_cap' => 900,
            'patterns' => [
                'llama-3.3-70b-*',
                'llama-3.1-8b-*',
                'openai/gpt-oss-*',
                'qwen/qwen3*',
                'meta-llama/llama-4-*',
            ],
        ],
        'cerebras' => [
            'url' => 'https://inference-docs.cerebras.ai/rate-limits',
            'note' => 'Auto-seeded Cerebras free-tier chat rule (zero-spend; daily quota smart-shift enabled).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 500,
            'patterns' => ['llama-3.3-70b*', 'llama3.1-8b*', 'qwen-3-*'],
        ],
        'mistral' => [
            'url' => 'https://docs.mistral.ai/getting-started/models/models_overview/',
            'note' => 'Auto-seeded Mistral free-tier chat rule (zero-spend; daily quota smart-shift enabled).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 500,
            'patterns' => [
                'mistral-small-*',
                'ministral-*',
                'codestral-*',
                'devstral-*',
                'open-mistral-*',
            ],
        ],
        'sambanova' => [
            'url' => 'https://docs.sambanova.ai/docs/en/models/rate-limits',
            'note' => 'Auto-seeded SambaNova free-tier chat rule (zero-spend; daily 20-RPD smart-shift cap enabled).',
            'data_handling' => 'may_train',
            'default_daily_cap' => 18,
            'patterns' => [
                'MiniMax-M3*',
                'gemma-4-31B*',
                'gpt-oss-120*',
                'Meta-Llama-3.3-*',
                'Meta-Llama-3.1-*',
            ],
        ],
    ];

    /**
     * Ensure official zero-spend preset rules and conservative daily/monthly
     * soft-shift caps exist and are renewed before expiry for one provider.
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
        // by the owner, so ModelFabricOwnerQuota proactively shifts at 80% before
        // daily/monthly free-tier limits exhaust.
        $capUpdated = false;
        if (isset($spec['default_daily_cap']) && $provider->daily_request_cap === null) {
            $provider->daily_request_cap = $spec['default_daily_cap'];
            $capUpdated = true;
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

            $existing = AiModelRule::query()
                ->where('ai_provider_id', $provider->id)
                ->where('model_pattern', $pattern)
                ->first();

            if ($existing instanceof AiModelRule) {
                // An explicitly revoked rule always wins over automation.
                if ($existing->revoked_at !== null) {
                    continue;
                }
                if ($existing->expires_at->lessThanOrEqualTo($renewBefore)) {
                    $existing->attested_at = $now;
                    $existing->expires_at = $newExpiry;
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
                'capabilities' => ['chat'],
                'attested_by' => $attestedBy,
                'attested_at' => $now,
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
