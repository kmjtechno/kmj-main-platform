<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiProvider;

/**
 * Selects the provider's already admitted free models after a fresh catalog
 * check and current owner-approved family rules. No inference, account grant,
 * approval of unknown-price models, consent or new provider is created here.
 *
 * The gateway itself routes over ALL eligible models; the provider's five
 * persisted fallbacks are a one-click UX preference, not a routing ceiling.
 */
final class ModelFabricAutoSelector
{
    public function __construct(
        private readonly ProviderManager $manager,
        private readonly ?ModelCatalog $catalog = null,
    ) {}

    /** @return array{admitted: int, selected: bool, cleared: bool} */
    public function reconcile(AiProvider $provider): array
    {
        // A disabled/unhealthy provider remains untouched: never turn it on
        // or represent old cached model ids as newly verified.
        if (! $provider->enabled || $provider->health !== 'ok') {
            return ['admitted' => 0, 'selected' => false, 'cleared' => false];
        }

        $free = $this->manager->admittedFreeModels($provider);
        $ranked = $this->rankByCapability($free);
        $previousDefault = $provider->default_model;
        $previousFallbacks = $provider->fallback_models ?? [];
        $selected = false;
        $cleared = false;

        // Never silently restore revoked, expired, paid, non-discovered or
        // cross-account old defaults after the zero-cost evidence changes.
        if ($previousDefault !== null && ! in_array($previousDefault, $free, true)) {
            $provider->default_model = null;
            $cleared = true;
        }

        $validFallbacks = array_values(array_unique(array_filter(
            $previousFallbacks,
            static fn (mixed $model): bool => is_string($model) && in_array($model, $free, true) && $model !== $provider->default_model,
        )));
        $validFallbacks = array_slice($validFallbacks, 0, 5);
        if ($validFallbacks !== $previousFallbacks) {
            $provider->fallback_models = $validFallbacks;
            $cleared = true;
        }

        // First successful connect and expired/revoked default recovery:
        // choose only verified-free routes ranked by ModelCatalog tier. If an
        // owner's existing selection is still admitted, leave it unchanged.
        if ($provider->default_model === null && $ranked !== []) {
            $provider->default_model = $ranked[0];
            $selected = true;
            // Existing manually selected fallbacks, if any, are preserved.
            if ($validFallbacks === []) {
                $provider->fallback_models = array_slice(
                    array_values(array_filter($ranked, static fn (string $model): bool => $model !== $provider->default_model)),
                    0, 5,
                );
            }
        }

        if ($selected || $cleared) {
            $provider->save();
        }

        return ['admitted' => count($free), 'selected' => $selected, 'cleared' => $cleared];
    }

    /**
     * @param  list<string>  $models
     * @return list<string>
     */
    private function rankByCapability(array $models): array
    {
        if (count($models) <= 1) {
            return $models;
        }
        $catalog = $this->catalog ?? new ModelCatalog;
        $indexed = [];
        foreach ($models as $idx => $model) {
            $info = $catalog->info($model);
            $indexed[] = [
                'model' => $model,
                'tier' => $info['tier'],
                'coding' => $info['coding'] ? 1 : 0,
                'idx' => $idx,
            ];
        }
        usort($indexed, static fn (array $a, array $b): int => [$b['tier'], $b['coding'], $a['idx']] <=> [$a['tier'], $a['coding'], $b['idx']]);

        return array_map(static fn (array $row): string => $row['model'], $indexed);
    }
}
