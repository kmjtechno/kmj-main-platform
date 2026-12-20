<?php

declare(strict_types=1);

require __DIR__.'/../../scripts/production/codebridge-p520-owner-db-readiness.php';

$now = 1796040000;
$db = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$db->exec('CREATE TABLE codebridge_device_credentials (id TEXT PRIMARY KEY, tenant_id TEXT, license_id TEXT, device_id TEXT, activation_id TEXT, server_identity TEXT, revoked_at TEXT, expires_at_epoch INTEGER)');
$db->exec('CREATE TABLE kslp_activations (id TEXT, license_id TEXT, server_identity TEXT, deactivated_at TEXT)');
$db->exec('CREATE TABLE kslp_licenses (id TEXT, customer_id TEXT, product TEXT, status TEXT, plan TEXT, revoked_at TEXT, starts_at TEXT, expires_at TEXT)');
$db->exec('CREATE TABLE products (id TEXT PRIMARY KEY, slug TEXT, status TEXT, licensing_enabled BOOLEAN)');
$db->exec('CREATE TABLE plans (id TEXT PRIMARY KEY, product_id TEXT, code TEXT, status TEXT, pricing_model TEXT, features TEXT, limits TEXT)');
$db->exec("INSERT INTO products VALUES ('product-a','kmj-codebridge','sandbox',TRUE)");
$db->exec("INSERT INTO plans VALUES ('plan-a','product-a','codebridge.owner','active','internal','{}','{}')");
$binding = ['tenant' => 'tenant-a', 'license_id' => 'license-a'];
$device = 'kmj-kmj-calibration-studio-desktop-5fvjmet';
$start = gmdate('Y-m-d H:i:s', $now - 3600);
$expires = gmdate('Y-m-d H:i:s', $now + 86400);
$db->prepare('INSERT INTO codebridge_device_credentials VALUES (?,?,?,?,?,?,NULL,?)')
    ->execute(['cred-a', 'tenant-a', 'license-a', $device, 'active-a', 'ed25519:a', $now + 86400]);
$db->prepare('INSERT INTO kslp_activations VALUES (?,?,?,NULL)')
    ->execute(['active-a', 'license-a', 'ed25519:a']);
$db->prepare('INSERT INTO kslp_licenses VALUES (?,?,?,?,?,NULL,?,?)')
    ->execute(['license-a', 'tenant-a', 'KMJ_CODEBRIDGE', 'active', 'owner', $start, $expires]);

function verify(PDO $db, ?array $binding, int $now, string $credential, string $owner): void
{
    $facts = codebridgeP520DatabaseReadiness($db, $binding, $now);
    if ($facts !== ['credential' => $credential, 'owner_binding' => $owner]) {
        throw new RuntimeException('P520_OWNER_DB_READINESS_MISMATCH');
    }
}

verify($db, $binding, $now, 'ACTIVE_DB_RECORD_PASS', 'EXACT_OWNER_RECORD_PASS');
$db->exec("UPDATE products SET status='active'");
verify($db, $binding, $now, 'ACTIVE_DB_RECORD_PASS', 'EXACT_OWNER_RECORD_PASS');
$db->exec("UPDATE products SET slug='kmj-omnidesk'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("UPDATE products SET slug='codebridge'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("UPDATE products SET slug='kmj-codebridge', licensing_enabled=FALSE");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("UPDATE products SET licensing_enabled=TRUE, status='archived'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("UPDATE products SET status='sandbox'");
$db->exec("UPDATE plans SET pricing_model='subscription'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("UPDATE plans SET pricing_model='internal', status='inactive'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("UPDATE plans SET status='active'");
$db->exec("INSERT INTO plans VALUES ('plan-b','product-a','codebridge.owner','active','internal','{}','{}')");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("DELETE FROM plans WHERE id='plan-b'");
verify($db, $binding, $now, 'ACTIVE_DB_RECORD_PASS', 'EXACT_OWNER_RECORD_PASS');
verify($db, null, $now, 'ACTIVE_DB_RECORD_PASS', 'NOT_READY');
verify($db, ['tenant' => 'different', 'license_id' => 'license-a'], $now, 'ACTIVE_DB_RECORD_PASS', 'NOT_READY');
verify($db, ['tenant' => 'tenant-a', 'license_id' => 'different'], $now, 'ACTIVE_DB_RECORD_PASS', 'NOT_READY');

$db->exec("UPDATE kslp_activations SET deactivated_at='2026-01-01'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec('UPDATE kslp_activations SET deactivated_at=NULL');
$db->exec("UPDATE kslp_licenses SET plan='professional'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec("UPDATE kslp_licenses SET plan='owner'");
$db->exec("UPDATE kslp_licenses SET revoked_at='2026-01-01'");
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');
$db->exec('UPDATE kslp_licenses SET revoked_at=NULL');

$db->prepare('INSERT INTO codebridge_device_credentials VALUES (?,?,?,?,?,?,NULL,?)')
    ->execute(['cred-b', 'tenant-a', 'license-a', $device, 'active-a', 'ed25519:a', $now + 86400]);
verify($db, $binding, $now, 'NOT_READY', 'NOT_READY');

echo "P520 owner database-only readiness: PASS\n";
