#!/usr/bin/env bash
# READ-ONLY root diagnostic for a failed offsite backup systemd unit.
#
# Purpose: classify why kmj-elite-offsite-backup.service exited non-zero (for
# example 255, which scripts/backup_platform.sh itself can never return; 255 is
# the classic ssh/sftp failure code or a wrapper's generic failure).
#
# Guarantees: no service start/stop/restart, no file writes, no network, no
# arguments (fixed unit, no receipt path: the operator redirects stdout if a
# receipt is wanted). Output contains only validated unit states, disk counts
# and a failure class derived from the journal. Raw journal lines, executable contents and environment
# values are never printed, so redaction can never be the only protection.
set -Eeuo pipefail
umask 077
[[ $# -eq 0 ]] || { echo 'BLOCKED=NO_ARGUMENTS_ACCEPTED'; exit 2; }
unit='kmj-elite-offsite-backup.service'

[[ "$(id -u)" == 0 ]] || { echo 'BLOCKED=ROOT_REQUIRED_FOR_JOURNAL'; exit 2; }
show() { systemctl show "$unit" --property="$1" --value 2>/dev/null || true; }
show_enum() {
  local value
  value="$(show "$1")"
  if [[ "$value" =~ ^[A-Za-z0-9_.-]{1,40}$ ]]; then
    printf '%s' "$value"
  else
    printf '%s' unknown
  fi
}
show_status() {
  local value
  value="$(show ExecMainStatus)"
  if [[ "$value" =~ ^[0-9]{1,3}$ ]]; then
    printf '%s' "$value"
  else
    printf '%s' unknown
  fi
}
kv() { printf '%s=%s\n' "$1" "$2"; }

kv generated_utc "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
kv unit "$unit"
# Read only fixed, sanitized metadata. Compare again after any journal read
# so a concurrently changing invocation cannot supply a stale classification.
snapshot() {
  printf '%s|%s|%s|%s|%s|%s|%s' "$(show_enum LoadState)" \
    "$(show_enum ActiveState)" "$(show_enum SubState)" "$(show_enum Result)" \
    "$(show_status)" "$(show_enum InvocationID)" "$(show_enum ExecMainExitTimestampMonotonic)"
}
before="$(snapshot)"
IFS='|' read -r load active sub result status invocation exited <<< "$before"
kv load_state "$load"
kv active_state "$active/$sub"
kv result "$result"
kv exec_main_status "$status"
# Never enumerate or print executable, working-directory, env-file, SSH key or user paths.
kv metadata_paths_exposed no

kv disk_root_free_kib "$(df -Pk / | awk 'END{print $4}')"
kv disk_var_free_kib "$(df -Pk /var 2>/dev/null | awk 'END{print $4}')"
kv disk_var_free_inodes "$(df -Pi /var 2>/dev/null | awk 'END{print $4}')"

# Default systemd values (including success/0) do not prove an execution.
# Require a loaded terminal service with an actual monotonic exit timestamp.
completed=no
if [[ "$load" == loaded &&
      ( "$active/$sub" == inactive/dead || "$active/$sub" == failed/failed ) &&
      "$exited" =~ ^[1-9][0-9]{0,19}$ &&
      "$status" =~ ^[0-9]{1,3}$ &&
      "$result" =~ ^(success|exit-code|signal|timeout)$ ]] &&
      (( 10#$status <= 255 )); then
  completed=yes
fi
log=''
scope=UNAVAILABLE
if [[ "$completed" == yes && "$status" == 255 && "$result" == exit-code &&
      "$invocation" =~ ^[0-9a-fA-F]{32}$ && ! "$invocation" =~ ^0{32}$ ]]; then
  if log="$(journalctl --no-pager -o cat -n 200 "_SYSTEMD_INVOCATION_ID=$invocation" 2>/dev/null)"; then
    scope=EXACT_INVOCATION
  else
    log=''
  fi
fi
if [[ "$before" != "$(snapshot)" ]]; then
  completed=no
  scope=UNAVAILABLE
  log=''
fi
kv journal_scope "$scope"
kv journal_lines_scanned "$(printf '%s' "$log" | grep -c '' || true)"

# A completed non-255 invocation has no exit-255 cause to classify.
# This is status metadata only, never a backup or remote integrity claim.
class=UNKNOWN_EXIT_255_NEEDS_LOG
if [[ "$completed" == yes && "$status" != 255 ]]; then
  class=NOT_EXIT_255
fi
match() { printf '%s\n' "$log" | grep -Eiq "$1"; }
if [[ "$scope" == EXACT_INVOCATION && -n "$log" ]]; then
  if   match 'Permission denied \(publickey|Too many authentication failures|no mutual signature'; then class=SSH_AUTH_KEY_REJECTED
  elif match 'Host key verification failed|REMOTE HOST IDENTIFICATION HAS CHANGED|No (ED25519|RSA|ECDSA) host key is known'; then class=SSH_HOSTKEY
  elif match 'Connection (timed out|refused|reset)|No route to host|Network is unreachable|Could not resolve host|Temporary failure in name resolution'; then class=NETWORK_OR_REMOTE_DOWN
  elif match 'No space left|Disk quota|storageQuotaExceeded|quota exceeded'; then class=DISK_OR_REMOTE_QUOTA
  elif match 'oauth2|invalid_grant|token (has been )?(expired|revoked)|401|403'; then class=REMOTE_AUTH_TOKEN
  elif match 'No such file or directory|command not found'; then class=MISSING_FILE_OR_TOOL
  elif match 'Permission denied'; then class=LOCAL_PERMISSION
  fi
fi
kv failure_class "$class"
kv raw_output_suppressed yes
kv recentBackupVerified_claim NO_THIS_SCRIPT_PROVES_NOTHING_ABOUT_BACKUP_VALIDITY
kv mutations NONE
