<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelRule;
use App\Models\AiProvider;
use App\Models\OperatorActionAudit;

/**
 * Curated official zero-spend chat pattern presets for allowlist providers.
 *
 * Invariants:
 *  - Every pattern must pass ModelFabricRuleApplier::patternError() (literal prefix >= 10 chars).
 *  - Rules are created only when at least one discovered non-chat-filtered model matches.
 *  - A revoked rule is never revived or replaced by preset auto-admission.
 *  - Expiring non-revoked rules within RENEW_BEFORE_DAYS are auto-renewed up to PRESET_VALID_DAYS.
 *  - Non-allowlist providers and unhealthy/stale-catalog providers are skipped.
 */
final class ModelFabricPresetRules
{
    public const PRESET_VALID_DAYS = 30;

    public const RENEW_BEFORE_DAYS = 7;

    /** @var array<string, array{evidence_url: string, data_handling: string, note: string, patterns: list<string>}> */
    private const PRESETS = [
        'gemini' => [
            'evidence_url' => 'https://ai.google.dev/pricing',
            'data_handling' => 'may_train',
            'note' => 'Official Google Gemini free-tier chat models (skip sensitive prompts).',
            'patterns' => [
                'models/gemini-2.5-flash*',
                'models/gemini-2.0-flash*',
            ],
        ],
        'nvidia' => [
            'evidence_url' => 'https://build.nvidia.com/explore/discover',
            'data_handling' => 'may_train',
            'note' => 'Official NVIDIA NIM free prototyping chat models (skip sensitive prompts).',
            'patterns' => [
                'meta/llama-3.3-70b*',
                'meta/llama-3.1-8b*',
                'nvidia/llama-3.1-nemotron*',
                'qwen/qwen2.5-coder*',
            ],
        ],
        'cohere' => [
            'evidence_url' => 'https://cohere.com/pricing',
            'data_handling' => 'unknown',
            'note' => 'Official Cohere evaluation free-tier chat models.',
            'patterns' => [
                'command-r-plus*',
                'command-a-03-*',
            ],
        ],
        'groq' => [
            'evidence_url' => 'https://console.groq.com/docs/rate-limits',
            'data_handling' => 'no_training',
            'note' => 'Official Groq free-tier Llama chat models.',
            'patterns' => [
                'llama-3.3-70b*',
                'llama-3.1-8b*',
            ],
        ],
        'cerebras' => [
            'evidence_url' => 'https://www.cerebras.ai/pricing',
            'data_handling' => 'no_training',
            'note' => 'Official Cerebras free-tier Llama chat models.',
            'patterns' => [
                'llama-3.3-70b*',
                'llama3.1-8b*',
            ],
        ],
        'mistral' => [
            'evidence_url' => 'https://mistral.ai/technology/#pricing',
            'data_handling' => 'unknown',
            'note' => 'Official Mistral free-tier small chat models.',
            'patterns' => [
                'mistral-small*',
                'open-mistral-*',
            ],
        ],
    ];

    public function __construct(
        private readonly ProviderManager $manager,
        private readonly ModelFabricRuleApplier $applier,
    ) {}

    /** @return array<string, array{evidence_url: string, data_handling: string, note: string, patterns: list<string>}> */
    public static function catalog(): array
    {
        return self::PRESETS;
    }

    /**
     * Ensures preset zero-spend chat rules exist and renews expiring non-revoked rules
     * for the given healthy allowlist provider, then applies rules to create evidence rows.
     *
     * @return array{created: int, renewed: int, skipped_revoked: int, skipped_no_match: int, approved: int}
     */
    public function syncProvider(AiProvider $provider): array
    {
        $summary = [
            'created' => 0,
            'renewed' => 0,
            'skipped_revoked' => 0,
            'skipped_no_match' => 0,
            'approved' => 0,
        ];

        $presetConfig = self::PRESETS[$provider->preset] ?? null;
        if ($presetConfig === null || ! $provider->enabled || $provider->health !== 'ok') {
            return $summary;
        }
        if ($provider->models_checked_at === null || $provider->models_checked_at->lt(now()->subHours(24))) {
            return $summary;
        }
        if (($this->manager->presets()[$provider->preset]['free_tier'] ?? 'none') !== 'allowlist') {
            return $summary;
        }

        /** @var list<string> $models */
        $models = is_array($provider->models_cache) ? array_values(array_filter($provider->models_cache, 'is_string')) : [];
        if ($models === []) {
            return $summary;
        }

        $now = now();
        $expiresAt = $now->copy()->addDays(self::PRESET_VALID_DAYS);
        $renewThreshold = $now->copy()->addDays(self::RENEW_BEFORE_DAYS);
        $changed = false;

        foreach ($presetConfig['patterns'] as $pattern) {
            if (ModelFabricRuleApplier::patternError($pattern) !== null) {
                continue;
            }

            $existing = AiModelRule::query()
                ->where('ai_provider_id', $provider->id)
                ->where('model_pattern', $pattern)
                ->first();

            if ($existing instanceof AiModelRule) {
                if ($existing->revoked_at !== null) {
                    $summary['skipped_revoked']++;

                    continue;
                }
                if ($existing->expires_at->lessThanOrEqualTo($renewThreshold)) {
                    $existing->attested_at = $now;
                    $existing->expires_at = $expiresAt;
                    $existing->save();
                    $summary['renewed']++;
                    $changed = true;
                }

                continue;
            }

            $matched = ModelFabricRuleApplier::matches($pattern, $models);
            if ($matched === [] || count($matched) > ModelFabricRuleApplier::MAX_MATCHES) {
                $summary['skipped_no_match']++;

                continue;
            }

            AiModelRule::query()->create([
                'organization_id' => $provider->organization_id,
                'ai_provider_id' => $provider->id,
                'model_pattern' => $pattern,
                'price_evidence_url' => $presetConfig['evidence_url'],
                'price_evidence_note' => $presetConfig['note'],
                'data_handling' => $presetConfig['data_handling'],
                'capabilities' => ['chat'],
                'attested_by' => $provider->created_by,
                'attested_at' => $now,
                'expires_at' => $expiresAt,
            ]);
            $summary['created']++;
            $changed = true;
        }

        if ($changed) {
            OperatorActionAudit::query()->create([
                'actor_user_id' => $provider->created_by,
                'action' => 'model_fabric.preset_rule_synced',
                'outcome' => 'saved',
                'metadata' => [
                    'provider' => $provider->name,
                    'preset' => $provider->preset,
                    'created' => $summary['created'],
                    'renewed' => $summary['renewed'],
                    'paid_inference_enabled' => false,
                ],
            ]);
        }

        $applied = $this->applier->apply($provider);
        $summary['approved'] = $applied['approved'];

        return $summary;
    }

    /**
     * Secret-free summary of enabled providers currently in auth_failed state.
     *
     * @return list<array{id: string, name: string, preset: string, error_code: string, checked_at: ?string}>
     */
    public function authFailureAlerts(): array
    {
        $alerts = [];
        $failed = AiProvider::query()
            ->where('enabled', true)
            ->where('health', 'auth_failed')
            ->orderBy('preset')
            ->orderBy('name')
            ->get(['id', 'name', 'preset', 'last_error_code', 'health_checked_at']);

        foreach ($failed as $provider) {
            $alerts[] = [
                'id' => (string) $provider->id,
                'name' => (string) $provider->name,
                'preset' => (string) $provider->preset,
                'error_code' => (string) ($provider->last_error_code ?? 'auth_failed'),
                'checked_at' => $provider->health_checked_at?->toIso8601String(),
            ];
        }

        return $alerts;
    }
}
