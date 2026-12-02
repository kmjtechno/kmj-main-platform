#!/usr/bin/env bash
# KMJ backup storage completeness check (read-only, counts only).
#
# Compares the newest checksum-verified daily snapshot's platform-storage/
# tree with the live application storage tree by relative path and SHA-256.
# Reads both trees, writes nothing except a counts-only receipt. Never prints
# or stores file names or contents (customer data may live there).
#
# Verdict rules (fail closed):
#   PASS = every snapshot file is identical or the changed live copy has
#          mtime after the snapshot, and no live file predating the snapshot
#          was omitted. Any unreadable metadata or ambiguous path fails closed.
# Files created after the snapshot are reported as live_only and are not a
# failure ONLY if its mtime is newer than the snapshot stamp. A live file whose
# mtime is OLDER than the snapshot and is missing OR content-mismatched
# fails the check. This remains an advisory, not an independent restore proof. Files in
# the snapshot that are gone live are snapshot_only (informational). A snapshot
# with ZERO files while live has files FAILS. Equality is not claimed.
#
# Env: KMJ_DAILY_DIR, KMJ_LIVE_STORAGE, KMJ_STORAGE_RECEIPT_DIR, KMJ_STORAGE_MAX_BYTES
set -Eeuo pipefail
umask 077

DAILY="${KMJ_DAILY_DIR:-/var/backups/kmj-elite-daily}"
LIVE="${KMJ_LIVE_STORAGE:-/home/kmjprod/current/apps/platform/storage/app}"
RECEIPT_DIR="${KMJ_STORAGE_RECEIPT_DIR:-/var/lib/kmj-restore-drill}"
MAX="${KMJ_STORAGE_MAX_BYTES:-536870912}"

fail() { echo "STORAGE_CHECK=FAIL:$1" >&2; exit "${2:-1}"; }
[[ "$(id -u)" == 0 || "${KMJ_ALLOW_NONROOT_FOR_TESTS:-}" == 1 ]] || fail ROOT_REQUIRED 2
for t in sha256sum find sort comm du awk stat readlink date xargs; do command -v "$t" >/dev/null 2>&1 || fail "MISSING_$t" 2; done
[[ -d "$DAILY" && ! -L "$DAILY" ]] || fail DAILY_DIR_MISSING 4

stamp=""
while IFS= read -r n; do [[ "$n" =~ ^[0-9]{8}T[0-9]{6}Z$ ]] && stamp="$n"; done < <(ls -1 "$DAILY" | LC_ALL=C sort)
[[ -n "$stamp" ]] || fail NO_DAILY_SNAPSHOT 4
snap="$DAILY/$stamp"
[[ -d "$snap" && ! -L "$snap" && -f "$snap/SHA256SUMS" ]] || fail SNAPSHOT_INCOMPLETE 4
( cd "$snap" && sha256sum -c --quiet SHA256SUMS ) >/dev/null 2>&1 || fail SNAPSHOT_CHECKSUM_MISMATCH 5
sroot="$snap/platform-storage"
[[ -d "$sroot" && ! -L "$sroot" ]] || fail SNAPSHOT_STORAGE_DIR_MISSING 4

live_real="$(readlink -f -- "$LIVE")"
[[ -d "$live_real" ]] || fail LIVE_STORAGE_MISSING 4
live_bytes="$(du -sb -- "$live_real" | cut -f1)"
(( live_bytes <= MAX )) || fail LIVE_STORAGE_TOO_LARGE 4

# If the snapshot mirrors storage/ (has app/ inside) compare against storage/.
if [[ -d "$sroot/app" && "$(basename "$live_real")" == app ]]; then
  live_root="$(dirname "$live_real")"; layout="storage_root"
else
  live_root="$live_real"; layout="storage_app"
fi

