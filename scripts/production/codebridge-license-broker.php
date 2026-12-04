<?php

declare(strict_types=1);

// Installed under a root-owned directory on Elite. Never run from a checkout.
use App\Services\Licensing\CodeBridge\CodeBridgeRenewalBroker;
use App\Services\Licensing\CodeBridge\CodeBridgeRenewalService;
use App\Services\Licensing\Kslp\KslpSigner;

ini_set('display_errors', '0');
ini_set('log_errors', '0');

try {
    if (gethostname() !== 'KMJ-elite') {
        throw new RuntimeException('ELITE_REQUIRED');
    }
    require __DIR__.'/KslpSigner.php';
    require __DIR__.'/CodeBridgeLeaseEncoder.php';
    require __DIR__.'/CodeBridgeRenewalService.php';
    require __DIR__.'/CodeBridgeRenewalBroker.php';

    $dir = getenv('CREDENTIALS_DIRECTORY');
    if (! is_string($dir) || ! str_starts_with($dir, '/run/credentials/')) {
        throw new RuntimeException('CREDENTIALS_REQUIRED');
    }
    $dbConfig = json_decode((string) file_get_contents($dir.'/database.json', false, null, 0, 4097), true, 8, JSON_THROW_ON_ERROR);
    $kid = trim((string) file_get_contents($dir.'/kid', false, null, 0, 130));
    $secret = file_get_contents($dir.'/ed25519.key', false, null, 0, 65);
    if (! is_array($dbConfig) || ! is_string($dbConfig['dsn'] ?? null)
        || ! str_starts_with($dbConfig['dsn'], 'pgsql:host=/')
        || ! is_string($dbConfig['user'] ?? null) || ! is_string($dbConfig['password'] ?? null)
        || ! preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $kid)
        || ! is_string($secret) || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        throw new RuntimeException('CREDENTIALS_INVALID');
    }
    $db = new PDO($dbConfig['dsn'], $dbConfig['user'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $ownerBinding = $dbConfig['owner_unlimited_binding'] ?? null;
    if ($ownerBinding !== null && (! is_array($ownerBinding)
        || count($ownerBinding) !== 2
        || ! is_string($ownerBinding['tenant'] ?? null)
        || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $ownerBinding['tenant'])
        || ! is_string($ownerBinding['license_id'] ?? null)
        || ! preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $ownerBinding['license_id']))) {
        throw new RuntimeException('OWNER_BINDING_INVALID');
    }
    unset($dbConfig);
    $db->exec("SET statement_timeout = '5s'");
    $db->exec("SET lock_timeout = '3s'");
    $db->exec("SET TIME ZONE 'UTC'");

    // The key is never given to the HTTP application. Signing can occur only
    // within the existing authenticated, DB-authorized renewal transaction.
    $signer = new class($db, $kid, $secret) implements KslpSigner {
        public function __construct(private PDO $db, private string $keyId, private string $secret) {}

        public function kid(): string
        {
            return $this->keyId;
        }

        public function sign(string $message): string
        {
            if (! $this->db->inTransaction() || strlen($message) > 16384) {
                throw new RuntimeException('SIGNING_DENIED');
            }
            // Read the product-bound registry row in the same transaction.
            // The key must remain valid for every instant of the lease/grace.
            $parts = explode('.', $message);
            if (count($parts) !== 2) {
                throw new RuntimeException('SIGNING_DENIED');
            }
            $claims = json_decode(sodium_base642bin($parts[1], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), true, 8, JSON_THROW_ON_ERROR);
            $query = $this->db->prepare("SELECT public_key, not_after FROM kslp_signing_keys WHERE kid = ? AND purpose = 'license' AND product_id = 'KMJ_CODEBRIDGE' AND status = 'active' AND revoked_at IS NULL AND not_before <= CURRENT_TIMESTAMP AND not_after > CURRENT_TIMESTAMP FOR SHARE");
            $query->execute([$this->keyId]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            $public = sodium_crypto_sign_publickey_from_secretkey($this->secret);
            if (! is_array($claims) || ($claims['product'] ?? null) !== 'KMJ_CODEBRIDGE'
                || ! is_int($claims['grace_until'] ?? null) || ! $row
                || strtotime((string) $row['not_after'].' UTC') <= $claims['grace_until']
                || ! hash_equals(sodium_bin2base64($public, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), (string) $row['public_key'])) {
                throw new RuntimeException('SIGNING_KEY_NOT_ACTIVE');
            }
            $signature = sodium_crypto_sign_detached($message, $this->secret);
            if (! sodium_crypto_sign_verify_detached($signature, $message, $public)) {
                throw new RuntimeException('SIGNATURE_INVALID');
            }

            return $signature;
        }
    };
    sodium_memzero($secret);
    $frame = fgets(STDIN, 8193);
    if (! is_string($frame)) {
        throw new RuntimeException('FRAME_INVALID');
    }
    $service = new CodeBridgeRenewalService($db, $signer, $ownerBinding);
    $reply = CodeBridgeRenewalBroker::handle($frame, fn (string $credential, array $request): string => $service->renew($credential, $request, time()));
    CodeBridgeRenewalBroker::writeFrame(STDOUT, $reply);
} catch (Throwable) {
    // Never log credential, JWS, DB connection string, key, or exception text.
    @fwrite(STDOUT, "{\"status\":\"unavailable\"}\n");
}
