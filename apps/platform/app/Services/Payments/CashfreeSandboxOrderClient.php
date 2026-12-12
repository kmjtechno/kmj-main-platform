<?php

declare(strict_types=1);

namespace App\Services\Payments;

use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

final class CashfreeSandboxOrderClient
{
    private const ENDPOINT = 'https://sandbox.cashfree.com/pg/orders';

    /**
     * Creates a Cashfree test order only. The ID, currency, amount and customer
     * MUST originate from an authorized server-side commercial order.
     *
     * @return array{order_id: string, payment_session_id: string}
     */
    public function create(
        string $serverOrderId,
        int $amountMinor,
        string $currency,
        string $customerId,
        string $customerPhone,
        string $clientId,
        string $clientSecret,
    ): array {
        if (! preg_match('/\\A[A-Za-z0-9_-]{1,45}\\z/D', $serverOrderId)
            || $amountMinor < 100 || $amountMinor > 100000000
            || $currency !== 'INR'
            || ! preg_match('/\\A[A-Za-z0-9_-]{1,40}\\z/D', $customerId)
            || ! preg_match('/\\A[6-9][0-9]{9}\\z/D', $customerPhone)
            || $clientId === '' || strlen($clientId) > 255
            || $clientSecret === '' || strlen($clientSecret) > 1024
            // These values become HTTP headers. Refuse C0/DEL bytes before
            // invoking the provider client, regardless of transport behavior.
            || preg_match('/[\x00-\x1F\x7F]/', $clientId)
            || preg_match('/[\x00-\x1F\x7F]/', $clientSecret)) {
            throw new DomainException('CASHFREE_SANDBOX_INVALID_ORDER');
        }

        try {
            $response = Http::acceptJson()
                ->timeout(10)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withHeaders([
                    'x-client-id' => $clientId,
                    'x-client-secret' => $clientSecret,
                    'x-api-version' => '2025-01-01',
                    'x-idempotency-key' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'https://kmjtechno.com/payments/cashfree/sandbox/'.$serverOrderId)->toString(),
                ])
                ->post(self::ENDPOINT, [
                    'order_id' => $serverOrderId,
                    'order_amount' => round($amountMinor / 100, 2),
                    'order_currency' => $currency,
                    'customer_details' => [
                        'customer_id' => $customerId,
                        'customer_phone' => $customerPhone,
                    ],
                ]);
        } catch (ConnectionException) {
            throw new DomainException('CASHFREE_SANDBOX_PROVIDER_UNAVAILABLE');
        }

        if (! $response->successful()) {
            throw new DomainException('CASHFREE_SANDBOX_PROVIDER_UNAVAILABLE');
        }

        $body = $response->json();
        if (! is_array($body)
            || ($body['order_id'] ?? null) !== $serverOrderId
            || ($body['order_currency'] ?? null) !== $currency
            || $this->minor($body['order_amount'] ?? null) !== $amountMinor
            || ! is_string($body['payment_session_id'] ?? null)
            || strlen($body['payment_session_id']) < 16
            || strlen($body['payment_session_id']) > 4096) {
            throw new DomainException('CASHFREE_SANDBOX_ORDER_MISMATCH');
        }

        return [
            'order_id' => $serverOrderId,
            'payment_session_id' => $body['payment_session_id'],
        ];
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
}
