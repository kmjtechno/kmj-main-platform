# KMJ Main Platform — owner-key backup pair integrity hardening (07122026 IST)

**Source-only proposal. Nothing has been installed, restarted, enabled, uploaded, decrypted or restored.** This work fixes a local owner-key encrypted archive publication gap; it is not a Main Platform production release gate PASS. Existing owner-disabled `kmj-elite-offsite-backup.timer` stays **disabled** as required by `docs/operations/ELITE_HEALTH_OWNER_DISABLED_OFFSITE.md`. The owner-key vault is a distinct component.

## Previously unsafe condition

The existing `scripts/kmj-owner-key-backup-vault.sh` printed `OWNER_VAULT=ALREADY_PRESENT` whenever the `<stamp>.tar.age` path existed, without validating its `<stamp>.tar.age.sha256` sidecar, ownership, hardlink count, mode or actual ciphertext digest. Thus an orphan/tampered cipher could be mistaken for a complete paired local archive. Publication used `mv -n`, whose collision behavior need not return an error and which cannot prove both parts were newly published.

## New contract (not installed)

- Refuse an existing vault directory symlink **before** any permission change. The vault directory must be private (0700) and owned by the invoking identity.
- Before `ALREADY_PRESENT_VERIFIED`, require both archive and sidecar to be regular, unsymlinked, single-link, owned and 0600; the sidecar must contain exactly one expected SHA-256 line and agree with the freshly hashed AGE ciphertext. An absent, malformed, writable, tampered or partly published pair fails closed and is **never overwritten or deleted**.
- A new encrypt pass uses a unique `mktemp` file; exact create-if-absent `ln` publishes the sidecar first, then cipher. A conflict or crash leaves a recognizable incomplete pair and fails the next run. Publish success requires the same complete-pair verification.
- Every result includes `RESTORE_PROVEN=NO`. A matching local cipher hash is **not** key custody, decryption, independent remote copy, independent database/upload restore or operational RPO/RTO evidence.
- The owner-only timer installer's source hash is re-pinned to the new **exact** immutable script contents (`9c31e5cba3b1558b80e0419132af5914acb49275ecf36899405716c93642e227`). Before any future install it snapshots the current executable plus both unit files into a unique private rollback directory. Before making changes it also reads the existing owner-key timer's enabled/active state; unsupported states are rejected. If timer enablement fails midway, rollback stops the newly activated timer, restores the previous executable and units, restores the timer's prior enabled/active state, and verifies both before reporting rollback success. On any install/verification failure it refuses to report a successful rollback if restoration, daemon reload or timer-state recovery fails. This is a *future* install admission check; it does **not** change the installed unit or enable any timer by a PR merge.

**Root backup directory safety:** future installer validates `/var/backups/kmj-owner-vault` is not a symlink and, when already present, is exactly root-owned mode 0700. It no longer chmods an arbitrary existing target. Any path identity/mode drift fails closed and the reviewed rollback is attempted. A missing directory may be newly created only at the fixed vault path.

**Installer acceptance is fail-closed:** before enabling the distinct `kmj-owner-key-vault.timer`, the owner-only installer now requires the actual one-shot vault service to start, return `Result=success` and `ExecMainStatus=0`. It then checks that the separate owner-key timer is both enabled and active before printing `INSTALLED`. Failure at any stage invokes the backed-up installer rollback and returns nonzero, rather than ignoring a failed archive service. This does **not** switch on the separately owner-disabled `kmj-elite-offsite-backup.timer`, and it does not demonstrate decryption, upload transfer or an independent restore.

## Offline QA and next recovery gate

The existing `Backup Archive Contract - Exact Head` GitHub workflow tests real age X25519 round-trip using disposable fixture keys, plus integrity, tamper, orphan, link/hardlink and unsafe-mode cases. Run the exact-head Python vault tests, source installer pin test, Bash syntax and full CI before independent review.

**Off-host recovery remains unverified.** A future owner-approved drill needs the owner's offline AGE private key at a separately controlled destination, a verified whole-snapshot checksum/cipher copy, a new isolated PostgreSQL database + all uploads restore, matching counts/schema, a rollback rehearsal and a signed receipt. Do not export the private key to ELITE, GitHub, ChatGPT, or the unapproved Google VPS. Never claim a fresh sealed cipher or an owner-disabled remote timer is independent DR.
