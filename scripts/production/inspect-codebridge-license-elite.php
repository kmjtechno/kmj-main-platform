<?php

declare(strict_types=1);

// Fixed, read-only, secret-free Elite operator diagnostic.
// Never import keys, change database rows, start services, or issue a lease.
ini_set('display_errors', '0');
ini_set('log_errors', '0');
error_reporting(0);
set_error_handler(static fn (): bool => true);

function mark(string $name, string $state): void
{
    echo $name.'='.$state.PHP_EOL;
}

/** @return array<string,mixed>|null */
function privateStat(string $path, bool $directory): ?array
{
    if (is_link($path)) {
        return null;
    }
    $stat = @lstat($path);
    if (! is_array($stat) || (int) $stat['uid'] !== 0 || (int) $stat['nlink'] !== ($directory ? 2 : 1)) {
        // Directory link counts are filesystem-dependent: checked below.
        if (! is_array($stat) || (int) $stat['uid'] !== 0 || (! $directory && (int) $stat['nlink'] !== 1)) {
            return null;
        }
    }
    $type = (int) $stat['mode'] & 0170000;
    if ($type !== ($directory ? 0040000 : 0100000)) {
        return null;
    }
    $permissions = (int) $stat['mode'] & 0777;
    if (($permissions & 0077) !== 0 || ($directory && ($permissions & 0700) !== 0700)
        || (! $directory && ($permissions & 0600) !== 0600)) {
        return null;
    }

    return $stat;
}

/** @return array{dsn: string, user: string, password: string, owner_unlimited_binding?: array<string,string>}|null */
function credentialSettings(string $json): ?array
{
    if (strlen($json) > 4096) {
        return null;
    }
    try {
        $settings = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        return null;
    }
    if (! is_array($settings) || ! is_string($settings['dsn'] ?? null)
        || ! is_string($settings['user'] ?? null) || ! is_string($settings['password'] ?? null)) {
        return null;
    }
    $dsn = $settings['dsn'];
    // Force Unix-domain Postgres only: no TCP, hostaddr, or DSN injection.
    if (preg_match('/\Apgsql:host=(\/[A-Za-z0-9._\/-]+);dbname=([A-Za-z0-9_]+)\z/D', $dsn, $match) !== 1
        || str_contains($match[1], '/./') || str_contains($match[1], '/../')
        || str_ends_with($match[1], '/..') || str_ends_with($match[1], '/.')
        || strlen($settings['user']) > 128 || strlen($settings['password']) > 4096) {
        return null;
    }
    if (array_key_exists('owner_unlimited_binding', $settings)) {
        $binding = $settings['owner_unlimited_binding'];
        if (! is_array($binding) || count($binding) !== 2
            || ! is_string($binding['tenant'] ?? null)
            || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $binding['tenant']) !== 1
            || ! is_string($binding['license_id'] ?? null)
            || preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/D', $binding['license_id']) !== 1) {
            return null;
        }
    }

    return $settings;
}

/** @return bool */
function unitInstalled(string $path): bool
{
    if (is_link($path)) {
        return false;
    }
    $stat = @lstat($path);

    return is_array($stat) && ((int) $stat['mode'] & 0170000) === 0100000
        && (int) $stat['uid'] === 0 && (((int) $stat['mode'] & 0022) === 0)
        && (int) $stat['nlink'] === 1;
}

$hostOk = gethostname() === 'KMJ-elite';
$rootOk = function_exists('posix_geteuid') && posix_geteuid() === 0;
mark('ELITE_HOST', $hostOk ? 'PASS' : 'BLOCKED');
mark('ROOT_IDENTITY', $rootOk ? 'PASS' : 'BLOCKED');
if (! $hostOk || ! $rootOk) {
    mark('SECRET_OUTPUT', 'NONE');
    exit(2);
}

