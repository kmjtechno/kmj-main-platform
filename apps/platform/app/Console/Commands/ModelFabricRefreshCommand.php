<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AiModelRequest;
use App\Models\AiProvider;
use App\Services\AiProviders\CooldownProbeService;
use App\Services\AiProviders\ModelFabricAutoSelector;
use App\Services\AiProviders\ModelFabricPresetRules;
use App\Services\AiProviders\ModelFabricRuleApplier;
use App\Services\AiProviders\ProviderManager;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;

/**
 * Keeps model discovery fresh so routes do not silently go stale after 24 hours. It only calls the
 * read-only catalog endpoint (GET /models): no prompt is sent and nothing can be billed.
 * Auto-seeds and renews official zero-spend preset chat rules by default (use --no-auto-admit to skip).
 */
final class ModelFabricRefreshCommand extends Command
{
    protected $signature = 'modelfabric:refresh {--auto-admit : Auto-seed and renew official zero-spend preset chat rules (default on)} {--no-auto-admit : Skip auto-seeding and renewing official zero-spend preset chat rules}';

    protected $description = 'Refresh provider model discovery (read-only), auto-admit free chat presets, and prune old request metadata';

    public function handle(
        ProviderManager $manager,
        ModelFabricRuleApplier $rules,
        ModelFabricAutoSelector $selector,
        ModelFabricPresetRules $presetRules,
    ): int {
        $autoAdmit = ! (bool) $this->option('no-auto-admit');
        $checked = 0;
        $credentialFailures = 0;
        $applied = ['rules' => 0, 'approved' => 0];
        $presetStats = ['created' => 0, 'renewed' => 0];
        $autoReady = 0;
        $autoSelected = 0;
        $recoveredCooldowns = 0;

        foreach (AiProvider::query()->where('enabled', true)->lazyById(100) as $provider) {
            try {
                $manager->test($provider);
            } catch (DecryptException) {
                // A damaged credential must not stop other providers from refreshing.
                // Never print the credential, exception text, or upstream body.
                $provider->health = 'auth_failed';
                $provider->health_checked_at = now();
                $provider->last_error_code = 'credential_decrypt_failed';
                $provider->models_cache = null;
                $provider->models_checked_at = null;
                $provider->rate_limit = ['status' => 'unknown'];
                $provider->save();
                $credentialFailures++;

                continue;
            }
            $checked++;
            if ($provider->health === 'ok') {
                $coolingUntil = Cache::get('modelfabric:cooldown:'.$provider->id);
                if (is_int($coolingUntil) && $coolingUntil > time() && ! CooldownProbeService::isAuthoritativeCooldown($provider->id)) {
                    Cache::forget('modelfabric:cooldown:'.$provider->id);
                    Cache::forget('modelfabric:fail:'.$provider->id);
                    $recoveredCooldowns++;
                }
                if ($autoAdmit) {
                    $seeded = $presetRules->ensureForProvider($provider);
                    $presetStats['created'] += $seeded['created'];
                    $presetStats['renewed'] += $seeded['renewed'];
                }
                $summary = $rules->apply($provider);
                $applied['rules'] += $summary['rules'];
                $applied['approved'] += $summary['approved'];
                $chosen = $selector->reconcile($provider);
                $autoReady += $chosen['admitted'];
                $autoSelected += (int) $chosen['selected'];
            }
        }
        $pruned = AiModelRequest::query()->where('created_at', '<', now()->subDays(90))->delete();
        $authAlerts = count($presetRules->healthAlerts());

        // auto_approved counts ONLY evidence rows from current explicit owner/preset rules;
        // auto_ready includes provider-native verified-free suffix/catalog routes.
        $this->info("MODELFABRIC_REFRESH providers={$checked} rules={$applied['rules']} auto_rules_created={$presetStats['created']} auto_rules_renewed={$presetStats['renewed']} auto_approved={$applied['approved']} auto_ready={$autoReady} auto_selected={$autoSelected} recovered_cooldowns={$recoveredCooldowns} credential_failures={$credentialFailures} auth_alerts={$authAlerts} pruned={$pruned}");

        return self::SUCCESS;
    }
}
