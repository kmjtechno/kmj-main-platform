<?php

declare(strict_types=1);

/**
 * RFC 8410 Ed25519 SubjectPublicKeyInfo DER SHA-256.
 * The public fingerprint is safe to show to the owner and can be verified
 * independently on Windows before adopting the lease verification key.
 */
function codebridgePublicSpkiSha256(string $rawPublicKey): string
{
    if (strlen($rawPublicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        throw new DomainException('INVALID_ED25519_PUBLIC_KEY');
    }
    $prefix = hex2bin('302a300506032b6570032100');
    if (! is_string($prefix)) {
        throw new RuntimeException('INVALID_SPKI_PREFIX');
    }

    return hash('sha256', $prefix.$rawPublicKey);
}
