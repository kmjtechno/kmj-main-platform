<?php

declare(strict_types=1);

namespace App\Services\Commerce;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;

/**
 * Calculate a proposed CloudOS paid term from immutable order terms.
 * Not an authorization, payment verifier, license issuer or renewal writer.
 */
final class CloudOSPaidTerm
{
    /**
     * @param  array<string, mixed>  $selection
     * @param  array<string, mixed>  $approvedQuote
     * @return array{plan: string, period: string, starts_at: CarbonImmutable, expires_at: CarbonImmutable}
     */
    public function resolve(array $selection, array $approvedQuote, DateTimeInterface $effectiveStart): array
    {
        $name = $selection['plan_name'] ?? null;
        $period = $selection['period'] ?? null;
        $plan = match ($name) {
            'Professional' => 'professional',
            'Business' => 'business',
            default => throw new DomainException('CLOUDOS_PAID_TERM_PLAN_UNSUPPORTED'),
        };
        if (! in_array($period, ['monthly', 'annual'], true)
            || ($plan === 'business' && $period !== 'monthly')
            || ($selection['unit'] ?? null) !== 'organization'
            || ($selection['units'] ?? null) !== 1
            || ($selection['currency'] ?? null) !== 'INR'
            || ($selection['tax'] ?? null) !== 'plus_gst') {
            throw new DomainException('CLOUDOS_PAID_TERM_SELECTION_UNSUPPORTED');
        }

        $subtotal = $selection['subtotal_minor'] ?? null;
        $tax = $approvedQuote['tax_minor'] ?? null;
        if (! is_int($subtotal) || $subtotal < 1
            || ($selection['unit_price_minor'] ?? null) !== $subtotal
            || ! is_int($tax) || $tax < 0 || $subtotal > PHP_INT_MAX - $tax
            || ($approvedQuote['currency'] ?? null) !== 'INR'
            || ($approvedQuote['subtotal_minor'] ?? null) !== $subtotal
            || ($approvedQuote['total_minor'] ?? null) !== $subtotal + $tax) {
            throw new DomainException('CLOUDOS_PAID_TERM_QUOTE_MISMATCH');
        }

        // Proposed calendar-term convention: IST, clamped month/year end.
        // The future authorization layer must choose and persist the effective start.
        $start = CarbonImmutable::instance($effectiveStart)->setTimezone('Asia/Kolkata');
        $expires = $period === 'monthly' ? $start->addMonthNoOverflow() : $start->addYearNoOverflow();

        return [
            'plan' => $plan,
            'period' => $period,
            'starts_at' => $start,
            'expires_at' => $expires,
        ];
    }
}
