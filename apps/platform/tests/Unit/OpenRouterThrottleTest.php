<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AiProviders\OpenRouterThrottle;
use PHPUnit\Framework\TestCase;

final class OpenRouterThrottleTest extends TestCase
{
    public function test_exhausted_window_rounds_up_and_never_shortens_retry_after(): void
    {
        $now = 1798000000;
        self::assertSame(91, OpenRouterThrottle::delay(5, '0', '1798000090001', $now));
        self::assertSame(90, OpenRouterThrottle::delay(null, '0', '1798000090000', $now));
        self::assertSame(300, OpenRouterThrottle::delay(300, '0', '1798000090000', $now));
        self::assertSame(86400, OpenRouterThrottle::delay(null, '0', '1798086400000', $now));
    }

    public function test_invalid_or_non_exhausted_windows_do_not_change_the_hint(): void
    {
        foreach ([null, '', '1798000000000', '1797999999999', '1798000090', '9999999999999', '1798000090000x'] as $reset) {
            self::assertSame(5, OpenRouterThrottle::delay(5, '0', $reset, 1798000000));
        }
        foreach ([null, '', '1', '0,1'] as $remaining) {
            self::assertSame(null, OpenRouterThrottle::delay(null, $remaining, '1798000090000', 1798000000));
        }
    }

    public function test_fresh_ticket_prefers_other_routes_without_adding_or_losing_any(): void
    {
        $a = ['provider_id' => 'alpha', 'model' => 'mock/a:free'];
        $b = ['provider_id' => 'alpha', 'model' => 'mock/b:free'];
        $c = ['provider_id' => 'beta', 'model' => 'mock/a:free'];
        $recent = static fn (string $key): bool => $key === OpenRouterThrottle::key('alpha', 'mock/a:free');
        self::assertSame([$b, $c, $a], OpenRouterThrottle::rank([$a, $b, $c], $recent));
        self::assertSame([$a], OpenRouterThrottle::rank([$a], $recent));
        self::assertSame([], OpenRouterThrottle::rank([], $recent));
        self::assertSame([$a, $b], OpenRouterThrottle::rank([$a, $b], static fn (): bool => true));
    }
}
