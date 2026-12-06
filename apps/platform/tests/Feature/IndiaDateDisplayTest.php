<?php

namespace Tests\Feature;

use App\Support\IndiaDateDisplay;
use Carbon\CarbonImmutable;
use Tests\TestCase;

final class IndiaDateDisplayTest extends TestCase
{
    public function test_application_presents_indian_region_without_changing_canonical_utc_instants(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('en-IN', config('app.presentation.locale'));
        $this->assertSame('Asia/Kolkata', config('app.presentation.timezone'));
        $this->assertSame('DDMMYYYY', config('app.presentation.date_pattern'));
        $this->assertSame('DDMMYYYY', config('app.presentation.compact_date_pattern'));
        $this->assertSame('dmY', config('app.presentation.date_format'));
        $this->assertSame('dmY H:i:s', config('app.presentation.datetime_format'));
        $this->assertSame('INR', config('app.presentation.currency'));

        $utc = CarbonImmutable::parse('2026-11-25T20:00:00Z');
        $this->assertSame('2026-11-25T20:00:00+00:00', $utc->toIso8601String());
        $this->assertSame('26112026', IndiaDateDisplay::date($utc));
        $this->assertSame('26112026', IndiaDateDisplay::compactDate($utc));
        $this->assertSame('26112026 01:30:00 IST', IndiaDateDisplay::stamp($utc));
        $this->assertSame('2026-11-25T20:00:00+00:00', $utc->toIso8601String());
    }

    public function test_date_rollover_and_bad_inputs_do_not_use_host_browser_timezone(): void
    {
        $this->assertSame('01012027', IndiaDateDisplay::date('2026-12-31T20:00:00Z'));
        $this->assertSame('01012027 01:30:00 IST', IndiaDateDisplay::stamp('2026-12-31 20:00:00'));
        $this->assertSame('—', IndiaDateDisplay::date(null));
        $this->assertSame('Not available', IndiaDateDisplay::date('not a date', 'Not available'));
        $this->assertSame('—', IndiaDateDisplay::compactDate('bad input'));
    }
}
