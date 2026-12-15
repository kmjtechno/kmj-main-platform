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

## No-clobber product signing-key initialization (source-only)

The reviewed CLI \`scripts/production/provision-codebridge-license-key.php\`
addresses the initially missing \`KMJ_CODEBRIDGE\` license-signing key without
sharing private keys with PHP-FPM or any browser. Run it **only** on KMJ-elite,
from a root-owned immutable installation of the **exact reviewed** source
with a separate owner-approved activation confirmation. In its default
\`--inspect\` mode, it does not create or register a key. The only write mode
is \`--apply OWNER_APPROVES_NEW_CODEBRIDGE_PRODUCT_SIGNING_KEY\` and it
must not be invoked until the independent key, PostgreSQL privilege and
production release preflights are accepted. Do not run this script from
a mutable checkout, another VPS, a CI runner, or a web process.

Provision the directory \`/etc/kmj-codebridge-license\` root-owned mode
\`0700\`. The CLI requires a root-owned mode \`0600\` file
\`publication.json\` containing exactly \`dsn\`, \`user\` and \`password\`
for a **separate** local PostgreSQL publication identity. Its DSN must use
a Unix socket: \`pgsql:host=/var/run/postgresql;dbname=<approved_db>\`.
The publication role should have only the minimum SELECT/INSERT rights on
the existing \`kslp_signing_keys\` table (and required schema usage), with
NO SUPERUSER, DDL, license/activation updates, grant options, or access to
private signing material. This is **not** the runtime renewal identity in
\`database.json\`. Create both roles through the existing owner-approved
Elite DB administration boundary; do not let a Laravel HTTP process perform
key creation. The product-scope migration for \`product_id\` must have
already run and must be verified before activation.

The key initializer uses sodium Ed25519, an exclusive no-overwrite 0600
private key file, a deterministic public-key-derived key ID, fsync, local
sign-and-verify self-test, a product-scoped transaction and a fixed 400-day
finite expiry. It refuses an unrelated active CodeBridge product key or any
mismatched existing key record. It may safely resume a matching incomplete
publication without overwriting the private key. A database failure after
file creation leaves a root-private *unpublished* key for explicit review;
it never deletes or replaces signing material automatically. Other KMJ
products' keysets are never touched.

A successful register operation does **not** install/start systemd units,
enable the renewal route, issue a license, modify existing Owner Plan
expiry, restart an agent, or prove P520 has an active signed entitlement.
The required next gates remain: separate least-privilege **runtime**
\`database.json\`; trusted immutable source and systemd socket/service
installation; FPM-to-socket group identity verification; protected
Main Platform deployment and feature gate; authenticated signed renewal;
independently pinned Ed25519 public-key distribution; Windows native signed
runtime and private ACL activation; resource-aware concurrent-job smoke.
Every stage fails closed and preserves the existing production release
until separate owner-authorized activation.

The source contains a separate root-reviewed
\`codebridge-issuer-public-spki.php\` helper. On successful verified registry
registration the CLI prints **only** \`LICENSE_PUBLIC_SPKI_SHA256\`, an
Ed25519 RFC 8410 SPKI SHA-256 fingerprint. This value is a public trust
bootstrap receipt (not a bearer credential or private key). Separately
compare it against the P520 public-key material before creating the
owner-private \`owner-public-keys.json\`. Do not trust a hash calculated
solely from an unauthenticated remote endpoint. CI verifies the derivation
against an independent Ed25519 public-key test vector.

## Exact owner-device database admission

Before enabling P520 signed renewal, the root-only doctor additionally checks
the fixed existing Studio device identity against the authoritative database,
without reading or displaying its private gateway bearer credential.
\`P520_ACTIVE_OWNER_CREDENTIAL=ACTIVE_DB_RECORD_PASS\` requires exactly
one nonrevoked, nonexpired device credential with matching live activation,
server identity and active, unexpired \`KMJ_CODEBRIDGE\` Owner license.
\`P520_OWNER_DB_BINDING=EXACT_OWNER_RECORD_PASS\` further requires the
root-private \`owner_unlimited_binding\` tenant/license tuple to match that
record exactly. No tenant ID, license UUID, token hash or public key is printed.
A duplicate/ambiguous record, mismatched owner binding, expired credential,
revocation or missing DB privilege returns \`NOT_READY\`, never a new
entitlement.

This is a **DB-only preflight**. A positive result cannot prove the Windows
device possesses the matching token, the live HTTP endpoint can renew,
the signature verifies on P520, or the agent's effective concurrency changed.
The signer, protected release and native Windows acceptance remain separate
mandatory gates.

## Product-bound policy admission (source candidate)

Renewal and enrollment must resolve the active plan through its parent
licensing-enabled CodeBridge product. The canonical `kmj-codebridge`
product may be sandbox or active; the existing active legacy `codebridge`
slug is supported only for non-owner plans. The internal owner plan must
belong to the canonical product and retain its internal pricing model.
A matching plan code on an unrelated or disabled product is not authority.

Before deploying this change, independently check the existing product/plan
bindings and the isolated renewal broker's least-privilege database role.
The query requires reads of plan code, status, product ID, pricing model,
features and limits, and product ID, slug, status and licensing-enabled
flag. Missing read permission or a mismatched legacy binding blocks release;
do not grant broad database access or rewrite production product records
to make a candidate pass. Validate signed owner and non-owner renewals
and denied foreign-product cases against the reviewed staging contract.
This source change grants no privileges or commercial activation.
