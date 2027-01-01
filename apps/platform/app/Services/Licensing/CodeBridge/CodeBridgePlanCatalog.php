<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

/**
 * Canonical KMJ CodeBridge commercial plan catalog with INR/USD reference pricing,
 * resource limits, fail-closed checkout rail metadata, and KSLP plan mapping.
 *
 * Strictly aligned with kmj-codebridge docs/PRICING.md (Community 10,000 calls/mo,
 * 1 device/project/job; Solo Pro INR 1,299/yr & USD 35/yr, 250,000 calls/mo;
 * HyperSpeed Team 1,000,000 calls/seat/mo, min 3 seats; Business custom).
 * Self-hosted Apache-2.0 usage remains unmetered. Live hosted checkout remains
 * fail-closed until payment gateway merchant approval and metering are active.
 */
final class CodeBridgePlanCatalog
{
    /** @var array<string, string> */
    private const COMMERCIAL_TO_KSLP = [
        'community' => 'trial',
        'pro' => 'professional',
        'team' => 'business',
        'business' => 'enterprise',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            [
                'id' => 'community',
                'label' => 'Community',
                'monthly_calls' => 10000,
                'monthly_price_inr' => 0,
                'annual_price_inr' => 0,
                'monthly_price_usd' => 0.0,
                'annual_price_usd' => 0.0,
                'per_user' => false,
                'custom_pricing' => false,
                'kslp_plan' => self::COMMERCIAL_TO_KSLP['community'],
                'limits' => [
                    'devices' => 1,
                    'projects' => 1,
                    'concurrent_jobs' => 1,
                ],
            ],
            [
                'id' => 'pro',
                'label' => 'Solo Pro',
                'monthly_calls' => 250000,
                'monthly_price_inr' => 149,
                'annual_price_inr' => 1299,
                'monthly_price_usd' => 3.99,
                'annual_price_usd' => 35.0,
                'per_user' => false,
                'custom_pricing' => false,
                'kslp_plan' => self::COMMERCIAL_TO_KSLP['pro'],
                'limits' => [
                    'devices' => 5,
                    'projects' => 25,
                    'concurrent_jobs' => 4,
                ],
            ],
            [
                'id' => 'team',
                'label' => 'HyperSpeed Team',
                'monthly_calls' => 1000000,
                'monthly_price_inr' => 399,
                'annual_price_inr' => 3990,
                'monthly_price_usd' => 6.99,
                'annual_price_usd' => 69.0,
                'per_user' => true,
                'minimum_users' => 3,
                'custom_pricing' => false,
                'kslp_plan' => self::COMMERCIAL_TO_KSLP['team'],
                'limits' => [
                    'devices_per_user' => 15,
                    'projects_per_user' => null,
                    'concurrent_jobs_per_user' => 10,
                ],
            ],
            [
                'id' => 'business',
                'label' => 'Agency & Business',
                'monthly_calls' => null,
                'monthly_price_inr' => null,
                'annual_price_inr' => null,
                'monthly_price_usd' => null,
                'annual_price_usd' => null,
                'per_user' => false,
                'custom_pricing' => true,
                'kslp_plan' => self::COMMERCIAL_TO_KSLP['business'],
                'limits' => [
                    'devices' => null,
                    'projects' => null,
                    'concurrent_jobs' => null,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $planId): ?array
    {
        $normalized = strtolower(trim($planId));
        foreach (self::all() as $plan) {
            if ($plan['id'] === $normalized) {
                return $plan;
            }
        }

        return null;
    }

    public static function kslpPlanFor(string $planId): ?string
    {
        $normalized = strtolower(trim($planId));

        return self::COMMERCIAL_TO_KSLP[$normalized] ?? null;
    }

    public static function commercialPlanForKslp(string $kslpPlan): ?string
    {
        $normalized = strtolower(trim($kslpPlan));
        $match = array_search($normalized, self::COMMERCIAL_TO_KSLP, true);

        return is_string($match) ? $match : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function checkoutRails(): array
    {
        return [
            'checkout_live' => false,
            'inr_rails' => ['upi', 'card', 'netbanking'],
            'usd_rails' => ['card'],
            'purchase_path' => '/purchase',
            'sales_path' => '/contact-sales',
        ];
    }
}
