from __future__ import annotations

import os
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
DRILL = ROOT / "scripts" / "operations" / "verify-real-offsite-recovery.sh"


class RealOffsiteRestoreDrillContract(unittest.TestCase):
    def test_shell_syntax(self) -> None:
        subprocess.run(["bash", "-n", str(DRILL)], check=True)

    def test_missing_operator_ack_fails_closed_without_network(self) -> None:
        env = os.environ.copy()
        for key in ("KMJ_ACK_ISOLATED_RECOVERY", "BACKUP_REMOTE_OBJECT", "BACKUP_AGE_IDENTITY"):
            env.pop(key, None)
        result = subprocess.run(
            ["bash", str(DRILL)], env=env, text=True,
            capture_output=True, check=False, timeout=10,
        )
        self.assertEqual(result.returncode, 2)
        self.assertIn("BLOCKED", result.stdout)
        self.assertNotIn("OFFSITE_RETRIEVAL=PASS", result.stdout)

    def test_zero_cost_attestation_blocks_all_remote_retrieval(self) -> None:
        source = DRILL.read_text(encoding="utf-8")
        self.assertIn("KMJ_ZERO_COST_RETRIEVAL_ATTESTED", source)
        self.assertIn("ZERO_COST_RETRIEVAL_NOT_ATTESTED", source)
        self.assertLess(source.index("ZERO_COST_RETRIEVAL_NOT_ATTESTED"),
                        source.index("rclone listremotes"))
        self.assertLess(source.index("ZERO_COST_RETRIEVAL_NOT_ATTESTED"),
                        source.index('rclone copyto "$BACKUP_REMOTE_OBJECT"'))
        # No attestation in CI: the operation must not reach any network path.
        env = os.environ.copy()
        env["KMJ_ACK_ISOLATED_RECOVERY"] = "YES"
        env.pop("KMJ_ZERO_COST_RETRIEVAL_ATTESTED", None)
        result = subprocess.run(
            ["bash", str(DRILL)], env=env, text=True,
            capture_output=True, check=False, timeout=10,
        )
        self.assertEqual(result.returncode, 2)
        self.assertIn("ZERO_COST_RETRIEVAL_NOT_ATTESTED=BLOCKED", result.stdout)
        self.assertNotIn("OFFSITE_RETRIEVAL=STARTED", result.stdout)

    def test_independent_witness_is_required_before_remote_access(self) -> None:
        source = DRILL.read_text(encoding="utf-8")
        witness = "INDEPENDENT_CIPHER_SHA256_WITNESS_REQUIRED"
        remote = 'rclone copyto "$BACKUP_REMOTE_OBJECT"'
        hash_check = 'check-independent-offsite-cipher-sha.py'
        retrieval = 'status OFFSITE_RETRIEVAL PASS'
        decrypt = 'age -d -i "$BACKUP_AGE_IDENTITY"'
        self.assertLess(source.index(witness), source.index("rclone listremotes"))
        self.assertLess(source.index(hash_check), source.index(retrieval))
        self.assertLess(source.index(hash_check), source.index(decrypt))
        self.assertLess(source.index(remote), source.index(hash_check))
        self.assertIn('status REMOTE_CIPHER_SHA256 FAIL', source)

    def test_persistent_private_scratch_for_large_backup(self) -> None:
        source = DRILL.read_text(encoding="utf-8")
        for required in (
            'scratch="$HOME/kmj-recovery-scratch"',
            '[[ -d "$scratch" && ! -L "$scratch" ]]',
            "RECOVERY_SCRATCH_OWNER",
            "RECOVERY_SCRATCH_MODE_700",
            "RECOVERY_SCRATCH_DEVICE_MISMATCH",
            'df -Pk "$scratch"',
            'export TMPDIR="$scratch"',
            'mktemp -d "$scratch/kmj-real-offsite-restore.XXXXXXXX"',
        ):
            self.assertIn(required, source)
        self.assertNotIn("df -Pk /tmp", source)
        self.assertNotIn("mktemp -d /tmp/kmj-real-offsite-restore", source)
        self.assertLess(source.index("RECOVERY_SCRATCH_MODE_700"), source.index("rclone copyto"))
        self.assertLess(source.index("export TMPDIR="), source.index("verify_backup_bundle.sh\" \"$tmp/encrypted.age\""))

    def test_expanded_storage_is_bounded_before_any_tar_extraction(self) -> None:
        source = DRILL.read_text(encoding="utf-8")
        capacity = 'status RECOVERED_STORAGE_CAPACITY PASS'
        extractor = 'tar -xzf "$tmp/extracted/storage.tar.gz"'
        parity = '"$tmp/extracted/storage.tar.gz" "$tmp/restored-storage"'
        self.assertIn("--capacity-check", source)
        self.assertIn('df -Pk "$tmp/restored-storage"', source)
        self.assertIn('storage_free_kib * 1024', source)
        self.assertIn('status RECOVERED_STORAGE_CAPACITY FAIL', source)
        self.assertLess(source.index("--capacity-check"), source.index(capacity))
        self.assertLess(source.index(capacity), source.index(extractor))
        self.assertLess(source.index(extractor), source.index(parity))
        self.assertNotIn('tar -xzf "$tmp/extracted/storage.tar.gz" --skip-old-files', source)

    def test_recovery_cleanup_preserves_private_scratch_until_server_stopped(self) -> None:
        source = DRILL.read_text(encoding="utf-8")
        cleanup = source.split("pg_start_attempted=0\n", 1)[1].split(
            '\nmkdir -m 700 "$tmp/socket"', 1
        )[0]
        self.assertLess(source.index("pg_start_attempted=1"),
                        source.index('-w start >/dev/null'))
        for attempted, stop_rc, status_rc, original_rc, expected_rc, preserved in (
            (0, 1, 0, 2, 2, False),   # no start attempted
            (1, 0, 3, 0, 0, False),   # confirmed stopped
            (1, 0, 3, 7, 7, False),   # retain original failure
            (1, 1, 3, 0, 1, True),    # stop itself failed
            (1, 0, 0, 0, 1, True),    # still running
            (1, 0, 4, 7, 7, True),    # unknown status, failed drill
        ):
            with self.subTest(attempted=attempted, stop=stop_rc, status=status_rc, original=original_rc):
                with tempfile.TemporaryDirectory() as root:
                    base = Path(root)
                    tmp = base / "private-recovery"
                    tmp.mkdir(mode=0o700)
                    (tmp / "pgdata").mkdir()
                    sentinel = tmp / "pgdata" / "keep"
                    sentinel.write_text("synthetic recovery data", encoding="utf-8")
                    pgbin = base / "bin"
                    pgbin.mkdir()
                    stub = pgbin / "pg_ctl"
                    stub.write_text(
                        '#!/bin/sh\ncase "$*" in\n'
                        '*" stop") exit "$STOP_RC";;\n'
                        '*" status") exit "$STATUS_RC";;\n'
                        '*) exit 99;;\nesac\n', encoding="utf-8"
                    )
                    stub.chmod(0o700)
                    env = dict(os.environ, tmp=str(tmp), pgbin=str(pgbin),
                               STOP_RC=str(stop_rc), STATUS_RC=str(status_rc),
                               ATTEMPTED=str(attempted), ORIGINAL_RC=str(original_rc))
                    result = subprocess.run(
                        ["bash", "-c", 'set -Eeuo pipefail\n'
                         'status() { printf "%s=%s\\n" "$1" "$2"; }\n'
                         'pg_start_attempted=$ATTEMPTED\n' + cleanup +
                         '\nexit "$ORIGINAL_RC"\n'],
                        env=env, capture_output=True, text=True, timeout=15,
                    )
                    self.assertEqual(result.returncode, expected_rc, result.stdout + result.stderr)
                    self.assertEqual(tmp.exists(), preserved)
                    if preserved:
                        self.assertTrue(sentinel.is_file())
                        self.assertIn("RECOVERY_SCRATCH_PRESERVED=YES", result.stdout)
                        self.assertIn("DISPOSABLE_POSTGRES_CLEANUP=BLOCKED", result.stdout)
                        self.assertNotIn("RECOVERY_SCRATCH_CLEANUP=PASS", result.stdout)
                    else:
                        self.assertIn("RECOVERY_SCRATCH_CLEANUP=PASS", result.stdout)
                    self.assertNotIn(str(tmp), result.stdout)

    def test_disposable_restore_and_release_evidence_boundaries(self) -> None:
        source = DRILL.read_text(encoding="utf-8")
        for required in (
            "UNPRIVILEGED_OPERATOR",
            "INDEPENDENT_HOST_REQUIRED",
            "KMJ_ACK_ISOLATED_RECOVERY",
            "rclone copyto",
            "verify_backup_bundle.sh",
            "BACKUP_EXPECTED_CIPHER_SHA256",
            "INDEPENDENT_CIPHER_SHA256_WITNESS_REQUIRED",
            "check-independent-offsite-cipher-sha.py",
            "REMOTE_CIPHER_SHA256 PASS",
            "--auth-host=reject",
            "listen_addresses=''",
            "unix_socket_permissions=0700",
            "pg_restore",
            "to_regclass('public.users')",
            "verify-restored-storage-parity.py",
            "RECOVERED_STORAGE_CONTENT_PARITY FAIL",
            "RECOVERED_STORAGE_CONTENT_PARITY PASS",
            "RECOVERED_APP_FUNCTIONAL_QA NOT_VERIFIED",
            "MATCHING_PRODUCTION_APPROVAL NOT_VERIFIED",
            "SAFE_TO_ACTIVATE_PRODUCTION NOT_PROVEN",
        ):
            self.assertIn(required, source)
        for prohibited in ("systemctl restart", "DROP DATABASE", "PRODUCTION_DATABASE_MODIFIED YES"):
            self.assertNotIn(prohibited, source)


if __name__ == "__main__":
    unittest.main()
