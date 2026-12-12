#!/usr/bin/env bash
# One-shot, root-only installer for the owner-key backup vault timer.
#
# Installs /usr/local/sbin/kmj-owner-key-backup-vault (from the already
# SHA-pinned script in /root/kmj-bootstrap), a hardened oneshot service and an
# hourly timer. The vault script is no-clobber and idempotent, so hourly runs
# only seal a snapshot that is not sealed yet. Deletes nothing. Rolls back its
# own unit files if systemd rejects them.
set -Eeuo pipefail
umask 022

SRC=/root/kmj-bootstrap/kmj-owner-key-backup-vault.sh
SRC_SHA=9c31e5cba3b1558b80e0419132af5914acb49275ecf36899405716c93642e227
DST=/usr/local/sbin/kmj-owner-key-backup-vault
RCPT=/root/kmj-bootstrap/owner-age-recipient.txt
SVC=/etc/systemd/system/kmj-owner-key-vault.service
TMR=/etc/systemd/system/kmj-owner-key-vault.timer

die() { echo "OWNER_VAULT_TIMER=FAIL:$1" >&2; exit "${2:-1}"; }

[[ "$(id -u)" == 0 ]] || die ROOT_REQUIRED 2
command -v systemctl >/dev/null 2>&1 || die NO_SYSTEMD 2
[[ -f "$SRC" && ! -L "$SRC" ]] || die VAULT_SCRIPT_MISSING 3
[[ "$(sha256sum "$SRC" | cut -d' ' -f1)" == "$SRC_SHA" ]] || die VAULT_SCRIPT_SHA_MISMATCH 3
[[ -s "$RCPT" ]] || die RECIPIENT_FILE_MISSING 3

# Bound the prechange timer state before any mutation. A masked, failed or
# unfamiliar unit requires explicit operator review, not silent replacement.
timer_enabled_before="$(systemctl is-enabled kmj-owner-key-vault.timer 2>/dev/null || true)"
timer_active_before="$(systemctl is-active kmj-owner-key-vault.timer 2>/dev/null || true)"
case "$timer_enabled_before" in
  enabled|disabled|not-found) ;;
  *) die TIMER_PREVIOUS_ENABLE_STATE_UNSUPPORTED 4 ;;
esac
case "$timer_active_before" in
  active|inactive|unknown) ;;
  *) die TIMER_PREVIOUS_ACTIVE_STATE_UNSUPPORTED 4 ;;
esac
timer_enable_attempted=0

# Take a unique, root-private rollback snapshot of ALL installed source and
# unit files BEFORE replacing the executable; preserve previous versions on
# any unit validation or timer activation failure.
backup_dir="$(mktemp -d /root/.kmj-owner-vault-timer-backup.XXXXXXXX)" ||
  die BACKUP_DIR_CREATE_FAILED 4
chmod 700 "$backup_dir"
for f in "$DST" "$SVC" "$TMR"; do
  [[ ! -L "$f" ]] || die INSTALLED_PATH_SYMLINK 4
  if [[ -e "$f" ]]; then
    [[ -f "$f" ]] || die INSTALLED_PATH_UNSAFE 4
    cp -p -- "$f" "$backup_dir/$(basename "$f").prev" ||
      die PRECHANGE_COPY_FAILED 4
  fi
done

rollback() {
  local failed=0
  local enabled_after active_after
  # A partly successful enable --now may have changed systemd state even when
  # its exit code is nonzero. Stop only a timer that this installer attempted
  # to enable; never disrupt an unrelated pre-existing timer on early failure.
  if (( timer_enable_attempted )); then
    systemctl disable --now kmj-owner-key-vault.timer || failed=1
  fi
  for f in "$DST" "$SVC" "$TMR"; do
    if [[ -e "$backup_dir/$(basename "$f").prev" ]]; then
      cp -p -- "$backup_dir/$(basename "$f").prev" "$f" || failed=1
    else
      rm -f -- "$f" || failed=1
    fi
  done
  systemctl daemon-reload || failed=1
  if (( timer_enable_attempted )); then
    if [[ "$timer_enabled_before" == enabled ]]; then
      systemctl enable kmj-owner-key-vault.timer || failed=1
    fi
    if [[ "$timer_active_before" == active ]]; then
      systemctl start kmj-owner-key-vault.timer || failed=1
    fi
    enabled_after="$(systemctl is-enabled kmj-owner-key-vault.timer 2>/dev/null || true)"
    active_after="$(systemctl is-active kmj-owner-key-vault.timer 2>/dev/null || true)"
    [[ "$enabled_after" == "$timer_enabled_before" &&
       "$active_after" == "$timer_active_before" ]] || failed=1
  fi
  if (( failed )); then
    echo "OWNER_VAULT_TIMER=ROLLBACK_UNVERIFIED" >&2
    return 1
  fi
  echo "OWNER_VAULT_TIMER=ROLLED_BACK" >&2
}

