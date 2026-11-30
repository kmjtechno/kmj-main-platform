<?php

declare(strict_types=1);

// This file is installed from a reviewed, immutable release into the
// root-owned Elite operator directory. Never run as a web route or from Git.
ini_set('display_errors', '0');
ini_set('log_errors', '0');
error_reporting(0);
set_error_handler(static fn (): bool => true);
umask(0077);

function failClosed(string $code): never
{
    throw new RuntimeException($code);
}

/** @return array<string,mixed>|null */
function checkedRootPath(string $path, bool $directory): ?array
{
    if (is_link($path)) {
        return null;
    }
    $stat = @lstat($path);
    if (! is_array($stat) || (int) $stat['uid'] !== 0) {
        return null;
    }
    $type = (int) $stat['mode'] & 0170000;
    if ($type !== ($directory ? 0040000 : 0100000)
        || (! $directory && (int) $stat['nlink'] !== 1)) {
        return null;
    }
    $mode = (int) $stat['mode'] & 0777;
    if (($mode & 0022) !== 0 || ($directory && ($mode & 0700) !== 0700)) {
        return null;
    }

    return $stat;
}

/** @return array{dsn:string,user:string,password:string} */
function loadPublisher(string $path): array
{
    $stat = checkedRootPath($path, false);
    if (! $stat || (((int) $stat['mode'] & 0777) !== 0600)) {
        failClosed('PUBLISHER_CREDENTIAL_FILE_UNSAFE');
    }
    $text = @file_get_contents($path, false, null, 0, 4097);
    if (! is_string($text) || strlen($text) > 4096) {
        failClosed('PUBLISHER_CREDENTIAL_INVALID');
    }
    $cfg = json_decode($text, true, 8, JSON_THROW_ON_ERROR);
    if (! is_array($cfg) || count($cfg) !== 3
        || ! isset($cfg['dsn'], $cfg['user'], $cfg['password'])
        || ! is_string($cfg['dsn']) || ! is_string($cfg['user'])
        || ! is_string($cfg['password'])
        || preg_match('/\Apgsql:host=\/[A-Za-z0-9._\/-]+;dbname=[A-Za-z0-9_]{1,64}\z/D', $cfg['dsn']) !== 1
        || str_contains($cfg['dsn'], '/../') || str_contains($cfg['dsn'], '/./')
        || strlen($cfg['user']) < 1 || strlen($cfg['user']) > 128
        || strlen($cfg['password']) < 1 || strlen($cfg['password']) > 4096) {
        failClosed('PUBLISHER_CREDENTIAL_INVALID');
    }

    return $cfg;
}

/** Create once, with no overwrite, and fsync before announcing success. */
function createPrivateFile(string $path, string $bytes): void
{
    if (file_exists($path) || is_link($path)) {
        failClosed('EXISTING_PRIVATE_FILE_CONFLICT');
    }
    $fp = @fopen($path, 'x+b');
    if (! is_resource($fp)) {
        failClosed('PRIVATE_FILE_CREATE_DENIED');
    }
    try {
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $written = @fwrite($fp, substr($bytes, $offset));
            if (! is_int($written) || $written < 1) {
                failClosed('PRIVATE_FILE_WRITE_INCOMPLETE');
            }
            $offset += $written;
        }
        if (! @fflush($fp) || ! @fsync($fp)) {
            failClosed('PRIVATE_FILE_DURABILITY_UNVERIFIED');
        }
    } finally {
        fclose($fp);
    }
    $stat = checkedRootPath($path, false);
    if (! $stat || (((int) $stat['mode'] & 0777) !== 0600)
        || (int) $stat['size'] !== strlen($bytes)) {
        failClosed('PRIVATE_FILE_METADATA_UNSAFE');
    }
}