# The daily backup deliberately skips regenerable framework/views and logs
# (rsync --exclude 'framework/views/*' --exclude 'logs/*'); mirror that here so
# the check compares what the backup promises to hold, not compiled caches.
manifest() { ( cd "$1" && find . -xdev \( -path ./framework/views -o -path ./logs \) -prune -o -type f ! -type l -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum ) ; }
tmp="$(mktemp -d)"; trap 'rm -rf -- "$tmp"' EXIT
# SHA256SUMS and the relative-path join below are line-based. Never silently
# omit a symlink/special entry or miscount a newline/backslash filename.
check_storage_names() {
  local root="$1" listing="$2" rel
  ( cd "$root" && find . -xdev \( -path ./framework/views -o -path ./logs \) -prune -o ! -type d -print0 ) > "$listing" || fail STORAGE_SCAN_UNVERIFIED 5
  while IFS= read -r -d '' rel; do
    [[ "$rel" != *
awk '{print substr($0,67)}' "$tmp/snap.txt" | LC_ALL=C sort > "$tmp/snap.paths"
awk '{print substr($0,67)}' "$tmp/live.txt" | LC_ALL=C sort > "$tmp/live.paths"

snap_n="$(wc -l < "$tmp/snap.paths")"; live_n="$(wc -l < "$tmp/live.paths")"
both="$(LC_ALL=C comm -12 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
live_only="$(LC_ALL=C comm -13 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
snap_only="$(LC_ALL=C comm -23 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
same="$(LC_ALL=C sort "$tmp/snap.txt" "$tmp/live.txt" | uniq -d | wc -l)"
changed=$(( both - same ))

# Snapshot instant (UTC) from its stamp, e.g. 20261126T023521Z.
snap_epoch="$(date -u -d "${stamp:0:4}-${stamp:4:2}-${stamp:6:2} ${stamp:9:2}:${stamp:11:2}:${stamp:13:2}" +%s)"
# A failed stat must not be treated as a post-snapshot timestamp. This was
# previously substituted with 9999999999 and could turn UNKNOWN into PASS.
predating=0
while IFS= read -r rel; do
  [[ -f "$live_root/$rel" && ! -L "$live_root/$rel" ]] || fail LIVE_STORAGE_REPLACED 5
  m="$(stat -c %Y -- "$live_root/$rel" 2>/dev/null)" || fail LIVE_STORAGE_METADATA_UNVERIFIED 5
  [[ "$m" =~ ^[0-9]+$ ]] || fail LIVE_STORAGE_METADATA_UNVERIFIED 5
  (( m < snap_epoch )) && predating=$((predating+1))
done < <(LC_ALL=C comm -13 "$tmp/snap.paths" "$tmp/live.paths")

# A shared pathname whose bytes differ AND whose mtime predates the backup
# is not a demonstrable post-snapshot change; treat it as a coverage gap.
awk 'NR == FNR { snapshot[substr($0,67)] = substr($0,1,64); next }
     { name=substr($0,67); if ((name in snapshot) && snapshot[name] != substr($0,1,64)) print name }'   "$tmp/snap.txt" "$tmp/live.txt" > "$tmp/changed.paths" || fail STORAGE_COMPARE_UNVERIFIED 5
changed_predating=0
while IFS= read -r rel; do
  [[ -f "$live_root/$rel" && ! -L "$live_root/$rel" ]] || fail LIVE_STORAGE_REPLACED 5
  m="$(stat -c %Y -- "$live_root/$rel" 2>/dev/null)" || fail LIVE_STORAGE_METADATA_UNVERIFIED 5
  [[ "$m" =~ ^[0-9]+$ ]] || fail LIVE_STORAGE_METADATA_UNVERIFIED 5
  (( m < snap_epoch )) && changed_predating=$((changed_predating+1))
done < "$tmp/changed.paths"

verdict=PASS
if (( snap_n == 0 && live_n > 0 )); then verdict=FAIL; fi
if (( predating > 0 || changed_predating > 0 )); then verdict=FAIL; fi

mkdir -p "$RECEIPT_DIR"; chmod 755 "$RECEIPT_DIR"
receipt="$RECEIPT_DIR/storage-$stamp.$(date -u +%Y%m%dT%H%M%SZ).txt"
{
  echo "schema=KMJ_STORAGE_COMPLETENESS_V1"
  echo "snapshot_stamp=$stamp layout=$layout"
  echo "verdict=$verdict"
  echo "snapshot_files=$snap_n live_files=$live_n"
  echo "identical=$same changed_since_snapshot=$changed live_only=$live_only missing_predating_snapshot=$predating snapshot_only=$snap_only changed_predating_snapshot=$changed_predating"
  echo "names_recorded=no content_recorded=no equality_claimed=no"
} > "$receipt"
chmod 644 "$receipt"
echo "STORAGE_CHECK=$verdict"
echo "STAMP=$stamp"
echo "COUNTS snapshot=$snap_n live=$live_n identical=$same changed=$changed live_only=$live_only missing_predating_snapshot=$predating snapshot_only=$snap_only changed_predating_snapshot=$changed_predating"
echo "RECEIPT=$receipt"
[[ "$verdict" == PASS ]]
\n'* && "$rel" != *
awk '{print substr($0,67)}' "$tmp/snap.txt" | LC_ALL=C sort > "$tmp/snap.paths"
awk '{print substr($0,67)}' "$tmp/live.txt" | LC_ALL=C sort > "$tmp/live.paths"

snap_n="$(wc -l < "$tmp/snap.paths")"; live_n="$(wc -l < "$tmp/live.paths")"
both="$(LC_ALL=C comm -12 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
live_only="$(LC_ALL=C comm -13 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
snap_only="$(LC_ALL=C comm -23 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
same="$(LC_ALL=C sort "$tmp/snap.txt" "$tmp/live.txt" | uniq -d | wc -l)"
changed=$(( both - same ))

# Snapshot instant (UTC) from its stamp, e.g. 20261126T023521Z.
snap_epoch="$(date -u -d "${stamp:0:4}-${stamp:4:2}-${stamp:6:2} ${stamp:9:2}:${stamp:11:2}:${stamp:13:2}" +%s)"
predating=0
while IFS= read -r rel; do
  m="$(stat -c %Y -- "$live_root/$rel" 2>/dev/null || echo 9999999999)"
  (( m < snap_epoch )) && predating=$((predating+1))
done < <(LC_ALL=C comm -13 "$tmp/snap.paths" "$tmp/live.paths")

verdict=PASS
if (( snap_n == 0 && live_n > 0 )); then verdict=FAIL; fi
if (( predating > 0 )); then verdict=FAIL; fi

mkdir -p "$RECEIPT_DIR"; chmod 755 "$RECEIPT_DIR"
receipt="$RECEIPT_DIR/storage-$stamp.$(date -u +%Y%m%dT%H%M%SZ).txt"
{
  echo "schema=KMJ_STORAGE_COMPLETENESS_V1"
  echo "snapshot_stamp=$stamp layout=$layout"
  echo "verdict=$verdict"
  echo "snapshot_files=$snap_n live_files=$live_n"
  echo "identical=$same changed_since_snapshot=$changed live_only=$live_only missing_predating_snapshot=$predating snapshot_only=$snap_only"
  echo "names_recorded=no content_recorded=no equality_claimed=no"
} > "$receipt"
chmod 644 "$receipt"
echo "STORAGE_CHECK=$verdict"
echo "STAMP=$stamp"
echo "COUNTS snapshot=$snap_n live=$live_n identical=$same changed=$changed live_only=$live_only missing_predating_snapshot=$predating snapshot_only=$snap_only"
echo "RECEIPT=$receipt"
[[ "$verdict" == PASS ]]
\r'* && "$rel" != *\\* ]] || fail STORAGE_NAME_UNSUPPORTED 5
    [[ -f "$root/$rel" && ! -L "$root/$rel" ]] || fail STORAGE_NONREGULAR_ENTRY 5
  done < "$listing"
}
check_storage_names "$sroot" "$tmp/snap.entries"
check_storage_names "$live_root" "$tmp/live.entries"
manifest "$sroot" > "$tmp/snap.txt"
manifest "$live_root" > "$tmp/live.txt"
awk '{print substr($0,67)}' "$tmp/snap.txt" | LC_ALL=C sort > "$tmp/snap.paths"
awk '{print substr($0,67)}' "$tmp/live.txt" | LC_ALL=C sort > "$tmp/live.paths"

snap_n="$(wc -l < "$tmp/snap.paths")"; live_n="$(wc -l < "$tmp/live.paths")"
both="$(LC_ALL=C comm -12 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
live_only="$(LC_ALL=C comm -13 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
snap_only="$(LC_ALL=C comm -23 "$tmp/snap.paths" "$tmp/live.paths" | wc -l)"
same="$(LC_ALL=C sort "$tmp/snap.txt" "$tmp/live.txt" | uniq -d | wc -l)"
changed=$(( both - same ))

# Snapshot instant (UTC) from its stamp, e.g. 20261126T023521Z.
snap_epoch="$(date -u -d "${stamp:0:4}-${stamp:4:2}-${stamp:6:2} ${stamp:9:2}:${stamp:11:2}:${stamp:13:2}" +%s)"
predating=0
while IFS= read -r rel; do
  m="$(stat -c %Y -- "$live_root/$rel" 2>/dev/null || echo 9999999999)"
  (( m < snap_epoch )) && predating=$((predating+1))
done < <(LC_ALL=C comm -13 "$tmp/snap.paths" "$tmp/live.paths")

verdict=PASS
if (( snap_n == 0 && live_n > 0 )); then verdict=FAIL; fi
if (( predating > 0 )); then verdict=FAIL; fi

mkdir -p "$RECEIPT_DIR"; chmod 755 "$RECEIPT_DIR"
receipt="$RECEIPT_DIR/storage-$stamp.$(date -u +%Y%m%dT%H%M%SZ).txt"
{
  echo "schema=KMJ_STORAGE_COMPLETENESS_V1"
  echo "snapshot_stamp=$stamp layout=$layout"
  echo "verdict=$verdict"
  echo "snapshot_files=$snap_n live_files=$live_n"
  echo "identical=$same changed_since_snapshot=$changed live_only=$live_only missing_predating_snapshot=$predating snapshot_only=$snap_only"
  echo "names_recorded=no content_recorded=no equality_claimed=no"
} > "$receipt"
chmod 644 "$receipt"
echo "STORAGE_CHECK=$verdict"
echo "STAMP=$stamp"
echo "COUNTS snapshot=$snap_n live=$live_n identical=$same changed=$changed live_only=$live_only missing_predating_snapshot=$predating snapshot_only=$snap_only"
echo "RECEIPT=$receipt"
[[ "$verdict" == PASS ]]
