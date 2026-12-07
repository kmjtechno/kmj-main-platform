#!/usr/bin/env bash
# KMJ owner-key backup vault.
#
# Encrypts the newest checksum-verified daily snapshot to the OWNER's age
# public key, so a backup exists that the owner can decrypt on their own PC.
# It never touches the V3 Google-pinned vault, the timer, production data, or
# any existing backup, and it deletes nothing (retention is a separate,
# owner-approved decision). Output lines are status only: no secrets.
#
# Env (defaults are the production paths; tests override them):
#   KMJ_DAILY_DIR              /var/backups/kmj-elite-daily
#   KMJ_OWNER_VAULT_DIR        /var/backups/kmj-owner-vault
#   KMJ_OWNER_RECIPIENT_FILE   /root/kmj-bootstrap/owner-age-recipient.txt
set -Eeuo pipefail
umask 077

DAILY="${KMJ_DAILY_DIR:-/var/backups/kmj-elite-daily}"
OUT="${KMJ_OWNER_VAULT_DIR:-/var/backups/kmj-owner-vault}"
RCPT_FILE="${KMJ_OWNER_RECIPIENT_FILE:-/root/kmj-bootstrap/owner-age-recipient.txt}"

fail() { echo "OWNER_VAULT=FAIL:$1" >&2; exit "${2:-1}"; }

if [[ "$(id -u)" != 0 && "${KMJ_ALLOW_NONROOT_FOR_TESTS:-}" != 1 ]]; then
  fail ROOT_REQUIRED 2
fi
for tool in age tar sha256sum; do
  command -v "$tool" >/dev/null 2>&1 || fail "MISSING_$tool" 2
done

[[ -f "$RCPT_FILE" && ! -L "$RCPT_FILE" ]] || fail RECIPIENT_FILE_MISSING 3
[[ "$(wc -l < "$RCPT_FILE")" -le 1 ]] || fail RECIPIENT_FILE_NOT_SINGLE_LINE 3
recipient="$(tr -d '[:space:]' < "$RCPT_FILE")"
[[ "$recipient" =~ ^age1[023456789acdefghjklmnpqrstuvwxyz]{58}$ ]] || fail RECIPIENT_NOT_AGE_PUBLIC_KEY 3

[[ -d "$DAILY" && ! -L "$DAILY" ]] || fail DAILY_DIR_MISSING 4
stamp=""
while IFS= read -r name; do
  [[ "$name" =~ ^[0-9]{8}T[0-9]{6}Z$ ]] && stamp="$name"
done < <(ls -1 "$DAILY" | LC_ALL=C sort)
[[ -n "$stamp" ]] || fail NO_DAILY_SNAPSHOT 4
snap="$DAILY/$stamp"
[[ -d "$snap" && ! -L "$snap" && -f "$snap/platform.dump" && -f "$snap/SHA256SUMS" ]] \
  || fail SNAPSHOT_INCOMPLETE 4

# The snapshot must match its own checksums before it is sealed.
( cd "$snap" && sha256sum -c --quiet SHA256SUMS ) >/dev/null 2>&1 || fail SNAPSHOT_CHECKSUM_MISMATCH 5

# The vault is owner-private. Refuse a symlink BEFORE modifying its mode;
# never chmod the target of a user-controlled link.
[[ ! -L "$OUT" ]] || fail VAULT_DIR_IS_SYMLINK 4
if [[ ! -e "$OUT" ]]; then
  mkdir -m 700 -- "$OUT" || fail VAULT_DIR_CREATE_FAILED 4
fi
[[ -d "$OUT" && ! -L "$OUT" ]] || fail VAULT_DIR_UNSAFE 4
[[ "$(stat -c '%u:%a' -- "$OUT")" == "$(id -u):700" ]] || fail VAULT_DIR_OWNER_OR_MODE_UNSAFE 4

name="$stamp.tar.age"
cipher="$OUT/$name"
sidecar="$cipher.sha256"

# An existing cipher is only considered complete after its paired one-line
# sidecar, ownership, mode, link count and actual ciphertext SHA all agree.
# This is local integrity, never owner-key decryption or independent restore.
verify_pair() {
  local digest line stored
  [[ -f "$cipher" && ! -L "$cipher" && -f "$sidecar" && ! -L "$sidecar" ]] ||
    fail EXISTING_PAIR_INCOMPLETE 7
  for part in "$cipher" "$sidecar"; do
    [[ "$(stat -c '%u:%a:%h' -- "$part")" == "$(id -u):600:1" ]] ||
      fail EXISTING_PAIR_UNTRUSTED 7
  done
  [[ "$(stat -c %s -- "$cipher")" -gt 21 ]] || fail EXISTING_CIPHER_EMPTY 7
  [[ "$(head -c 21 -- "$cipher")" == "age-encryption.org/v1" ]] ||
    fail EXISTING_CIPHER_HEADER_INVALID 7
  [[ "$(wc -l < "$sidecar")" -eq 1 ]] || fail EXISTING_SIDECAR_FORMAT 7
  digest="$(sha256sum -- "$cipher" | cut -d' ' -f1)"
  line="$(cat -- "$sidecar")"
  [[ "$line" == "$digest  $name" ]] || fail EXISTING_PAIR_DIGEST_MISMATCH 7
}

# A partial or tampered previous run is a hard failure, not ALREADY_PRESENT.
# Include broken links: test -e alone misses them.
if [[ -e "$cipher" || -L "$cipher" || -e "$sidecar" || -L "$sidecar" ]]; then
  verify_pair
  echo "OWNER_VAULT=ALREADY_PRESENT_VERIFIED"
  echo "STAMP=$stamp"
  echo "RESTORE_PROVEN=NO"
  exit 0
fi

# mktemp uses O_EXCL: a fixed PID pathname must never be truncated or reused.
tmp="$(mktemp "$OUT/.tmp-$stamp.XXXXXXXX")" || fail TEMP_CREATE_FAILED 6
trap 'rm -f -- "$tmp" "$tmp.sha256"' EXIT
tar -C "$DAILY" -cf - "$stamp" | age -r "$recipient" > "$tmp"

[[ -s "$tmp" ]] || fail CIPHER_EMPTY 6
[[ "$(head -c 21 -- "$tmp")" == "age-encryption.org/v1" ]] || fail CIPHER_HEADER_INVALID 6

sum="$(sha256sum -- "$tmp" | cut -d' ' -f1)"
printf '%s  %s\n' "$sum" "$name" > "$tmp.sha256"
chmod 600 "$tmp" "$tmp.sha256"

# Atomic create-if-absent hardlinks; unlike 'mv -n', ln returns a failure on
# collision. Crash after the sidecar step leaves a visible incomplete pair
# which the next run refuses; it is never silently replaced or called PASS.
ln -- "$tmp.sha256" "$sidecar" || fail SIDECAR_PUBLISH_CONFLICT 7
rm -f -- "$tmp.sha256"
ln -- "$tmp" "$cipher" || fail CIPHER_PUBLISH_CONFLICT 7
rm -f -- "$tmp"
verify_pair

echo "OWNER_VAULT=PASS"
echo "STAMP=$stamp"
echo "CIPHER_SHA256=$sum"
echo "CIPHER_BYTES=$(stat -c %s -- "$cipher")"
echo "RESTORE_PROVEN=NO (decrypt on the owner PC and run a real isolated restore)"