function publicKid(string $rawPublicKey): string
{
    if (strlen($rawPublicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        failClosed('ED25519_PUBLIC_INVALID');
    }

    return 'cb-license-'.substr(hash('sha256', $rawPublicKey), 0, 32);
}

function loadOrCreatePair(string $dir, bool $create): array
{
    $privatePath = $dir.'/ed25519.key';
    $kidPath = $dir.'/kid';
    if (is_link($privatePath) || is_link($kidPath)) {
        failClosed('PRIVATE_SYMLINK_DENIED');
    }
    if (! file_exists($privatePath)) {
        if (file_exists($kidPath)) {
            failClosed('PARTIAL_KEY_IDENTITY');
        }
        if (! $create) {
            failClosed('KEY_NOT_PROVISIONED');
        }
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        sodium_memzero($pair);
        try {
            createPrivateFile($privatePath, $secret);
        } finally {
            sodium_memzero($secret);
        }
    }
    $privateStat = checkedRootPath($privatePath, false);
    if (! $privateStat || (int) $privateStat['size'] !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
        || (((int) $privateStat['mode'] & 0777) !== 0600)) {
        failClosed('PRIVATE_KEY_INVALID');
    }
    $secret = @file_get_contents($privatePath, false, null, 0, 65);
    if (! is_string($secret) || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        failClosed('PRIVATE_KEY_INVALID');
    }
    try {
        $pub = sodium_crypto_sign_publickey_from_secretkey($secret);
        $probe = 'KMJ_CODEBRIDGE_ELITE_PRODUCT_KEY_SELF_TEST_V1';
        if (! sodium_crypto_sign_verify_detached(sodium_crypto_sign_detached($probe, $secret), $probe, $pub)) {
            failClosed('SIGNING_SELF_TEST_FAILED');
        }
    } finally {
        sodium_memzero($secret);
    }
    $kid = publicKid($pub);
    if (! file_exists($kidPath)) {
        if (! $create) {
            failClosed('KEY_ID_NOT_PROVISIONED');
        }
        createPrivateFile($kidPath, $kid."\n");
    }
    $kidStat = checkedRootPath($kidPath, false);
    $saved = @file_get_contents($kidPath, false, null, 0, 130);
    if (! $kidStat || (int) $kidStat['size'] > 129
        || ! is_string($saved) || ! hash_equals($kid, trim($saved))) {
        failClosed('KEY_ID_MISMATCH');
    }

    return [$kid, rtrim(strtr(base64_encode($pub), '+/', '-_'), '=')];
}

function verifyScopedRegistry(PDO $db, string $kid, string $public): bool
{
    $query = $db->query("SELECT kid, public_key, not_after FROM kslp_signing_keys WHERE purpose = 'license' AND product_id = 'KMJ_CODEBRIDGE' AND status = 'active' AND revoked_at IS NULL AND not_before <= CURRENT_TIMESTAMP AND not_after > CURRENT_TIMESTAMP");
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) > 1) {
        failClosed('MULTIPLE_ACTIVE_PRODUCT_KEYS_REVIEW_REQUIRED');
    }
    if ($rows === []) {
        return false;
    }
    $row = $rows[0];
    if (! hash_equals($kid, (string) $row['kid'])
        || ! hash_equals($public, (string) $row['public_key'])
        || strtotime((string) $row['not_after'].' UTC') <= time() + 3 * 86400) {
        failClosed('PRODUCT_KEY_REGISTRY_MISMATCH');
    }

    return true;
}

