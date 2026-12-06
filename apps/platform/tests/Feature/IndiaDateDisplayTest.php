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

    public function test_impossible_dates_clocks_and_offsets_do_not_roll_forward(): void
    {
        foreach ([
            '2026-02-30T20:00:00Z',
            '2026-02-29',
            '1900-02-29',
            '2026-11-25T24:00:00Z',
            '2026-11-25T20:60:00Z',
            '2026-11-25T20:00:60Z',
            '2026-11-25T20:00:00+24:00',
            '2026-11-25T20:00:00+05:60',
            '0000-01-01',
        ] as $invalid) {
            $this->assertSame('Invalid', IndiaDateDisplay::date($invalid, 'Invalid'));
            $this->assertSame('Invalid', IndiaDateDisplay::compactDate($invalid, 'Invalid'));
            $this->assertSame('Invalid', IndiaDateDisplay::stamp($invalid, 'Invalid'));
        }

        $this->assertSame('29022024', IndiaDateDisplay::date('2024-02-29'));
        $this->assertSame('29022000', IndiaDateDisplay::date('2000-02-29'));
        $this->assertSame('26112026 01:30:00 IST', IndiaDateDisplay::stamp('2026-11-26T01:30:00+05:30'));
        $this->assertSame('26112026 01:30:00 IST', IndiaDateDisplay::stamp('2026-11-25 20:00:00'));
    }

    public function test_display_date_matches_owner_approved_ddmmyyyy_and_compact_identifier(): void
    {
        foreach (['2024-02-29', '2000-02-29', '2026-11-25T20:00:00Z'] as $instant) {
            $display = IndiaDateDisplay::date($instant);
            $compact = IndiaDateDisplay::compactDate($instant);
            $this->assertMatchesRegularExpression('/\A[0-9]{8}\z/', $display);
            $this->assertSame($display, $compact);
            $this->assertStringStartsWith($display.' ', IndiaDateDisplay::stamp($instant));
        }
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