$root = '/etc/kmj-codebridge-license';
$files = [
    'database' => $root.'/database.json',
    'kid' => $root.'/kid',
    'secret' => $root.'/ed25519.key',
];
$private = privateStat($root, true) !== null;
foreach ($files as $file) {
    $private = $private && privateStat($file, false) !== null;
}
mark('PRIVATE_CREDENTIALS', $private ? 'PASS' : 'NOT_READY');
if (! $private) {
    mark('SIGNING_KEY_PAIR', 'NOT_READY');
    mark('LOCAL_POSTGRES', 'NOT_READY');
    mark('PRODUCT_KEY_REGISTRY', 'NOT_READY');
    mark('OWNER_BINDING', 'NOT_VERIFIED');
    mark('P520_ACTIVE_OWNER_CREDENTIAL', 'NOT_READY');
    mark('P520_OWNER_DB_BINDING', 'NOT_READY');
} else {
    $settings = credentialSettings((string) @file_get_contents($files['database'], false, null, 0, 4097));
    $kid = trim((string) @file_get_contents($files['kid'], false, null, 0, 130));
    $secret = @file_get_contents($files['secret'], false, null, 0, 65);
    $keyOk = is_string($secret) && strlen($secret) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES
        && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $kid) === 1;
    $public = null;
    if ($keyOk) {
        try {
            $public = sodium_crypto_sign_publickey_from_secretkey($secret);
            $probe = 'KMJ-CODEBRIDGE-LICENSE-DOCTOR-V1';
            $keyOk = sodium_crypto_sign_verify_detached(
                sodium_crypto_sign_detached($probe, $secret), $probe, $public
            );
        } catch (Throwable) {
            $keyOk = false;
        }
    }
    if (is_string($secret)) {
        sodium_memzero($secret);
    }
    mark('SIGNING_KEY_PAIR', $keyOk ? 'PASS' : 'NOT_READY');
    mark('OWNER_BINDING', $settings === null ? 'NOT_VERIFIED'
        : (isset($settings['owner_unlimited_binding']) ? 'CONFIGURED_UNVERIFIED' : 'NOT_CONFIGURED'));

    $ownerBinding = $settings['owner_unlimited_binding'] ?? null;
    $db = null;
    if ($settings !== null) {
        try {
            $db = new PDO($settings['dsn'], $settings['user'], $settings['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 3,
            ]);
            $db->exec('SET default_transaction_read_only = on');
            $db->exec("SET statement_timeout = '3s'");
        } catch (Throwable) {
            $db = null;
        }
    }
    unset($settings);
    mark('LOCAL_POSTGRES', $db instanceof PDO ? 'PASS' : 'NOT_READY');
    $p520 = ['credential' => 'NOT_READY', 'owner_binding' => 'NOT_READY'];
    $doctorHelper = __DIR__.'/codebridge-p520-owner-db-readiness.php';
    if ($db instanceof PDO && unitInstalled($doctorHelper)) {
        try {
            require_once $doctorHelper;
            $p520 = codebridgeP520DatabaseReadiness($db, $ownerBinding, time());
        } catch (Throwable) {
            $p520 = ['credential' => 'NOT_READY', 'owner_binding' => 'NOT_READY'];
        }
    }
    mark('P520_ACTIVE_OWNER_CREDENTIAL', $p520['credential']);
    mark('P520_OWNER_DB_BINDING', $p520['owner_binding']);
    $registryOk = false;
    if ($keyOk && $db instanceof PDO && is_string($public)) {
        try {
            $stmt = $db->prepare("SELECT public_key, not_after FROM kslp_signing_keys WHERE kid = ? AND purpose = 'license' AND product_id = 'KMJ_CODEBRIDGE' AND status = 'active' AND revoked_at IS NULL AND not_before <= CURRENT_TIMESTAMP AND not_after > CURRENT_TIMESTAMP");
            $stmt->execute([$kid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $expected = sodium_bin2base64($public, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $registryOk = is_array($row)
                && hash_equals($expected, (string) $row['public_key'])
                && strtotime((string) $row['not_after'].' UTC') > time() + 172800;
        } catch (Throwable) {
            $registryOk = false;
        }
    }
    mark('PRODUCT_KEY_REGISTRY', $registryOk ? 'PASS' : 'NOT_READY');
}
$socketPath = '/run/kmj-codebridge-license.sock';
$socket = @lstat($socketPath);
$group = function_exists('posix_getgrnam') ? posix_getgrnam('kmjprod') : false;
$socketOk = is_array($socket) && ! is_link($socketPath)
    && ((int) $socket['mode'] & 0170000) === 0140000
    && (int) $socket['uid'] === 0
    && is_array($group) && (int) $socket['gid'] === (int) $group['gid']
    && (((int) $socket['mode'] & 0777) === 0660);
mark('RENEWAL_SOCKET', $socketOk ? 'PASS' : 'NOT_READY');
$unitOk = unitInstalled('/etc/systemd/system/kmj-codebridge-license.socket')
    && unitInstalled('/etc/systemd/system/kmj-codebridge-license@.service');
mark('SERVICE_UNIT_FILES', $unitOk ? 'PRESENT_UNVERIFIED' : 'NOT_READY');
mark('LIVE_HTTP_RENEWAL', 'NOT_TESTED');
mark('WINDOWS_SIGNED_OWNER_LEASE', 'NOT_TESTED');
mark('SECRET_OUTPUT', 'NONE');
// Inspection never grants an activation or modifies production.
// Nonzero until protected rollout tests prove the remaining live gates.
exit(0);
