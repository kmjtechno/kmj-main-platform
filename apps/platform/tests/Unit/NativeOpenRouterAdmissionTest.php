<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\NativeOpenRouterAdmission;
use PHPUnit\Framework\TestCase;

/**
 * Public OpenRouter /key contract unit tests. No network, keys, billing,
 * account registration, source transfer or provider inference.
 */
final class NativeOpenRouterAdmissionTest extends TestCase
{
    /** @return array<string, mixed> */
    private function account(): array
    {
        return [
            'is_free_tier' => true,
            'is_management_key' => false,
            'is_provisioning_key' => false,
            'usage' => 0,
            'usage_daily' => 0,
            'usage_weekly' => 0,
            'usage_monthly' => 0,
            'byok_usage' => 0,
            'byok_usage_daily' => 0,
            'byok_usage_weekly' => 0,
            'byok_usage_monthly' => 0,
            'free_model_daily_requests' => ['used' => 2, 'limit' => 50, 'remaining' => 48],
        ];
    }

    public function test_documented_free_model_quota_is_valid_with_either_boolean_account_tier(): void
    {
        $free = $this->account();
        self::assertTrue(NativeOpenRouterAdmission::accountEligible($free));
        // Per documented OpenRouter API, the tier flag can be false despite
        // a valid free-model request counter (credits previously purchased).
        $free['is_free_tier'] = false;
        self::assertTrue(NativeOpenRouterAdmission::accountEligible($free));
    }

    public function test_unknown_account_tier_and_management_keys_still_fail_closed(): void
    {
        foreach ([null, 1, 0, 'true', 'false', ''] as $invalidTier) {
            $account = $this->account();
            $account['is_free_tier'] = $invalidTier;
            self::assertFalse(NativeOpenRouterAdmission::accountEligible($account));
        }
        foreach (['is_management_key', 'is_provisioning_key'] as $field) {
            $account = $this->account();
            $account['is_free_tier'] = false;
            $account[$field] = true;
            self::assertFalse(NativeOpenRouterAdmission::accountEligible($account));
        }
    }

    public function test_nonzero_or_unverified_account_usage_still_blocks_inference(): void
    {
        foreach (['usage', 'usage_daily', 'usage_weekly', 'usage_monthly',
            'byok_usage', 'byok_usage_daily', 'byok_usage_weekly', 'byok_usage_monthly'] as $field) {
            foreach ([1, 0.01, null, '0', -1] as $value) {
                $account = $this->account();
                $account['is_free_tier'] = false;
                $account[$field] = $value;
                self::assertFalse(NativeOpenRouterAdmission::accountEligible($account));
            }
        }
    }

    public function test_missing_exhausted_or_inconsistent_provider_reported_quota_denies(): void
    {
        foreach ([null, [],
            ['used' => 0, 'limit' => 50, 'remaining' => 0],
            ['used' => 51, 'limit' => 50, 'remaining' => 1],
            ['used' => 10, 'limit' => 50, 'remaining' => 41],
            ['used' => 10, 'limit' => 50, 'remaining' => '40'],
            ['used' => 0, 'limit' => 0, 'remaining' => 0],
        ] as $quota) {
            $account = $this->account();
            $account['is_free_tier'] = false;
            $account['free_model_daily_requests'] = $quota;
            self::assertFalse(NativeOpenRouterAdmission::accountEligible($account));
        }
    }

    public function test_exact_free_model_id_and_every_pricing_dimension_must_be_zero(): void
    {
        $model = 'vendor/coder:free';
        $catalog = [['id' => $model, 'pricing' => [
            'prompt' => '0', 'completion' => '0.0000', 'request' => '0',
        ]]];
        self::assertTrue(NativeOpenRouterAdmission::modelEligible($catalog, $model));
        $catalog[0]['pricing']['image'] = '0.001';
        self::assertFalse(NativeOpenRouterAdmission::modelEligible($catalog, $model));
        unset($catalog[0]['pricing']['image']);
        $catalog[0]['pricing']['request'] = null;
        self::assertFalse(NativeOpenRouterAdmission::modelEligible($catalog, $model));
        self::assertFalse(NativeOpenRouterAdmission::modelEligible($catalog, 'vendor/coder'));
        $catalog[] = $catalog[0];
        self::assertFalse(NativeOpenRouterAdmission::modelEligible($catalog, $model));
    }
}
