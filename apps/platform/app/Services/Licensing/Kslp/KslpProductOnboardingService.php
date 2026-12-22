<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use App\Services\Licensing\ProductLicenseProfileRegistry;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;

final class KslpProductOnboardingService
{
    /** @var list<array{code: string, name: string, order: int}> */
    public const DEFAULT_PLANS = [
        ['code' => 'Personal_Free', 'name' => 'Personal Free', 'order' => 1],
        ['code' => 'Trial', 'name' => 'Trial', 'order' => 2],
        ['code' => 'Professional', 'name' => 'Professional', 'order' => 3],
        ['code' => 'Business', 'name' => 'Business', 'order' => 4],
        ['code' => 'Enterprise', 'name' => 'Enterprise', 'order' => 5],
    ];

    public function __construct(
        private readonly KslpManagedKeyService $keys,
        private readonly ProductLicenseProfileRegistry $profiles,
    ) {}

    public static function productIdForSlug(string $slug): string
    {
        return match (strtolower(trim($slug))) {
            'omnidesk', 'kmj-omnidesk' => 'KMJ_OMNIDESK',
            'codebridge', 'kmj-codebridge' => 'KMJ_CODEBRIDGE',
            'cinecore', 'kmj-cinecore' => 'KMJ_CINECORE',
            'calibration-studio', 'kmj-calibration-studio', 'calibration' => 'KMJ_CALIBRATION_STUDIO',
            'cloudos', 'kmj-cloudos' => 'KMJ_CLOUDOS',
            'autonomous-ide', 'kmj-autonomous-ide' => 'KMJ_AUTONOMOUS_IDE',
            default => KslpManagedKeyService::normalizeProductId($slug),
        };
    }

    /**
     * One-click automatic product licensing onboarding:
     * 1. Publishes an active Ed25519 KSLP signing key if none exists,
     * 2. Enables licensing_enabled (Licensing control) on the product,
     * 3. Seeds default plans (Personal_Free, Trial, Professional, Business, Enterprise) if missing.
     *
     * @return array<string, mixed>
     */
    public function enableForProduct(string $productSlug): array
    {
        $product = Product::query()->where('slug', $productSlug)->first();
        if (! $product instanceof Product) {
            throw new DomainException('KSLP_PRODUCT_NOT_FOUND');
        }

        $productId = self::productIdForSlug((string) $product->getAttribute('slug'));

        return DB::transaction(function () use ($product, $productId): array {
            // Serialize repeated onboarding without replacing existing policy or key.
            $product = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $keyCreated = false;
            $activeKid = null;

            if (! $this->keys->hasActiveKey($productId)) {
                $generated = $this->keys->generateAndPublish($productId, false);
                $keyCreated = true;
                $activeKid = (string) $generated['kid'];
            } else {
                $existing = DB::table('kslp_signing_keys')
                    ->where('purpose', 'license')
                    ->where('product_id', $productId)
                    ->where('status', 'active')
                    ->whereNull('revoked_at')
                    ->orderByDesc('created_at')
                    ->first(['kid']);
                $activeKid = $existing ? (string) $existing->kid : null;
            }

            if (! (bool) $product->getAttribute('licensing_enabled')) {
                $product->forceFill(['licensing_enabled' => true])->save();
            }

            $profile = $this->profiles->forSlug((string) $product->getAttribute('slug'));
            if ($profile !== null && Schema::hasTable('entitlement_policies')) {
                $hasPolicy = EntitlementPolicy::query()
                    ->where('product_id', $product->getKey())
                    ->where('capability', $profile->capability)
                    ->where('status', 'active')
                    ->exists();
                if (! $hasPolicy) {
                    $code = strtolower(str_replace('_', '-', substr($productId, 4))).'.default';
                    // Codes are globally unique. Never resurrect or silently
                    // repoint a conflicting policy belonging to another product.
                    if (EntitlementPolicy::query()->where('code', $code)->exists()) {
                        throw new DomainException('KSLP_PRODUCT_POLICY_CONFLICT');
                    }
                    EntitlementPolicy::query()->create([
                        'product_id' => $product->getKey(),
                        'code' => $code,
                        'capability' => $profile->capability,
                        'status' => 'active',
                    ]);
                }
            }

            $plansSeeded = 0;
            if (Schema::hasTable('kslp_product_plans')) {
                $now = now();
                foreach (self::DEFAULT_PLANS as $plan) {
                    $exists = DB::table('kslp_product_plans')
                        ->where('product_slug', (string) $product->getAttribute('slug'))
                        ->where('plan_code', $plan['code'])
                        ->exists();
                    if (! $exists) {
                        DB::table('kslp_product_plans')->insert([
                            'id' => (string) Str::uuid(),
                            'product_slug' => (string) $product->getAttribute('slug'),
                            'product_id' => $productId,
                            'plan_code' => $plan['code'],
                            'display_name' => $plan['name'],
                            'sort_order' => $plan['order'],
                            'is_active' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $plansSeeded++;
                    }
                }
            }

            return [
                'product_slug' => (string) $product->getAttribute('slug'),
                'product_id' => $productId,
                'licensing_enabled' => true,
                'key_created' => $keyCreated,
                'active_kid' => $activeKid,
                'plans_seeded' => $plansSeeded,
            ];
        }, 3);
    }

    /** @return array<string, list<string>> */
    public function seededPlansBySlug(): array
    {
        if (! Schema::hasTable('kslp_product_plans')) {
            return [];
        }

        $grouped = [];
        $rows = DB::table('kslp_product_plans')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['product_slug', 'plan_code']);
        foreach ($rows as $row) {
            $slug = (string) $row->product_slug;
            $grouped[$slug][] = (string) $row->plan_code;
        }

        return $grouped;
    }
}
