<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\ModelFabricContextBudget;
use App\Services\AiProviders\ModelFabricQuotaRadar;
use PHPUnit\Framework\TestCase;

final class ModelFabricSmartMeshTest extends TestCase
{
    public function test_missing_account_and_provider_quota_remains_unknown(): void
    {
        $result = ModelFabricQuotaRadar::forecast(null);

        $this->assertSame('unknown', $result['status']);
        $this->assertNull($result['request_headroom']);
        $this->assertFalse($result['near_limit']);
        $this->assertFalse($result['hard_exhausted']);
    }

    public function test_approaching_owner_cap_favors_an_admitted_alternate_without_claiming_more_quota(): void
    {
        $near = ModelFabricQuotaRadar::forecast(null, null, 10, 8);
        $this->assertSame('near_limit', $near['status']);
        $this->assertSame(2, $near['request_headroom']);
        $this->assertContains('owner_daily_cap_near', $near['reasons']);

        $spent = ModelFabricQuotaRadar::forecast(null, null, 10, 10);
        $this->assertSame('exhausted', $spent['status']);
        $this->assertTrue($spent['hard_exhausted']);
        $this->assertSame(0, $spent['request_headroom']);
    }

    public function test_current_groq_daily_window_and_owner_cap_use_the_smallest_known_headroom(): void
    {
        $daily = ['remaining' => 2, 'limit' => 20, 'reset_at' => gmdate('c', time() + 3600)];
        $forecast = ModelFabricQuotaRadar::forecast(null, $daily, 30, 25);

        $this->assertSame('near_limit', $forecast['status']);
        $this->assertSame(2, $forecast['request_headroom']);
        $this->assertContains('provider_daily_quota_near', $forecast['reasons']);
    }

    public function test_stale_and_inconsistent_daily_counters_cannot_establish_capacity(): void
    {
        foreach ([
            ['remaining' => 4, 'limit' => 20, 'reset_at' => gmdate('c', time() - 30)],
            ['remaining' => 21, 'limit' => 20, 'reset_at' => gmdate('c', time() + 3600)],
            ['remaining' => '0', 'limit' => 20, 'reset_at' => gmdate('c', time() + 3600)],
        ] as $bad) {
            $this->assertSame('unknown', ModelFabricQuotaRadar::forecast(null, $bad)['status']);
            $this->assertNull(ModelFabricQuotaRadar::forecast(null, $bad)['request_headroom']);
        }
    }

    public function test_short_window_low_balances_are_advisory_not_a_fake_daily_quota(): void
    {
        $observed = ['requests' => 4, 'max_requests' => 24, 'tokens' => 10000];

        $forecast = ModelFabricQuotaRadar::forecast($observed);
        $this->assertSame('near_limit', $forecast['status']);
        $this->assertFalse($forecast['hard_exhausted']);
        $this->assertNull($forecast['request_headroom']);
        $this->assertContains('reported_request_window_near', $forecast['reasons']);
    }

    public function test_low_token_headroom_shifts_before_exhaustion(): void
    {
        $forecast = ModelFabricQuotaRadar::forecast(['requests' => 10, 'max_requests' => 20, 'tokens' => 500]);

        $this->assertSame('near_limit', $forecast['status']);
        $this->assertContains('reported_token_window_near', $forecast['reasons']);
    }

    public function test_context_preflight_keeps_complete_messages_and_reserves_output(): void
    {
        $messages = [['role' => 'user', 'content' => str_repeat('a', 4000)]];
        $before = $messages;

        $this->assertFalse(ModelFabricContextBudget::fits($messages, 4096, 1024));
        $this->assertTrue(ModelFabricContextBudget::fits($messages, 16384, 1024));
        $this->assertSame($before, $messages);
    }

    public function test_unknown_context_window_is_not_implicitly_claimed_verified(): void
    {
        $messages = [['role' => 'user', 'content' => 'hello']];
        $this->assertTrue(ModelFabricContextBudget::fits($messages, null));
        $this->assertFalse(ModelFabricContextBudget::fits($messages, 0));
        $this->assertFalse(ModelFabricContextBudget::fits($messages, 1024, 1024));
    }
}
