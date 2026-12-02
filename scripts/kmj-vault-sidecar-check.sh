#!/usr/bin/env bash
# KMJ vault cipher vs sidecar check (read-only, counts only).
#
# For every <stamp>.tar.age in the vault with a <stamp>.sha256 sidecar (V3 naming: "<sha256>  <stamp>.tar.age\n"), recompute
# the cipher's SHA-256 and compare it with the sidecar. Never decrypts, never reads a
# key, never prints names or hashes, deletes nothing. Closes only the gap
# "cipherDigestComparedToSidecar"; it does not prove the cipher can be decrypted or restored.
#
# Opt-in --inspect returns counts without creating, changing or deleting files.
# The no-argument receipt-producing behavior remains backward compatible.
# Env: KMJ_VAULT_DIR, KMJ_VAULT_RECEIPT_DIR, KMJ_ALLOW_NONROOT_FOR_TESTS
set -Eeuo pipefail
umask 077

mode="${1:-}"
[[ $# -eq 0 || ( $# -eq 1 && "$mode" == --inspect ) ]] || { echo 'VAULT_SIDECAR_CHECK=BLOCKED_ARGUMENTS' >&2; exit 2; }

VAULT="${KMJ_VAULT_DIR:-/var/backups/kmj-elite-offsite-encrypted}"
RECEIPT_DIR="${KMJ_VAULT_RECEIPT_DIR:-/var/lib/kmj-restore-drill}"
fail() { echo "VAULT_SIDECAR_CHECK=FAIL:$1" >&2; exit "${2:-1}"; }
[[ "$(id -u)" == 0 || "${KMJ_ALLOW_NONROOT_FOR_TESTS:-}" == 1 ]] || fail ROOT_REQUIRED 2
command -v sha256sum >/dev/null 2>&1 || fail MISSING_sha256sum 2
command -v cmp >/dev/null 2>&1 || fail MISSING_cmp 2
[[ -d "$VAULT" && ! -L "$VAULT" ]] || fail VAULT_DIR_MISSING 4

total=0; ok=0; mismatch=0; bad_format=0; missing_sidecar=0; orphan_sidecar=0
for c in "$VAULT"/*.tar.age; do
  [[ -e "$c" || -L "$c" ]] || continue
  [[ -f "$c" && ! -L "$c" ]] || { bad_format=$((bad_format+1)); continue; }
  # A matching sidecar alone is not enough: require a canonical, real UTC stamp.
  filename="$(basename -- "$c")"
  stamp="${filename%.tar.age}"
  if [[ ! "$stamp" =~ ^[0-9]{8}T[0-9]{6}Z$ ]] ||
     [[ "$(date -u -d "${stamp:0:4}-${stamp:4:2}-${stamp:6:2} ${stamp:9:2}:${stamp:11:2}:${stamp:13:2}" +%Y%m%dT%H%M%SZ 2>/dev/null || true)" != "$stamp" ]]; then
    bad_format=$((bad_format+1))
    continue
  fi
  total=$((total+1))
  s="${c%.tar.age}.sha256"
  if [[ ! -f "$s" || -L "$s" ]]; then missing_sidecar=$((missing_sidecar+1)); continue; fi
  # Canonical single-line sha256sum sidecar only. A valid first line followed
  # by attacker-controlled extra lines must not be accepted as evidence.
  filename="$(basename -- "$c")"
  expected_bytes=$((67 + ${#filename}))
  [[ "$(stat -c %s -- "$s")" == "$expected_bytes" ]] || { bad_format=$((bad_format+1)); continue; }
  line="$(head -n1 -- "$s")"
  want="${line%% *}"
  named="${line#*  }"
  if [[ ! "$want" =~ ^[a-f0-9]{64}$ || "$named" != "$filename" ]]; then bad_format=$((bad_format+1)); continue; fi
  # Command substitution silently removes NUL bytes. Compare the exact raw
  # sidecar bytes with their canonical form to reject NUL-for-newline and
  # any other noncanonical byte sequence before trusting a matching digest.
  cmp -s -- "$s" <(printf '%s  %s\n' "$want" "$filename") || { bad_format=$((bad_format+1)); continue; }
  have="$(sha256sum "$c" | cut -d' ' -f1)"
  if [[ "$have" == "$want" ]]; then ok=$((ok+1)); else mismatch=$((mismatch+1)); fi
done

# Every sidecar must have its own regular ciphertext. A stale/orphan sidecar
# cannot be counted as a valid backup pair; unrelated vault files are ignored.
for s in "$VAULT"/*.sha256; do
  [[ -e "$s" || -L "$s" ]] || continue
  c="${s%.sha256}.tar.age"
  if [[ ! -f "$s" || -L "$s" || ! -f "$c" || -L "$c" ]]; then
    orphan_sidecar=$((orphan_sidecar+1))
  fi
done

verdict=PASS
(( total > 0 && mismatch == 0 && bad_format == 0 && missing_sidecar == 0 && orphan_sidecar == 0 )) || verdict=FAIL
if [[ "$mode" == --inspect ]]; then
  # Inspect mode intentionally does not create even an empty receipt directory.
  echo "VAULT_SIDECAR_CHECK=$verdict"
  echo "COUNTS ciphers=$total match=$ok mismatch=$mismatch bad_format=$bad_format missing_sidecar=$missing_sidecar orphan_sidecar=$orphan_sidecar"
  echo 'MODE=READ_ONLY decrypted=no recipient_verified=no restore_proven=no'
  [[ "$verdict" == PASS ]]
  exit
fi
mkdir -p "$RECEIPT_DIR"; chmod 755 "$RECEIPT_DIR"
receipt="$RECEIPT_DIR/vault-sidecar.$(date -u +%Y%m%dT%H%M%SZ).txt"
{
  echo "schema=KMJ_VAULT_SIDECAR_CHECK_V1"
  echo "verdict=$verdict"
  echo "ciphers=$total sidecar_match=$ok sidecar_mismatch=$mismatch bad_format=$bad_format missing_sidecar=$missing_sidecar orphan_sidecar=$orphan_sidecar"
  echo "decrypted=no recipient_verified=no restore_proven=no names_recorded=no"
} > "$receipt"
chmod 644 "$receipt"
echo "VAULT_SIDECAR_CHECK=$verdict"
echo "COUNTS ciphers=$total match=$ok mismatch=$mismatch bad_format=$bad_format missing_sidecar=$missing_sidecar orphan_sidecar=$orphan_sidecar"
echo "RECEIPT=$receipt"
[[ "$verdict" == PASS ]]