try {
    $args = $_SERVER['argv'] ?? [];
    $inspect = count($args) === 2 && $args[1] === '--inspect';
    $apply = count($args) === 3
        && $args[1] === '--apply'
        && $args[2] === 'OWNER_APPROVES_NEW_CODEBRIDGE_PRODUCT_SIGNING_KEY';
    if (! $inspect && ! $apply) {
        failClosed('EXPLICIT_MODE_REQUIRED');
    }
    if (gethostname() !== 'KMJ-elite' || ! function_exists('posix_geteuid')
        || posix_geteuid() !== 0) {
        failClosed('ROOT_ELITE_ONLY');
    }
    if (! checkedRootPath(__FILE__, false)
        || ! checkedRootPath(__DIR__, true)) {
        failClosed('ROOT_OWNED_REVIEWED_INSTALL_REQUIRED');
    }
    $spkiHelper = __DIR__.'/codebridge-issuer-public-spki.php';
    if (! checkedRootPath($spkiHelper, false)) {
        failClosed('REVIEWED_SPKI_HELPER_REQUIRED');
    }
    require_once $spkiHelper;
    $dir = '/etc/kmj-codebridge-license';
    if (! checkedRootPath($dir, true)
        || (((int) (lstat($dir)['mode'] ?? 0) & 0777) !== 0700)) {
        failClosed('PRIVATE_DIRECTORY_UNSAFE');
    }
    $cfg = loadPublisher($dir.'/publication.json');
    $db = new PDO($cfg['dsn'], $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 3,
    ]);
    unset($cfg);
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
        failClosed('LOCAL_POSTGRES_REQUIRED');
    }
    $db->exec("SET TIME ZONE 'UTC'");
    $db->exec("SET statement_timeout = '5s'");
    $db->exec("SET lock_timeout = '3s'");
    $db->beginTransaction();
    try {
        $db->query('SELECT pg_advisory_xact_lock(1934802)')->fetchColumn();
        $present = @file_exists($dir.'/ed25519.key');
        if (is_link($dir.'/ed25519.key') || is_link($dir.'/kid')) {
            failClosed('PRIVATE_SYMLINK_DENIED');
        }
        if ($apply && ! $present) {
            $active = $db->query("SELECT COUNT(*) FROM kslp_signing_keys WHERE purpose = 'license' AND product_id = 'KMJ_CODEBRIDGE' AND status = 'active' AND revoked_at IS NULL AND not_after > CURRENT_TIMESTAMP")->fetchColumn();
            if ((int) $active !== 0) {
                failClosed('EXISTING_PRODUCT_KEY_REVIEW_REQUIRED');
            }
        }
        if (! $apply && ! $present) {
            echo "SCOPED_SIGNING_KEY=NOT_READY\n";
            $db->rollBack();
            echo "SECRET_OUTPUT=NONE\n";
            exit(0);
        }
        [$kid, $public] = loadOrCreatePair($dir, $apply);
        $rawPublic = base64_decode(strtr($public, '-_', '+/').'=', true);
        if (! is_string($rawPublic) || strlen($rawPublic) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            failClosed('PUBLIC_KEY_ENCODING_INVALID');
        }
        $publicSpkiHash = codebridgePublicSpkiSha256($rawPublic);
        $registered = verifyScopedRegistry($db, $kid, $public);
        if (! $registered && $apply) {
            $statement = $db->prepare("INSERT INTO kslp_signing_keys (kid, purpose, public_key, status, product_id, not_before, not_after, revoked_at, created_at, updated_at) VALUES (?, 'license', ?, 'active', 'KMJ_CODEBRIDGE', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP + INTERVAL '400 days', NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            $statement->execute([$kid, $public]);
            $registered = verifyScopedRegistry($db, $kid, $public);
        }
        if (! $registered) {
            $db->rollBack();
            echo "PRODUCT_KEY_REGISTRY=NOT_READY\n";
            echo "SECRET_OUTPUT=NONE\n";
            exit(0);
        }
        // Read-only inspection never commits a transaction.
        if ($inspect) {
            $db->rollBack();
            echo "PRODUCT_KEY_REGISTRY=EXISTING_MATCH_PASS\n";
        } else {
            $db->commit();
            echo "PRODUCT_KEY_REGISTRY=SCOPED_ACTIVE_PASS\n";
        }
        echo "LICENSE_PUBLIC_SPKI_SHA256=".$publicSpkiHash."\n";
        echo "SIGNING_PRIVATE_KEY=ELITE_ROOT_ONLY\n";
        echo "KEY_EXPIRY=FINITE\n";
        echo "SIGNING_SERVICE=NOT_INSTALLED_OR_STARTED_BY_THIS_TOOL\n";
        echo "P520_OWNER_LEASE=NOT_CHANGED\n";
        echo "SECRET_OUTPUT=NONE\n";
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
} catch (Throwable) {
    // Never expose key material, DB credentials, key ID or exception details.
    echo "ELITE_KEY_PROVISION=BLOCKED\n";
    echo "SECRET_OUTPUT=NONE\n";
    exit(2);
}
