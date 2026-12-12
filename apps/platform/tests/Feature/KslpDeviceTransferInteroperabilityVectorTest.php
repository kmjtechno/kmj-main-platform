<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class KslpDeviceTransferInteroperabilityVectorTest extends TestCase
{
    public function test_nonproduction_cross_language_vector_binds_canonical_activation_and_transfer_bytes(): void
    {
        $vector = json_decode(
            (string) file_get_contents(base_path('tests/fixtures/kslp-device-transfer-v1.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertSame('NON_PRODUCTION_DETERMINISTIC_INTEROPERABILITY_TEST_ONLY', $vector['purpose']);
        self::assertSame('KSLP-DEVICE-TRANSFER-v1', $vector['protocol']);

        $seed = hex2bin($vector['seed_hex_test_only']);
        self::assertNotFalse($seed);
        $pair = sodium_crypto_sign_seed_keypair($seed);
        $publicKey = sodium_crypto_sign_publickey($pair);
        $secretKey = sodium_crypto_sign_secretkey($pair);

        $identity = 'ed25519:'.self::b64(sodium_crypto_sign_publickey($pair));
        self::assertSame($vector['server_identity'], $identity);

        $activationMessage = implode('|', [
            'KSLP-ACTIVATE-v1',
            $vector['license_id'],
            $vector['nonce'],
        ]);
        $transferMessage = implode('|', [
            'KSLP-DEVICE-TRANSFER-v1',
            $vector['license_id'],
            $identity,
            $vector['machine_hash'],
            $vector['request_id'],
            $vector['challenge_id'],
            $vector['nonce'],
        ]);
        self::assertSame($vector['activation_message_utf8'], $activationMessage);
        self::assertSame($vector['transfer_message_utf8'], $transferMessage);
        self::assertSame(
            $vector['activation_signature_base64url'],
            self::b64(sodium_crypto_sign_detached($activationMessage, $secretKey)),
        );
        self::assertSame(
            $vector['device_signature_base64url'],
            self::b64(sodium_crypto_sign_detached($transferMessage, $secretKey)),
        );

        $activationSignature = self::decode($vector['activation_signature_base64url']);
        $deviceSignature = self::decode($vector['device_signature_base64url']);
        self::assertTrue(sodium_crypto_sign_verify_detached(
            $activationSignature, $activationMessage, $publicKey,
        ));
        self::assertTrue(sodium_crypto_sign_verify_detached(
            $deviceSignature, $transferMessage, $publicKey,
        ));
        self::assertFalse(sodium_crypto_sign_verify_detached(
            $deviceSignature,
            str_replace($vector['machine_hash'], str_repeat('c', 64), $transferMessage),
            $publicKey,
        ));
        self::assertFalse(sodium_crypto_sign_verify_detached(
            $deviceSignature,
            str_replace($vector['request_id'], '87654321-1234-4123-8123-1234567890ac', $transferMessage),
            $publicKey,
        ));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        $raw = base64_decode(strtr($value, '-_', '+/'), true);
        self::assertNotFalse($raw);

        return $raw;
    }
}
