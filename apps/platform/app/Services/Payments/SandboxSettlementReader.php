<?php

declare(strict_types=1);

namespace App\Services\Payments;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Illuminate\Support\Facades\Http;

/**
 * Read-only sandbox provider settlement-report matching. A report is not a
 * bank statement, live settlement, authority to fulfill, or absence of later
 * disputes. Never use live credentials and never create a payout.
 */
final class SandboxSettlementReader
{
    public function __construct(private readonly SandboxPaymentCaptureReader $capture) {}

    /**
     * @return array{gross_minor:int,net_minor:int,deduction_minor:int,settlement_sha256:string,utr_sha256:string}
     */
    public function verify(
        string $provider,
        string $orderId,
        string $paymentId,
        int $amountMinor,
        string $settlementDate,
        string $clientId,
        string $clientSecret,
    ): array {
        if (! preg_match('/\\A(20[0-9]{2})-([0-9]{2})-([0-9]{2})\\z/D', $settlementDate, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || $settlementDate > now('Asia/Kolkata')->format('Y-m-d')) {
            throw new DomainException('SANDBOX_SETTLEMENT_INVALID_DATE');
        }

        // Reuse the exact provider-specific test credential, capture,
        // currency, order, payment and refund evidence checks.
        $this->capture->verify($provider, $orderId, $paymentId, $amountMinor, 'INR', $clientId, $clientSecret);

        return match ($provider) {
            'razorpay' => $this->razorpay($orderId, $paymentId, $amountMinor, $settlementDate, $clientId, $clientSecret),
            'cashfree' => $this->cashfree($orderId, $paymentId, $amountMinor, $settlementDate, $clientId, $clientSecret),
            default => throw new DomainException('SANDBOX_SETTLEMENT_UNVERIFIED'),
        };
    }

    /** @return array{gross_minor:int,net_minor:int,deduction_minor:int,settlement_sha256:string,utr_sha256:string} */
    private function razorpay(string $orderId, string $paymentId, int $amount, string $date, string $id, string $secret): array
    {
        $client = Http::withBasicAuth($id, $secret)->acceptJson()->connectTimeout(5)->timeout(10)->withoutRedirecting();
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        $matches = [];
        $complete = false;
        // Bound pagination: a truncated day is review-required, never a
        // positive match. The report may contain unrelated merchant rows.
        for ($skip = 0; $skip < 500; $skip += 100) {
            $response = $client->get('https://api.razorpay.com/v1/settlements/recon/combined', [
                'year' => $year, 'month' => $month, 'day' => $day, 'count' => 100, 'skip' => $skip,
            ]);
            $body = $response->json();
            $items = is_array($body) ? ($body['items'] ?? null) : null;
            if (! $response->successful() || ! is_array($items) || ! array_is_list($items)
                || ($body['entity'] ?? null) !== 'collection' || ($body['count'] ?? null) !== count($items)
                || count($items) > 100) {
                throw new DomainException('SANDBOX_SETTLEMENT_UNVERIFIED');
            }
            foreach ($items as $row) {
                if (! is_array($row)) {
                    throw new DomainException('SANDBOX_SETTLEMENT_UNVERIFIED');
                }
                if (($row['entity_id'] ?? null) === $paymentId
                    || ($row['payment_id'] ?? null) === $paymentId
                    || ($row['order_id'] ?? null) === $orderId) {
                    $matches[] = $row;
                }
            }
            if (count($items) < 100) {
                $complete = true;
                break;
            }
        }
        if (! $complete || count($matches) !== 1) {
            throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
        }
        $row = $matches[0];
        $net = $row['credit'] ?? null;
        $fee = $row['fee'] ?? null;
        $tax = $row['tax'] ?? null;
        $settlementId = $row['settlement_id'] ?? null;
        $utr = $row['settlement_utr'] ?? null;
        $settledAt = $row['settled_at'] ?? null;
        if (($row['type'] ?? null) !== 'payment' || ($row['entity_id'] ?? null) !== $paymentId
            || ($row['order_id'] ?? null) !== $orderId || ($row['currency'] ?? null) !== 'INR'
            || ($row['amount'] ?? null) !== $amount || ($row['debit'] ?? null) !== 0
            || ($row['settled'] ?? null) !== true || ($row['on_hold'] ?? null) !== false
            || ! array_key_exists('dispute_id', $row) || $row['dispute_id'] !== null
            || ! is_int($net) || $net < 1 || $net > $amount
            || ! is_int($fee) || $fee !== $amount - $net || ! is_int($tax) || $tax < 0 || $tax > $fee
            || ! is_int($settledAt) || $settledAt <= 0 || $settledAt > now()->getTimestamp()
            || (new DateTimeImmutable('@'.$settledAt))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('Y-m-d') !== $date
            || ! is_string($settlementId) || ! preg_match('/\\Asetl_[A-Za-z0-9]{1,100}\\z/D', $settlementId)
            || ! $this->reference($utr)) {
            throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
        }

        $response = $client->get('https://api.razorpay.com/v1/settlements/'.$settlementId);
        $settlement = $response->json();
        if (! $response->successful() || ! is_array($settlement)
            || ($settlement['id'] ?? null) !== $settlementId || ($settlement['entity'] ?? null) !== 'settlement'
            || ($settlement['currency'] ?? null) !== 'INR' || ($settlement['status'] ?? null) !== 'processed'
            || ($settlement['utr'] ?? null) !== $utr || ! is_int($settlement['amount'] ?? null)
            || $settlement['amount'] < 1) {
            throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
        }

        $this->assertRazorpayDisputesClear($paymentId, $id, $secret);

        return $this->result('razorpay', $amount, $net, $settlementId, (string) $utr);
    }

    /** @return array{gross_minor:int,net_minor:int,deduction_minor:int,settlement_sha256:string,utr_sha256:string} */
    private function cashfree(string $orderId, string $paymentId, int $amount, string $date, string $id, string $secret): array
    {
        // The settlement endpoint has its own documented 2026-01-01
        // response contract; older flat responses fail closed.
        $response = Http::acceptJson()->connectTimeout(5)->timeout(10)->withoutRedirecting()
            ->withHeaders(['x-api-version' => '2026-01-01', 'x-client-id' => $id, 'x-client-secret' => $secret])
            ->get('https://sandbox.cashfree.com/pg/orders/'.$orderId.'/settlements');
        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            throw new DomainException('SANDBOX_SETTLEMENT_UNVERIFIED');
        }
        $order = $body['order_details'] ?? null;
        $payment = $body['payment_details'] ?? null;
        $settlement = $body['settlement_details'] ?? null;
        if (! is_array($order) || ! is_array($payment) || ! is_array($settlement)) {
            throw new DomainException('SANDBOX_SETTLEMENT_UNVERIFIED');
        }
        $net = $this->minor($payment['settlement_amount'] ?? null);
        $settlementId = $settlement['cf_settlement_id'] ?? null;
        $utr = $settlement['settlement_utr'] ?? null;
        $processed = $settlement['settlement_processed_on'] ?? null;
        if (($order['order_id'] ?? null) !== $orderId || ($order['order_currency'] ?? null) !== 'INR'
            || $this->minor($order['order_amount'] ?? null) !== $amount
            || ($payment['cf_payment_id'] ?? null) !== $paymentId || ($payment['payment_currency'] ?? null) !== 'INR'
            || ($payment['charges_currency'] ?? null) !== 'INR' || $this->minor($payment['payment_amount'] ?? null) !== $amount
            || ($payment['charge_type'] ?? null) !== 'PREPAID' || ($payment['charged_to'] ?? null) !== 'MERCHANT'
            || ($settlement['status'] ?? null) !== 'SUCCESS' || ($settlement['settlement_currency'] ?? null) !== 'INR'
            || ($settlement['settlement_type'] ?? null) !== 'NORMAL_SETTLEMENT'
            || $net === null || $net < 1 || $net > $amount
            || ! is_string($settlementId) || ! preg_match('/\\A[0-9]{1,40}\\z/D', $settlementId)
            || ! $this->reference($utr)
            || ! is_string($processed) || ! preg_match('/\\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-][0-9]{2}:[0-9]{2})\\z/D', $processed)) {
            throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
        }

        $instant = strtotime($processed);
        if ($instant === false || $instant <= 0 || $instant > now()->getTimestamp()
            || (new DateTimeImmutable('@'.$instant))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('Y-m-d') !== $date) {
            throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
        }

        $fee = $this->minor($payment['pg_service_charge'] ?? null);
        $tax = $this->minor($payment['pg_service_tax'] ?? null);
        if ($fee === null || $tax === null || $fee + $tax !== $amount - $net) {
            throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
        }
        // Only the simple direct domestic merchant contract is supported.
        // Split, forex, commission and surcharge rows require manual review.
        foreach (['split_service_charge', 'split_service_tax', 'surcharge', 'tax_on_surcharge', 'forex_conversion_handling_charge', 'forex_conversion_handling_tax', 'vendor_commission'] as $field) {
            if ($this->minor($payment[$field] ?? null) !== 0) {
                throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
            }
        }

        $disputes = Http::acceptJson()->connectTimeout(5)->timeout(10)->withoutRedirecting()
            ->withHeaders(['x-api-version' => '2026-01-01', 'x-client-id' => $id, 'x-client-secret' => $secret])
            ->get('https://sandbox.cashfree.com/pg/payments/'.$paymentId.'/disputes');
        // Only a successful explicit empty list is a clean observation.
        // Missing, ambiguous, unavailable or any historical dispute needs review.
        if (! $disputes->successful() || json_decode($disputes->body()) !== []) {
            throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
        }

        return $this->result('cashfree', $amount, $net, $settlementId, (string) $utr);
    }

