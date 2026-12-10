<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Commerce\CloudOSPaidTerm;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;

final class CloudOSPaidTermTest extends TestCase
{
    /** @return array<string, mixed> */
    private function selection(string $period = 'monthly'): array
    {
        $amount = $period === 'monthly' ? 49900 : 499000;

        return [
            'plan_name' => 'Professional',
            'period' => $period,
            'units' => 1,
            'unit' => 'organization',
            'currency' => 'INR',
            'unit_price_minor' => $amount,
            'subtotal_minor' => $amount,
            'tax' => 'plus_gst',
        ];
    }

    /** @return array<string, mixed> */
    private function quote(int $subtotal = 49900): array
    {
        return [
            'currency' => 'INR',
            'subtotal_minor' => $subtotal,
            'tax_minor' => 0,
            'total_minor' => $subtotal,
        ];
    }

    public function test_month_end_and_leap_year_terms_are_bounded_in_ist(): void
    {
        $resolver = new CloudOSPaidTerm;
        $monthly = $resolver->resolve($this->selection(), $this->quote(), new DateTimeImmutable('2028-01-31T12:00:00+05:30'));
        self::assertSame('professional', $monthly['plan']);
        self::assertSame('2028-02-29T12:00:00+05:30', $monthly['expires_at']->format(DATE_ATOM));

        $annual = $resolver->resolve($this->selection('annual'), $this->quote(499000), new DateTimeImmutable('2028-02-29T12:00:00+05:30'));
        self::assertSame('2029-02-28T12:00:00+05:30', $annual['expires_at']->format(DATE_ATOM));
    }

    public function test_unmapped_organization_quantity_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_TERM_SELECTION_UNSUPPORTED');
        (new CloudOSPaidTerm)->resolve([...$this->selection(), 'units' => 2], $this->quote(), new DateTimeImmutable);
    }

    public function test_modified_quote_total_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_TERM_QUOTE_MISMATCH');
        (new CloudOSPaidTerm)->resolve($this->selection(), [...$this->quote(), 'total_minor' => 1], new DateTimeImmutable);
    }

    public function test_business_annual_period_is_not_invented(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_TERM_SELECTION_UNSUPPORTED');
        (new CloudOSPaidTerm)->resolve([...$this->selection('annual'), 'plan_name' => 'Business'], $this->quote(499000), new DateTimeImmutable);
    }
}
