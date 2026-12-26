<?php

declare(strict_types=1);

namespace App\Services\Payments;

use DomainException;
use Illuminate\Support\Facades\Http;

/**
 * Read-only test-mode provider verification. Never confirms a commercial order,
 * records settlement, charges a customer or issues a license.
 */
final class SandboxPaymentCaptureReader
{
    /**
     * @return array{provider: string, order_id: string, payment_id: string, amount_minor: int, currency: string, environment: string}
     */
    public function verify(
        string $provider,
        string $orderId,
        string $paymentId,
        int $amountMinor,
        string $currency,
        string $clientId,
        string $clientSecret,
    ): array {
        if (($currency !== 'INR' && ($provider !== 'razorpay' || $currency !== 'USD'))
            || $amountMinor < 100 || $amountMinor > 100000000
            || $clientId === '' || strlen($clientId) > 255
            || $clientSecret === '' || strlen($clientSecret) > 1024
            || preg_match('/[\x00-\x1F\x7F]/', $clientId.$clientSecret)) {
            throw new DomainException('SANDBOX_CAPTURE_INVALID_INPUT');
        }

        if ($provider === 'razorpay') {
            if (! preg_match('/\Aorder_[A-Za-z0-9]{1,100}\z/D', $orderId)
                || ! preg_match('/\Apay_[A-Za-z0-9]{1,100}\z/D', $paymentId)
                || ! preg_match('/\Arzp_test_[A-Za-z0-9]+\z/D', $clientId)) {
                throw new DomainException('SANDBOX_CAPTURE_INVALID_INPUT');
            }

            $response = Http::withBasicAuth($clientId, $clientSecret)
                ->acceptJson()->timeout(10)->connectTimeout(5)
                ->withoutRedirecting()
                ->get('https://api.razorpay.com/v1/payments/'.$paymentId);
            $body = $response->json();
            $matched = $response->successful() && is_array($body)
                && ($body['entity'] ?? null) === 'payment'
                && ($body['id'] ?? null) === $paymentId
                && ($body['order_id'] ?? null) === $orderId
                && ($body['status'] ?? null) === 'captured'
                && ($body['captured'] ?? null) === true
                && ($body['currency'] ?? null) === $currency
                && ($body['amount'] ?? null) === $amountMinor
                && ($body['amount_refunded'] ?? null) === 0;
        } elseif ($provider === 'cashfree') {
            if (! preg_match('/\A[A-Za-z0-9_-]{1,45}\z/D', $orderId)
                || ! preg_match('/\A[0-9]{1,40}\z/D', $paymentId)) {
                throw new DomainException('SANDBOX_CAPTURE_INVALID_INPUT');
            }

            $client = Http::acceptJson()->timeout(10)->connectTimeout(5)
                ->withoutRedirecting()
                ->withHeaders([
                    'x-api-version' => '2025-01-01',
                    'x-client-id' => $clientId,
                    'x-client-secret' => $clientSecret,
                ]);
            $url = 'https://sandbox.cashfree.com/pg/orders/'.$orderId;
            $response = $client->get($url.'/payments/'.$paymentId);
            $body = $response->json();
            $matched = $response->successful() && is_array($body)
                && ($body['entity'] ?? null) === 'payment'
                && ($body['cf_payment_id'] ?? null) === $paymentId
                && ($body['order_id'] ?? null) === $orderId
                && ($body['payment_status'] ?? null) === 'SUCCESS'
                && ($body['is_captured'] ?? null) === true
                && ($body['payment_currency'] ?? null) === $currency
                && ($body['order_currency'] ?? null) === $currency
                && $this->minor($body['payment_amount'] ?? null) === $amountMinor
                && $this->minor($body['order_amount'] ?? null) === $amountMinor;
            if ($matched) {
                // Cashfree's payment success alone does not prove that the
                // merchant order is paid or that no refunds have been made.
                $orderResponse = $client->get($url);
                $order = $orderResponse->json();
                $matched = $orderResponse->successful() && is_array($order)
                    && ($order['entity'] ?? null) === 'order'
                    && ($order['order_id'] ?? null) === $orderId
                    && ($order['order_status'] ?? null) === 'PAID'
                    && ($order['order_currency'] ?? null) === $currency
                    && $this->minor($order['order_amount'] ?? null) === $amountMinor;
            }
            if ($matched) {
                $refundResponse = $client->get($url.'/refunds');
                // Require the explicit empty JSON array, not an empty object,
                // null, malformed payload or an unknown refund status.
                $matched = $refundResponse->successful()
                    && json_decode($refundResponse->body()) === [];
            }
        } else {
            throw new DomainException('SANDBOX_CAPTURE_INVALID_INPUT');
        }

        if (! $matched) {
            throw new DomainException('SANDBOX_CAPTURE_NOT_VERIFIED');
        }

        return [
            'provider' => $provider,
            'order_id' => $orderId,
            'payment_id' => $paymentId,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'environment' => 'sandbox',
        ];
    }

    private function minor(mixed $amount): ?int
    {
        if (! is_int($amount) && ! is_float($amount) && ! is_string($amount)) {
            return null;
        }

        if (! preg_match('/\A([0-9]{1,7})(?:\.([0-9]{1,2}))?\z/D', (string) $amount, $matches)) {
            return null;
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }
}