    private function assertRazorpayDisputesClear(string $paymentId, string $id, string $secret): void
    {
        $client = Http::withBasicAuth($id, $secret)->acceptJson()->connectTimeout(5)->timeout(10)->withoutRedirecting();
        $seen = [];
        // This API documents account-level pagination, not a payment-ID
        // filter. Never assume a truncated result proves no matching dispute.
        for ($skip = 0; $skip < 300; $skip += 100) {
            $response = $client->get('https://api.razorpay.com/v1/disputes', ['count' => 100, 'skip' => $skip]);
            $body = $response->json();
            if (! $response->successful() || ! is_array($body)
                || ($body['entity'] ?? null) !== 'collection' || ! is_bool($body['has_more'] ?? null)) {
                throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
            }
            // The documented empty collection may omit both count and items.
            if (! $body['has_more'] && ! array_key_exists('count', $body) && ! array_key_exists('items', $body)) {
                return;
            }
            $items = $body['items'] ?? null;
            $count = $body['count'] ?? null;
            if (! is_array($items) || ! array_is_list($items) || count($items) > 100
                || (! is_int($count) && (! is_string($count) || ! preg_match('/\\A[0-9]{1,3}\\z/D', $count)))
                || (int) $count !== count($items)
                || ($body['has_more'] && count($items) !== 100)) {
                throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
            }
            foreach ($items as $item) {
                $disputeId = is_array($item) ? ($item['id'] ?? null) : null;
                $linked = is_array($item) ? ($item['payment_id'] ?? null) : null;
                if (! is_array($item) || ($item['entity'] ?? null) !== 'dispute'
                    || ! is_string($disputeId) || ! preg_match('/\\Adisp_[A-Za-z0-9]{1,100}\\z/D', $disputeId)
                    || ! is_string($linked) || ! preg_match('/\\Apay_[A-Za-z0-9]{1,100}\\z/D', $linked)
                    || isset($seen[$disputeId]) || $linked === $paymentId) {
                    throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
                }
                $seen[$disputeId] = true;
            }
            if (! $body['has_more']) {
                return;
            }
        }

        throw new DomainException('SANDBOX_SETTLEMENT_REVIEW_REQUIRED');
    }

    private function reference(mixed $value): bool
    {
        return is_string($value) && preg_match('/\\A[A-Za-z0-9_-]{4,128}\\z/D', $value) === 1;
    }

    private function minor(mixed $amount): ?int
    {
        if (! is_int($amount) && ! is_float($amount) && ! is_string($amount)) {
            return null;
        }
        if (! preg_match('/\\A([0-9]{1,7})(?:\\.([0-9]{1,2}))?\\z/D', (string) $amount, $matches)) {
            return null;
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    /** @return array{gross_minor:int,net_minor:int,deduction_minor:int,settlement_sha256:string,utr_sha256:string} */
    private function result(string $provider, int $amount, int $net, string $settlementId, string $utr): array
    {
        return [
            'gross_minor' => $amount,
            'net_minor' => $net,
            'deduction_minor' => $amount - $net,
            'settlement_sha256' => hash('sha256', $provider.'|'.$settlementId),
            'utr_sha256' => hash('sha256', $provider.'|'.$utr),
        ];
    }
}
