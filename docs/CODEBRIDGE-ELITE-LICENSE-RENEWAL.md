# Elite-only CodeBridge license renewal

Production diagnosis 2026-11-30: license API enabled, sodium available, existing KslpSigner unbound, zero active license keys. Windows device remains in free mode. The broker is default-off and must not be enabled before the following gates.

## Architecture

HTTP authentication input is forwarded over a fixed root-owned local Unix socket accessible only to the existing production PHP group. A socket-activated DynamicUser service owns the renewal transaction. It uses the unchanged CodeBridgeRenewalService to validate device credential, tenant, activation, license, plan, limits and monotonic sequence. No raw-signing RPC exists. The private key is provided only to the dedicated service through systemd LoadCredential. Only a currently active, finite-validity, KMJ_CODEBRIDGE-scoped registry key matching the loaded public key may sign. Key expiry must cover the entire signed grace interval. The private signing key is not readable by PHP-FPM, written to the web root, or shared with CloudOS/OmniDesk.

## Required operator deployment gates

1. Review exact source SHA and CI; test the broker in isolated staging with separate disposable database and test keys. Verify valid signed renewal, invalid credential denial, cross-tenant denial, rollback on unavailable signer, key expiry/revocation, registry mismatch, key rotation and concurrent renewal.
2. On KMJ-elite only, provision a dedicated PostgreSQL identity with audited minimum permissions for the existing renewal transaction, including row locks, lease counter and audit insertion. No DDL, superuser, unrelated data writes or credentials from staging. Use a local Unix socket DSN. Prepare root-owned 0700 /etc/kmj-codebridge-license; the three root-only 0600 credential files are database.json (dsn/user/password), kid (ASCII identifier), and ed25519.key (raw 64-byte sodium secret key). Generate the key locally only after operator approval, preserve it in protected backup, and publish only its canonical base64url public key via the reviewed KslpKeyRegistry API with purpose license, product KMJ_CODEBRIDGE, active status, finite expiry. Never use an unscoped key. Do not rotate, replace or expose an existing key.
3. Copy the exact reviewed broker script plus KslpSigner.php, CodeBridgeLeaseEncoder.php, CodeBridgeRenewalService.php and CodeBridgeRenewalBroker.php from the exact reviewed release into a root-owned 0755 /usr/local/lib/kmj-codebridge-license directory (files root-owned, non-writable by service). Install reviewed socket and template units. Validate native systemd and PHP/PDO/sodium availability and effective socket ACL. Start only the socket. Confirm a credential-free invalid request denies without database changes. Do not disclose signed tokens.
4. Deploy the reviewed application via existing protected staging-to-live process, explicitly enable CODEBRIDGE_RENEWAL_BROKER_ENABLED, refresh approved configuration cache. No fallback to a web-process signer when broker is enabled. Verify product-scoped /api/v1/codebridge/license-keys and an authenticated existing device renewal, with signature checked independently on the device.
5. Windows client must separately install a verified signed entitlement with owner-private native ACL and trusted CodeBridge public-key pin, preserve enrollment, and verify real execution capacity. A plan active in the dashboard is not proof of a device lease.

Rollback: turn off the broker feature gate via reviewed configuration procedure, stop the dedicated socket only, retain key and database sequence history, restore the previous protected release if necessary. Never reset lease sequence or delete/recreate the license.

This source change does not itself generate a key, modify a production database, install units, activate a release, or grant Windows concurrency. Production activation requires actual end-to-end receipts.

## Internal owner resource-only mode

Optional root-only database.json property owner_unlimited_binding is an object with exactly tenant and license_id, matching the owner's existing active internal owner license. Omit it for all ordinary installations. The broker, not an HTTP caller, selects the identity. Legacy numeric device/job fields remain unchanged for older agents, while a new signed owner_unlimited claim removes the commercial slot cap on upgraded agents. CPU, memory, disk, queue, permission, revocation and lease validity checks remain mandatory. No commercial expiry is changed by this patch. Do not publish this binding in source, logs or the browser. Verify authentic signed renewal and live scheduler capacity before claiming unlimited mode is active.

## Root-only preflight before any provisioning

On the reviewed Elite release, run only the exact read-only PHP diagnostic
`php8.4 -d display_errors=0 -d log_errors=0 scripts/production/inspect-codebridge-license-elite.php`
from a root-owned immutable copy of the approved source. Confirm the source SHA
and host before invoking it. The doctor never generates a key, starts a socket,
writes a database record, renews a lease, or changes PHP-FPM configuration. It
never displays a key, bearer token, public key, kid, DSN, or owner UUID.

Its markers distinguish root-only private credential ACLs, Ed25519 key
consistency, local Unix-socket PostgreSQL connectivity, active
`KMJ_CODEBRIDGE` product-scoped public registry matching the private key,
owner identity binding configuration, socket ownership/mode and installed unit
file presence. `PRESENT_UNVERIFIED` only means file metadata was acceptable,
not that systemd enabled or started a service. All unchecked live renewal and
Windows lease gates remain `NOT_TESTED`. This preflight does not authorize
activation and must not be used as a production PASS receipt.

A missing or unsafe file is reported by status only. The root-only credential
JSON must contain a local `pgsql:host=/...;dbname=...` DSN; external TCP
PostgreSQL is forbidden. Credential directory and files must be root-owned
and free of broad group/other permissions. The socket must be owned by root,
group `kmjprod`, mode `0660`, never a symlink or a regular file.

The independent acceptance sequence remains: source CI and review; isolated
staging test with test key; explicit owner-authorized root deployment of
approved exact SHA; scoped DB role and active registry key; socket/HTTP renewal
and Ed25519 verification; signed Windows activation and post-restart resource
capacity. Do not set the feature gate if any precursor fails.
