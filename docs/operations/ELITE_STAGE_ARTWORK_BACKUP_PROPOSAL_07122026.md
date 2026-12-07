# ELITE staging artwork backup — source-only proposal (07122026)

Status: **NOT INSTALLED OR EXECUTED ON KMJ-elite**. This review branch is the first isolated storage-safety component of [#945](https://github.com/kmjtechno/kmj-main-platform/issues/945), not the complete one-click Stage → Verify → Deploy feature. The existing live release, protected approval, staging pointer and Mail Engine are outside its scope.

## Purpose

The canonical `storage/app/private/product-artwork` link must remain a **link** to `/home/kmjstage/shared/product-artwork`; it must never be followed while archiving `storage/app`. At the same time, the *actual content* in that separate shared artwork directory must be archived and SHA-256 checked, rather than accepting a symlink-only backup.

`scripts/operations/elite_stage_artwork_snapshot.py` implements separate private `storage.tar.gz` and `artwork.tar.gz` archives, no-follow inode and content checks, safe archive-member readback without extracting symlinks, and a private manifest with both artifact SHA-256 values. It rejects unexpected links, special nodes, hardlinks, changed files, cross-device directories, invalid names, unexpected archive members, archive traversal, duplicate entries and mismatched content. No network, DB calls, customer data output, production operation or dynamic executable/argv is allowed.

## Operator admission (review required; no automatic install)

1. Independently verify actual staging `<40-char-stage-sha>`, the release identity and all writers. Do not use an outdated approval or source candidate merely because hosted CI is green.
2. A separately reviewed operator should provision `/var/backups/kmj-platform/staging-artwork-snapshots` as a **root-owned, private (0700)** real directory, then verify available space and staging-only writer exclusion. This helper will not provision a privileged directory or stop writers itself.
3. For pointer preflight only, after root/host/install attestation:
   `python3 -I -B scripts/operations/elite_stage_artwork_snapshot.py --expected-stage-sha <40-char-stage-sha> --candidate-sha <40-char-new-candidate-sha>`
4. Only after the preceding evidence is independently accepted, adding `--backup` creates a **new** directory named by full candidate SHA. It rejects reuse, stores both archives and a manifest as 0600 files in a private directory, and verifies their bytes before issuing `STAGE_ARTWORK_BACKUP=PASS`. Incomplete runs remain private for owner inspection; they are never automatically deleted, overwritten or called successful.

5. After an interrupted or completed run, the separate read-only `--verify-existing` mode rechecks the same private snapshot directory's root-only permissions, exact stage/candidate identity, complete manifest schema and SHA-256 of **both** archives. It also safely streams and validates archive members without extraction: prefixes, relative paths, canonical link, directory ancestry, file bytes and aggregate member counts must agree with the private manifest. A mismatched archive, malformed/traversal tar, dishonest counter, manifest symlink or stale identity is refused. This is only private snapshot readback, **not** a source parity, writer-exclusion, offsite restore or production approval. Re-run only after separately verifying stage identity. An existing snapshot is never overwritten or auto-deleted.


**Receipt semantics:** a locally verified archive reports `STAGE_ARTWORK_LOCAL_SNAPSHOT=PASS` together with `WRITER_EXCLUSION=NOT_ATTESTED`, `OFFSITE_RESTORE=NOT_VERIFIED` and `PRODUCTION=UNCHANGED`. These are intentionally not `BACKUP=PASS` or release-admission markers. Writers are not quiesced by this helper; successful archive integrity cannot independently establish a consistent point-in-time application backup.

**Do not blindly extract the absolute canonical symlink from the storage archive.** A separately audited isolated restore must reconstruct the exact canonical link under trusted staging ownership and independently restore artwork from its dedicated archive.

## Non-goals and release gates

This receipt does **not** attest writer quiescence, independently restored database, encrypted offsite copy, remote SHA/recipient verification, production rollback, live authenticated owner/customer/payment/licensing QA, or owner-signed release approval. Every one of those remains a separate fail-closed gate before production activation. It does not change the production verifier, approval manifest, stage/production services, FPM, Nginx or any release pointer.

Offline tests: `python3 -B -m unittest scripts/test_elite_stage_artwork_snapshot.py -v` (all tests use temporary mock directories; no root access required).
