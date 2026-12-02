<?php

declare(strict_types=1);

require __DIR__.'/../../scripts/production/codebridge-issuer-public-spki.php';

// RFC 8032 Ed25519 test vector #1 public key, encoded into RFC 8410 SPKI.
$public = hex2bin('d75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a');
if (! is_string($public)
    || codebridgePublicSpkiSha256($public) !== '06e3fd8fda29bb60ab59557de61edb0aecdb231134be30e75b455f8e1b792fa9') {
    throw new RuntimeException('ED25519_SPKI_GOLDEN_MISMATCH');
}
foreach (['', 'x', str_repeat('z', 33)] as $invalid) {
    try {
        codebridgePublicSpkiSha256($invalid);
        throw new RuntimeException('EXPECTED_INVALID_ED25519_KEY');
    } catch (DomainException) {
        // Expected: reject non-32-byte Ed25519 public material.
    }
}
echo "CodeBridge issuer public SPKI SHA-256 vector: PASS\n";
