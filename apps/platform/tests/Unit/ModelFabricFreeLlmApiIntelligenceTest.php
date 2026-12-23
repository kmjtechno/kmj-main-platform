<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\AiProvider;
use App\Services\AiProviders\CooldownProbeService;
use App\Services\AiProviders\DegradationTracker;
use App\Services\AiProviders\RetryHintTracker;
use App\Services\AiProviders\ToolCallRescue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ModelFabricFreeLlmApiIntelligenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_retry_hint_tracker_returns_soonest_delay_only_when_every_attempt_is_rate_limited(): void
    {
        $tracker = new RetryHintTracker;
        $this->assertNull($tracker->retryAfterSeconds());

        $tracker->record('rate_limited', 45);
        $tracker->record('rate_limited', 12);
        $tracker->record('rate_limited', 30);

        $this->assertSame(12, $tracker->retryAfterSeconds());
        $this->assertSame(3, $tracker->attempts());

        $mixed = new RetryHintTracker;
        $mixed->record('rate_limited', 10);
        $mixed->record('provider_error', null);

        $this->assertNull($mixed->retryAfterSeconds());
    }

    public function test_degradation_tracker_enforces_entry_and_exit_hysteresis(): void
    {
        $tracker = new DegradationTracker(
            healthyRatioThreshold: 0.5,
            minProviders: 3,
            entryGraceSeconds: 60,
            exitGraceSeconds: 120,
        );
        $org = (string) Str::uuid();

        // Below threshold at t=1000: grace period starts, still normal
        $first = $tracker->evaluate($org, 1, 4, 1000);
        $this->assertSame('normal', $first['state']);

        // Still below threshold at t=1060: enters degraded mode
        $entered = $tracker->evaluate($org, 1, 4, 1060);
        $this->assertSame('degraded', $entered['state']);
        $this->assertSame(1060, $entered['degraded_at']);
        $this->assertTrue($tracker->isDegraded($org));

        // Recovered at t=1100: exit grace starts, stays degraded
        $recovering = $tracker->evaluate($org, 3, 4, 1100);
        $this->assertSame('degraded', $recovering['state']);

        // Still healthy at t=1220 (120s later): exits degraded mode cleanly
        $recovered = $tracker->evaluate($org, 3, 4, 1220);
        $this->assertSame('normal', $recovered['state']);
        $this->assertNull($recovered['degraded_at']);
        $this->assertFalse($tracker->isDegraded($org));
    }

    public function test_degradation_tracker_ignores_small_deployments_below_min_providers(): void
    {
        $tracker = new DegradationTracker(healthyRatioThreshold: 0.5, minProviders: 3, entryGraceSeconds: 10, exitGraceSeconds: 10);
        $org = (string) Str::uuid();

        $status = $tracker->evaluate($org, 0, 2, 1000);
        $this->assertSame('normal', $status['state']);
    }

    public function test_tool_call_rescue_parses_all_supported_dialects_and_rejects_unknown_tools(): void
    {
        $allowed = ['read_file', 'search_code'];

        $xml = ToolCallRescue::rescue('<tool_call>{"name":"read_file","arguments":{"path":"README.md"}}</tool_call>', $allowed);
        $this->assertSame('rescued', $xml['status']);
        $this->assertSame('xml_tool_call', $xml['dialect']);
        $this->assertSame('read_file', $xml['tool_calls'][0]['function']['name']);
        $this->assertSame('{"path":"README.md"}', $xml['tool_calls'][0]['function']['arguments']);

        $llama = ToolCallRescue::rescue('<function=search_code>{"query":"ModelFabric"}</function>', $allowed);
        $this->assertSame('rescued', $llama['status']);
        $this->assertSame('llama_function_tag', $llama['dialect']);
        $this->assertSame('search_code', $llama['tool_calls'][0]['function']['name']);

        $kimi = ToolCallRescue::rescue('<|tool_calls_section_begin|><|tool_call_begin|>functions.read_file:0<|tool_call_argument_begin|>{"path":"composer.json"}<|tool_call_end|><|tool_calls_section_end|>', $allowed);
        $this->assertSame('rescued', $kimi['status']);
        $this->assertSame('kimi_deepseek_token', $kimi['dialect']);
        $this->assertSame('read_file', $kimi['tool_calls'][0]['function']['name']);

        $bare = ToolCallRescue::rescue('```json'."\n".'{"name":"read_file","arguments":{"path":"app.php"}}'."\n".'```', $allowed);
        $this->assertSame('rescued', $bare['status']);
        $this->assertSame('bare_json', $bare['dialect']);

        // Unknown tool in explicit dialect tag -> dead_turn so caller can fail over
        $unknown = ToolCallRescue::rescue('<tool_call>{"name":"delete_everything","arguments":{}}</tool_call>', $allowed);
        $this->assertSame('dead_turn', $unknown['status']);

        // Normal prose -> none
        $prose = ToolCallRescue::rescue('Here is a normal explanation with no tool calls.', $allowed);
        $this->assertSame('none', $prose['status']);
    }

    public function test_cooldown_probe_recovers_heuristic_cooldown_and_skips_authoritative_cooldown(): void
    {
        $now = 2000;
        $heuristic = new AiProvider;
        $heuristic->id = (string) Str::uuid();

        $authoritative = new AiProvider;
        $authoritative->id = (string) Str::uuid();

        $failing = new AiProvider;
        $failing->id = (string) Str::uuid();

        Cache::put('modelfabric:cooldown:'.$heuristic->id, $now + 120, 120);
        Cache::put('modelfabric:cooldown:'.$authoritative->id, $now + 120, 120);
        CooldownProbeService::markAuthoritativeCooldown($authoritative->id, 120);
        Cache::put('modelfabric:cooldown:'.$failing->id, $now + 120, 120);

        $service = new CooldownProbeService;
        $stats = $service->probeHeuristicCooldowns(
            [$heuristic, $authoritative, $failing],
            static fn (AiProvider $provider): bool => $provider->id === $heuristic->id,
            maxPerPass: 5,
            disabled: false,
            nowTimestamp: $now,
        );

        $this->assertSame(2, $stats['probed']);
        $this->assertSame(1, $stats['recovered']);
        $this->assertSame(1, $stats['skipped_authoritative']);
        $this->assertNull(Cache::get('modelfabric:cooldown:'.$heuristic->id));
        $this->assertSame($now + 120, Cache::get('modelfabric:cooldown:'.$failing->id));

        // Second pass immediately after backs off the failed provider without probing it again
        $second = $service->probeHeuristicCooldowns(
            [$failing],
            static fn (): bool => true,
            maxPerPass: 5,
            disabled: false,
            nowTimestamp: $now + 5,
        );
        $this->assertSame(0, $second['probed']);
        $this->assertSame(1, $second['skipped_backoff']);
    }
}
