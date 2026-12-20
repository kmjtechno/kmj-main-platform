<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use App\Services\Licensing\OmniDesk\OmniDeskSigner;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Database-backed Ed25519 signer whose secret key stays encrypted at rest
 * via Laravel Crypt and is decrypted only in-memory for the sign call.
 */
final class DatabaseProductSigner implements KslpSigner, OmniDeskSigner
{
    public function __construct(
        private readonly string $kid,
        private readonly string $encryptedPrivateKey,
    ) {}

    public function kid(): string
    {
        return $this->kid;
    }

    public function sign(string $canonicalPayload): string
    {
        try {
            $encoded = Crypt::decryptString($this->encryptedPrivateKey);
        } catch (Throwable) {
            throw new DomainException('KSLP_SIGNING_KEY_DECRYPT_FAILED');
        }

        $secret = base64_decode($encoded, true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new DomainException('KSLP_SIGNING_KEY_INVALID');
        }

        try {
            return sodium_crypto_sign_detached($canonicalPayload, $secret);
        } finally {
            sodium_memzero($secret);
        }
    }
}
