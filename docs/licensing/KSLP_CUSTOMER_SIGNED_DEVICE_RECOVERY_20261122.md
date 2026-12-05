# KSLP Customer Device Transfer — signed recovery source-only

Status: DEFAULT OFF. This is source under review, not installed or enabled
on KMJ-elite, not complete native SDK integration and not commercial release.

This KSLP-v1 CloudOS customer transfer service uses the *same* KMJ Main
Platform license tables, server authorization, activation challenge and
audit ledger. No legacy AuthSP login, HWID reset, private keys, database
or payment credentials are imported.

## Trust boundary

Only email-verified, reauthenticated customers may transfer their own
active non-trial KMJ_CLOUDOS KSLP license. Organization licenses require
current organization membership plus license.manage capability.

The owner rollout config KMJ_CUSTOMER_DEVICE_TRANSFER_ENABLED is false
by default and must remain so until independently reviewed client SDKs and
an owner-approved signed release are verified.

The protected, CSRF-checked, 3/min rate-limited web endpoints are:

- POST /licensing/devices/transfer/{license}/challenge
  Accepts the NEW device Ed25519 public identity, returns a 5-minute
  server-stored single-use challenge, nonce and signed protocol domain
  KSLP-ACTIVATE-v1.
- POST /licensing/devices/transfer/{license}/complete
  Requires the NEW device signature on the exact
  KSLP-ACTIVATE-v1|license_id|nonce challenge, a 64-character lowercase
  hashed machine ID, UUID request idempotency key and 8–240 character audit
  reason. It ALSO requires an independent base64url Ed25519
  `device_signature` over exactly:
  `KSLP-DEVICE-TRANSFER-v1|license_id|server_identity|machine_hash|request_id|challenge_id|nonce`
  (UTF-8, ASCII separators, no trailing newline). Both signatures must
  come from the same new-device private key. Neither may be substituted
  for the other.

The client keeps its Ed25519 private key locally. A valid transfer-specific
signature prevents changing the claimed machine hash or request ID after
proof is generated. It does NOT independently attest that a software
client derived the machine hash from genuine hardware; signed native SDK
conformance remains a prerequisite for enabling this default-OFF feature.

In a PostgreSQL transaction the server locks the original license,
rechecks ownership, current organization membership/role (locking the
membership row against concurrent role change), plan, status, active
activation and the 24h server-enforced transfer cooldown. It then consumes the challenge
atomically, replaces the old binding, records an event and advances
the monotonic sequence. A failure leaves the original binding and
unused challenge intact. An exact retry cannot double-increment.

Success returns only activation_id, signed_lease_issued=false, and
device_transfer_recorded_pending_signed_lease. It does not create a
CloudOS signed lease, infer online device presence or expose hardware
identities, bootstrap secrets, keys or previous device details.

Cached signed offline leases can remain valid until their independent
24h expiration even after an online sequence advance. Clients must
enforce the stored trusted minimum sequence and clock-rollback policy.

## Deterministic native SDK interoperability vector (NON-PRODUCTION)

`apps/platform/tests/fixtures/kslp-device-transfer-v1.json` provides a **static
test-only Ed25519 seed**, a public key, a 43-character base64url nonce, two exact
UTF-8 signing messages and their canonical unpadded base64url signatures.
**Never copy the fixture private seed into a real device, server, installer or
customer provisioning flow.** Test fixtures are public and confer no trust.

C#/.NET, C++/Qt and Rust implementers must independently verify BOTH
signatures and must reproduce the exact message bytes with no JSON serialization,
trailing newline, case conversion or automatic whitespace. The signature
domains are different and cannot be substituted. Tampering with the 64-character
lowercase machine hash or request UUID must make transfer proof verification
fail. PHP sodium independently matches the fixture generated using a separate
cryptographic implementation. The automated feature test locks these bytes
to prevent breaking SDK compatibility silently.

The Rust `services/license-core/src/device_transfer.rs` module now exposes
`binding_message` and `verify_device_transfer_proofs` for native clients.
It uses the existing `ed25519-dalek` and `base64` dependencies, validates
both separate canonical unpadded signatures, rejects malformed keys/nonces
and tampering, and tests the **same static fixture** as PHP. It does not
hold or generate private keys, issue leases, identify actual hardware,
grant licenses, or change any running service. This source-only Rust proof
verifier is a narrow native component, **not a finished signed Rust SDK**
or proof that C#/.NET and C++/Qt clients have been built or conformance-tested.

This is a **protocol interoperability fixture**, not proof of attested hardware
hash derivation, device-keystore non-extractability, working native installers,
commercial entitlement, offline revocation, or successful owner authenticated
staging acceptance. Device transfer stays DEFAULT OFF.

## Must remain blocked before LIVE

Independent exact-head CI, customer role/tenant/race/invalid-signature
tests, genuine .NET/C++/Rust signed SDK conformance, complete owner
review of scope and abuse protections, stable staging, disposable
PostgreSQL+uploads restore, rollback, owner-signed immutable release
and KMJ-elite live readback. No Google VPS for Main Platform.

A UI-based reset is deliberately not advertised as active until
the approved native client can actually generate and submit its proof.
No billing, reseller grant, customer deletion or root deployment is
performed by these source changes.
