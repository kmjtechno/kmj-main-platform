<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use DomainException;
use JsonException;

/**
 * Pure, fail-closed Ed25519 verifier for signed KMJ CodeBridge gateway
 * execution receipts (Phase 6 Step 5b).
 *
 * Wire-compatible with kmj-codebridge src/hosted-usage-receipt.js:
 * - Compact JWS (`<b64url(header)>.<b64url(payload)>.<b64url(sig)>`)
 * - Header: `alg = EdDSA`, `typ = KMJ-USAGE+JWT`, explicit `kid`
 * - Public keys: raw 32-byte Ed25519 public key binary mapped by `kid`
 * - Derived claims (`period_utc`, `countable`) re-verified against
 *   CodeBridgeTrialAndUsagePolicy (fail-closed)
 * - Source-only contract: never mutates billing/ledger tables without owner gates.
 */
final class CodeBridgeUsageReceiptVerifier
{
    public const VERSION = 1;

    public const PRODUCT = 'KMJ_CODEBRIDGE';

    public const MAX_FUTURE_SKEW_SECONDS = 300;

    /** @var list<string> */
    private const REQUIRED_KEYS = [
        'countable',
        'device',
        'executed_at',
        'execution_id',
        'outcome',
        'period_utc',
        'product',
        'tenant',
        'tool_name',
        'v',
    ];

    /**
     * Verifies a signed Ed25519 gateway execution receipt and returns its validated claims.
     *
     * @param  array<string, string>  $publicKeysByKid  Map of kid => raw 32-byte Ed25519 public key binary
     * @return array{
     *     kid: string,
     *     payload: array{
     *         v: int,
     *         product: string,
     *         execution_id: string,
     *         tenant: string,
     *         device: string,
     *         tool_name: string,
     *         outcome: string,
     *         executed_at: int,
     *         period_utc: string,
     *         countable: bool
     *     }
     * }
     */
    public static function verify(string $token, array $publicKeysByKid, int $nowUnix): array
    {
        if ($nowUnix < 0 || $nowUnix > 9007199254740991) {
            throw new DomainException('USAGE_RECEIPT_INVALID_TIME');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '' || $parts[2] === '') {
            throw new DomainException('USAGE_RECEIPT_MALFORMED');
        }

        $header = self::decodeJsonObject($parts[0]);
        $payload = self::decodeJsonObject($parts[1]);

        if (
            ($header['alg'] ?? null) !== 'EdDSA'
            || ($header['typ'] ?? null) !== 'KMJ-USAGE+JWT'
            || ! is_string($header['kid'] ?? null)
            || ! preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $header['kid'])
        ) {
            throw new DomainException('USAGE_RECEIPT_INVALID_HEADER');
        }

        $kid = $header['kid'];
        if (! array_key_exists($kid, $publicKeysByKid) || ! is_string($publicKeysByKid[$kid])) {
            throw new DomainException('USAGE_RECEIPT_UNKNOWN_KEY');
        }

        $publicKey = $publicKeysByKid[$kid];
        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new DomainException('USAGE_RECEIPT_INVALID_KEY');
        }

        $signature = self::b64urlDecode($parts[2]);
        if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new DomainException('USAGE_RECEIPT_INVALID_SIGNATURE');
        }

        $signingInput = $parts[0].'.'.$parts[1];
        if (! sodium_crypto_sign_verify_detached($signature, $signingInput, $publicKey)) {
            throw new DomainException('USAGE_RECEIPT_INVALID_SIGNATURE');
        }

        $validated = self::validatePayload($payload);
        if ($validated['executed_at'] > $nowUnix + self::MAX_FUTURE_SKEW_SECONDS) {
            throw new DomainException('USAGE_RECEIPT_FUTURE_TIMESTAMP');
        }

        return [
            'kid' => $kid,
            'payload' => $validated,
        ];
    }

    /**
     * Validates a decoded receipt payload against strict schema and derived policy invariants.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     v: int,
     *     product: string,
     *     execution_id: string,
     *     tenant: string,
     *     device: string,
     *     tool_name: string,
     *     outcome: string,
     *     executed_at: int,
     *     period_utc: string,
     *     countable: bool
     * }
     */
    public static function validatePayload(array $payload): array
    {
        $keys = array_keys($payload);
        sort($keys);
        if ($keys !== self::REQUIRED_KEYS) {
            throw new DomainException('USAGE_RECEIPT_INVALID_CLAIMS');
        }

        if ($payload['v'] !== self::VERSION || $payload['product'] !== self::PRODUCT) {
            throw new DomainException('USAGE_RECEIPT_INVALID_CLAIMS');
        }

        if (! is_string($payload['execution_id']) || ! preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $payload['execution_id'])) {
            throw new DomainException('USAGE_RECEIPT_INVALID_EXECUTION_ID');
        }
        if (! is_string($payload['tenant']) || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $payload['tenant'])) {
            throw new DomainException('USAGE_RECEIPT_INVALID_TENANT');
        }
        if (! is_string($payload['device']) || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $payload['device'])) {
            throw new DomainException('USAGE_RECEIPT_INVALID_DEVICE');
        }
        if (! is_string($payload['tool_name']) || ! preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $payload['tool_name'])) {
            throw new DomainException('USAGE_RECEIPT_INVALID_TOOL');
        }
        if (! is_int($payload['executed_at']) || $payload['executed_at'] < 0 || $payload['executed_at'] > 9007199254740991) {
            throw new DomainException('USAGE_RECEIPT_INVALID_TIME');
        }
        if (! is_string($payload['outcome']) || ! is_string($payload['period_utc']) || ! is_bool($payload['countable'])) {
            throw new DomainException('USAGE_RECEIPT_INVALID_CLAIMS');
        }

        $normalizedOutcome = strtolower(trim($payload['outcome']));
        $expectedCountable = CodeBridgeTrialAndUsagePolicy::shouldCountExecution($normalizedOutcome, false);
        $expectedWindow = CodeBridgeTrialAndUsagePolicy::monthlyWindowUtc($payload['executed_at']);

        if (
            $payload['outcome'] !== $normalizedOutcome
            || $payload['period_utc'] !== $expectedWindow['period']
            || $payload['countable'] !== $expectedCountable
        ) {
            throw new DomainException('USAGE_RECEIPT_CLAIM_MISMATCH');
        }

        return [
            'v' => self::VERSION,
            'product' => self::PRODUCT,
            'execution_id' => $payload['execution_id'],
            'tenant' => $payload['tenant'],
            'device' => $payload['device'],
            'tool_name' => $payload['tool_name'],
            'outcome' => $normalizedOutcome,
            'executed_at' => $payload['executed_at'],
            'period_utc' => $expectedWindow['period'],
            'countable' => $expectedCountable,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeJsonObject(string $segment): array
    {
        $raw = self::b64urlDecode($segment);
        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('USAGE_RECEIPT_MALFORMED');
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new DomainException('USAGE_RECEIPT_MALFORMED');
        }

        return $decoded;
    }

    private static function b64urlDecode(string $segment): string
    {
        if (! preg_match('/\A[A-Za-z0-9_-]+\z/D', $segment)) {
            throw new DomainException('USAGE_RECEIPT_MALFORMED');
        }
        $padded = strtr($segment, '-_', '+/');
        $rem = strlen($padded) % 4;
        if ($rem > 0) {
            $padded .= str_repeat('=', 4 - $rem);
        }
        $decoded = base64_decode($padded, true);
        if ($decoded === false) {
            throw new DomainException('USAGE_RECEIPT_MALFORMED');
        }

        return $decoded;
    }
}
