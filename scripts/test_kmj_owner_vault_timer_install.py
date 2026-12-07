"""Static contract tests for infra/server/KMJ_OWNER_VAULT_TIMER_INSTALL.sh (no root, no systemd)."""
from __future__ import annotations

import hashlib
import re
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
INSTALL = ROOT / "infra/server/KMJ_OWNER_VAULT_TIMER_INSTALL.sh"
VAULT = ROOT / "scripts/kmj-owner-key-backup-vault.sh"


class OwnerVaultTimerInstallContract(unittest.TestCase):
    def setUp(self):
        self.text = INSTALL.read_text()

    def test_bash_syntax(self):
        subprocess.run(["bash", "-n", str(INSTALL)], check=True)

    def test_pinned_sha_matches_the_vault_script_in_this_commit(self):
        pinned = re.search(r"^SRC_SHA=([0-9a-f]{64})$", self.text, re.M).group(1)
        self.assertEqual(pinned, hashlib.sha256(VAULT.read_bytes()).hexdigest())

    def test_root_required_and_strict_mode(self):
        self.assertIn("set -Eeuo pipefail", self.text)
        self.assertIn('[[ "$(id -u)" == 0 ]] || die ROOT_REQUIRED', self.text)

    def test_service_is_hardened_and_scoped(self):
        for line in (
            "Type=oneshot", "NoNewPrivileges=yes", "PrivateTmp=yes", "ProtectSystem=strict",
            "ReadOnlyPaths=/var/backups/kmj-elite-daily /root/kmj-bootstrap",
            "ReadWritePaths=/var/backups/kmj-owner-vault",
        ):
            self.assertIn(line, self.text)

    def test_timer_is_persistent_and_hourly(self):
        self.assertIn("OnCalendar=hourly", self.text)
        self.assertIn("Persistent=true", self.text)

    def test_installer_never_deletes_backups_or_touches_v3(self):
        self.assertNotRegex(self.text, r"rm\s+-[a-zA-Z]*r")
        self.assertNotIn("kmj-elite-offsite-encrypted", self.text)
        self.assertNotIn("kmj-v3-dual-local-health", self.text)
        self.assertNotIn("offsite-age-recipients", self.text)

    def test_source_is_backed_up_before_install_and_rollback_restores_it(self):
        self.assertIn('mktemp -d /root/.kmj-owner-vault-timer-backup.', self.text)
        self.assertIn('for f in "$DST" "$SVC" "$TMR"; do', self.text)
        self.assertLess(self.text.index('backup_dir="$(mktemp'),
                        self.text.index('install -o root -g root -m 0750 "$SRC" "$DST"'))
        self.assertIn('rollback; die DST_INSTALL_FAILED 4', self.text)
        self.assertIn('rollback; die INSTALLED_SHA_MISMATCH 4', self.text)
        self.assertIn('[[ ! -L "$f" ]] || die INSTALLED_PATH_SYMLINK', self.text)
        self.assertIn('cp -p -- "$backup_dir/$(basename "$f").prev" "$f"', self.text)
        self.assertIn('OWNER_VAULT_TIMER=ROLLBACK_UNVERIFIED', self.text)
        self.assertIn('systemctl daemon-reload || failed=1', self.text)

    def test_service_attestation_is_required_before_enabling_timer(self):
        # Previous installer silently swallowed a failed backup oneshot
        # and printed INSTALLED even when no owner decryptable vault existed.
        service = 'systemctl start kmj-owner-key-vault.service'
        timer = 'systemctl enable --now kmj-owner-key-vault.timer'
        self.assertIn(service, self.text)
        self.assertIn('BACKUP_SERVICE_START_FAILED', self.text)
        self.assertIn('BACKUP_SERVICE_RESULT_UNREADABLE', self.text)
        self.assertIn('BACKUP_SERVICE_EXIT_UNREADABLE', self.text)
        self.assertIn('BACKUP_SERVICE_NOT_VERIFIED', self.text)
        self.assertIn('TIMER_NOT_VERIFIED_ACTIVE', self.text)
        self.assertLess(self.text.index(service), self.text.index(timer))
        self.assertLess(self.text.index(timer),
                        self.text.index('echo "OWNER_VAULT_TIMER=INSTALLED"'))
        self.assertNotIn('systemctl start kmj-owner-key-vault.service || true', self.text)

    def test_existing_vault_directory_is_not_chmodded_or_followed(self):
        self.assertNotIn('mkdir -p /var/backups/kmj-owner-vault; chmod 700', self.text)
        self.assertIn('[[ ! -L "$vault" ]]', self.text)
        self.assertIn('VAULT_DIR_SYMLINK', self.text)
        self.assertIn('VAULT_DIR_UNTRUSTED', self.text)
        self.assertIn('mkdir -m 0700 -- "$vault"', self.text)
        self.assertIn('"$(stat -c \'%u:%a\' -- "$vault")" == 0:700', self.text)

    def test_failed_timer_enable_restores_previous_enabled_and_active_state(self):
        # A failed enable --now can leave a timer partly enabled or running.
        # Rollback must restore the state seen BEFORE overwriting the units.
        self.assertIn('timer_enabled_before="$(systemctl is-enabled', self.text)
        self.assertIn('timer_active_before="$(systemctl is-active', self.text)
        self.assertIn('TIMER_PREVIOUS_ENABLE_STATE_UNSUPPORTED', self.text)
        self.assertIn('TIMER_PREVIOUS_ACTIVE_STATE_UNSUPPORTED', self.text)
        self.assertIn('timer_enable_attempted=0', self.text)
        self.assertIn('timer_enable_attempted=1', self.text)
        self.assertIn('if (( timer_enable_attempted )); then', self.text)
        self.assertIn('systemctl disable --now kmj-owner-key-vault.timer', self.text)
        self.assertIn('systemctl enable kmj-owner-key-vault.timer || failed=1', self.text)
        self.assertIn('systemctl start kmj-owner-key-vault.timer || failed=1', self.text)
        self.assertIn('enabled_after="$(systemctl is-enabled', self.text)
        self.assertIn('active_after="$(systemctl is-active', self.text)
        self.assertIn('"$enabled_after" == "$timer_enabled_before"', self.text)
        self.assertIn('"$active_after" == "$timer_active_before"', self.text)
        self.assertLess(self.text.index('timer_enabled_before="$(systemctl'),
                        self.text.index('install -o root -g root -m 0750'))
        self.assertLess(self.text.index('timer_enable_attempted=1'),
                        self.text.index('systemctl enable --now kmj-owner-key-vault.timer'))
        self.assertIn('OWNER_VAULT_TIMER=ROLLBACK_UNVERIFIED', self.text)

    def test_rolls_back_on_unit_verification_failure(self):
        self.assertIn("systemd-analyze verify", self.text)
        self.assertIn("rollback; die UNIT_VERIFY_FAILED", self.text)


if __name__ == "__main__":
    unittest.main()