install -o root -g root -m 0750 "$SRC" "$DST" ||
  { rollback; die DST_INSTALL_FAILED 4; }
[[ "$(sha256sum "$DST" | cut -d' ' -f1)" == "$SRC_SHA" ]] ||
  { rollback; die INSTALLED_SHA_MISMATCH 4; }

cat > "$SVC" <<'UNIT'
[Unit]
Description=KMJ owner-key encrypted backup vault (newest verified daily snapshot)
After=local-fs.target

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/kmj-owner-key-backup-vault
User=root
UMask=0077
NoNewPrivileges=yes
PrivateTmp=yes
ProtectSystem=strict
ProtectHome=read-only
ReadOnlyPaths=/var/backups/kmj-elite-daily /root/kmj-bootstrap
ReadWritePaths=/var/backups/kmj-owner-vault
ProtectKernelTunables=yes
ProtectControlGroups=yes
RestrictSUIDSGID=yes
LockPersonality=yes
TimeoutStartSec=30min
UNIT

cat > "$TMR" <<'UNIT'
[Unit]
Description=Hourly check: seal any new daily snapshot to the owner age key

[Timer]
OnCalendar=hourly
RandomizedDelaySec=300
Persistent=true

[Install]
WantedBy=timers.target
UNIT
chmod 644 "$SVC" "$TMR"

# Do not let a privileged installer chmod through an unexpected symlink or
# silently "repair" another owner's existing backup directory.
vault=/var/backups/kmj-owner-vault
[[ ! -L "$vault" ]] || { rollback; die VAULT_DIR_SYMLINK 4; }
if [[ ! -e "$vault" ]]; then
  mkdir -m 0700 -- "$vault" ||
    { rollback; die VAULT_DIR_CREATE_FAILED 4; }
fi
[[ -d "$vault" && ! -L "$vault" &&
   "$(stat -c '%u:%a' -- "$vault")" == 0:700 ]] ||
  { rollback; die VAULT_DIR_UNTRUSTED 4; }

if ! systemd-analyze verify "$SVC" "$TMR" >/dev/null 2>&1; then rollback; die UNIT_VERIFY_FAILED 5; fi
systemctl daemon-reload || { rollback; die DAEMON_RELOAD_FAILED 5; }

# An installed backup timer cannot be declared ready until its actual fixed
# oneshot creates or verifies the latest owner-key archive successfully.
# Verify before enabling the timer; never hide a failed service under "|| true".
systemctl start kmj-owner-key-vault.service ||
  { rollback; die BACKUP_SERVICE_START_FAILED 6; }
service_result="$(systemctl show kmj-owner-key-vault.service --property=Result --value)" ||
  { rollback; die BACKUP_SERVICE_RESULT_UNREADABLE 6; }
service_exit="$(systemctl show kmj-owner-key-vault.service --property=ExecMainStatus --value)" ||
  { rollback; die BACKUP_SERVICE_EXIT_UNREADABLE 6; }
[[ "$service_result" == success && "$service_exit" == 0 ]] ||
  { rollback; die BACKUP_SERVICE_NOT_VERIFIED 6; }

timer_enable_attempted=1
systemctl enable --now kmj-owner-key-vault.timer ||
  { rollback; die TIMER_ENABLE_FAILED 5; }
[[ "$(systemctl is-enabled kmj-owner-key-vault.timer)" == enabled &&
   "$(systemctl is-active kmj-owner-key-vault.timer)" == active ]] ||
  { rollback; die TIMER_NOT_VERIFIED_ACTIVE 6; }

echo "OWNER_VAULT_TIMER=INSTALLED"
echo "TIMER_ENABLED=$(systemctl is-enabled kmj-owner-key-vault.timer)"
echo "TIMER_ACTIVE=$(systemctl is-active kmj-owner-key-vault.timer)"
systemctl show kmj-owner-key-vault.service -p Result -p ExecMainStatus
echo "NEXT_RUN=$(systemctl list-timers kmj-owner-key-vault.timer --no-legend | awk '{print $1,$2,$3}')"
echo "RESTORE_PROVEN=NO"
