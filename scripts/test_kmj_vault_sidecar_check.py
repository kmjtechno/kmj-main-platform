"""Fixture tests for scripts/kmj-vault-sidecar-check.sh (no root, no keys, synthetic bytes)."""
from __future__ import annotations

import hashlib
import os
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).with_name("kmj-vault-sidecar-check.sh")


class VaultSidecarTest(unittest.TestCase):
    def setUp(self):
        self.tmp = Path(tempfile.mkdtemp(prefix="kmj-vault-"))
        self.addCleanup(shutil.rmtree, self.tmp, True)
        self.vault = self.tmp / "vault"
        self.vault.mkdir()
        self.receipts = self.tmp / "receipts"

    def pair(self, stamp, data=b"synthetic", sidecar_hash=None, sidecar=True):
        c = self.vault / f"{stamp}.tar.age"
        c.write_bytes(data)
        if sidecar:
            h = sidecar_hash or hashlib.sha256(data).hexdigest()
            (self.vault / f"{stamp}.sha256").write_text(f"{h}  {c.name}\n")

    def run_check(self, *args):
        env = {**os.environ, "KMJ_ALLOW_NONROOT_FOR_TESTS": "1", "KMJ_VAULT_DIR": str(self.vault),
               "KMJ_VAULT_RECEIPT_DIR": str(self.receipts)}
        return subprocess.run(["bash", str(SCRIPT), *args], capture_output=True, text=True, env=env)

    def test_all_match_passes_with_counts_only(self):
        self.pair("20261126T133036Z")
        self.pair("20261126T023521Z", b"other")
        r = self.run_check()
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn("COUNTS ciphers=2 match=2 mismatch=0 bad_format=0 missing_sidecar=0", r.stdout)
        text = next(self.receipts.glob("vault-sidecar.*.txt")).read_text()
        self.assertNotIn("2026112", text)
        self.assertIn("decrypted=no", text)

    def test_mismatch_fails(self):
        self.pair("20261126T133036Z", sidecar_hash="0" * 64)
        r = self.run_check()
        self.assertEqual(r.returncode, 1)
        self.assertIn("mismatch=1", r.stdout)

    def test_missing_sidecar_and_bad_format_fail(self):
        self.pair("20261126T133036Z", sidecar=False)
        self.assertEqual(self.run_check().returncode, 1)
        self.pair("20261126T023521Z", sidecar_hash="zz")
        r = self.run_check()
        self.assertEqual(r.returncode, 1)
        self.assertIn("bad_format=1", r.stdout)

    def test_old_wrong_sidecar_name_is_not_accepted(self):
        self.pair("20261126T133036Z", sidecar=False)
        (self.vault / "20261126T133036Z.tar.age.sha256").write_text("0" * 64 + "  x\n")
        r = self.run_check()
        self.assertEqual(r.returncode, 1)
        self.assertIn("missing_sidecar=1", r.stdout)

    def test_broken_cipher_symlink_cannot_be_hidden(self):
        self.pair("20261201T023315Z")
        (self.vault / "20261201T030000Z.tar.age").symlink_to(
            self.vault / "absent-encrypted-file")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1)
        self.assertIn("bad_format=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_orphan_sidecar_blocks_even_when_other_pairs_match(self):
        self.pair("20261201T023315Z")
        (self.vault / "20261130T023315Z.sha256").write_text(
            "0" * 64 + "  20261130T023315Z.tar.age\n")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1)
        self.assertIn("orphan_sidecar=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_only_orphan_sidecar_is_not_a_backup(self):
        (self.vault / "20261201T023315Z.sha256").write_text(
            "0" * 64 + "  20261201T023315Z.tar.age\n")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1)
        self.assertIn("ciphers=0", r.stdout)
        self.assertIn("orphan_sidecar=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_sidecar_naming_other_file_is_bad_format(self):
        self.pair("20261126T133036Z")
        (self.vault / "20261126T133036Z.sha256").write_text(
            hashlib.sha256(b"synthetic").hexdigest() + "  other.tar.age\n")
        r = self.run_check()
        self.assertEqual(r.returncode, 1)
        self.assertIn("bad_format=1", r.stdout)

    def test_inspect_verifies_digest_without_creating_receipts(self):
        self.pair("20261201T023315Z", b"synthetic ciphertext")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn("VAULT_SIDECAR_CHECK=PASS", r.stdout)
        self.assertIn("COUNTS ciphers=1 match=1 mismatch=0", r.stdout)
        self.assertIn("MODE=READ_ONLY", r.stdout)
        self.assertIn("restore_proven=no", r.stdout)
        self.assertNotIn("RECEIPT=", r.stdout)
        self.assertFalse(self.receipts.exists(), "inspect must never create a directory")

    def test_inspect_rejects_tampering_without_receipt_write(self):
        self.pair("20261201T023315Z", b"synthetic ciphertext",
                  sidecar_hash="0" * 64)
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1)
        self.assertIn("VAULT_SIDECAR_CHECK=FAIL", r.stdout)
        self.assertIn("mismatch=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_rejects_extra_sidecar_line_even_when_first_line_is_correct(self):
        self.pair("20261201T023315Z")
        with (self.vault / "20261201T023315Z.sha256").open("a") as f:
            f.write("extra untrusted line\n")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1)
        self.assertIn("bad_format=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_rejects_missing_sidecar_final_newline(self):
        self.pair("20261201T023315Z")
        path = self.vault / "20261201T023315Z.sha256"
        path.write_bytes(path.read_bytes().rstrip(b"\n"))
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1)
        self.assertIn("bad_format=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_rejects_sidecar_with_nul_instead_of_final_newline(self):
        self.pair("20261201T023315Z")
        sidecar = self.vault / "20261201T023315Z.sha256"
        canonical = sidecar.read_bytes()
        self.assertTrue(canonical.endswith(b"\\n"))
        sidecar.write_bytes(canonical[:-1] + b"\\x00")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1, r.stderr)
        self.assertIn("VAULT_SIDECAR_CHECK=FAIL", r.stdout)
        self.assertIn("bad_format=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_inspect_does_not_modify_existing_receipt_directory(self):
        self.pair("20261201T023315Z")
        self.receipts.mkdir(mode=0o700)
        sample = self.receipts / "existing-witness.txt"
        sample.write_text("untouched\n")
        before_mode = self.receipts.stat().st_mode & 0o777
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertEqual(sample.read_text(), "untouched\n")
        self.assertEqual(before_mode, self.receipts.stat().st_mode & 0o777)
        self.assertEqual([p.name for p in self.receipts.iterdir()], [sample.name])

    def test_inspect_rejects_valid_hash_with_fake_backup_name(self):
        self.pair("20261202T023302Z")
        self.pair("backup-from-another-source", b"unrelated archive")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1, r.stderr)
        self.assertIn("VAULT_SIDECAR_CHECK=FAIL", r.stdout)
        self.assertIn("ciphers=1 match=1", r.stdout)
        self.assertIn("bad_format=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_inspect_rejects_calendar_invalid_stamp_with_matching_hash(self):
        self.pair("20261302T023302Z")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 1, r.stderr)
        self.assertIn("VAULT_SIDECAR_CHECK=FAIL", r.stdout)
        self.assertIn("ciphers=0", r.stdout)
        self.assertIn("bad_format=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_inspect_accepts_valid_leap_day_stamp(self):
        self.pair("20240229T023302Z")
        r = self.run_check("--inspect")
        self.assertEqual(r.returncode, 0, r.stderr)
        self.assertIn("VAULT_SIDECAR_CHECK=PASS", r.stdout)
        self.assertIn("ciphers=1 match=1", r.stdout)
        self.assertFalse(self.receipts.exists())

    def test_arguments_fail_closed(self):
        self.pair("20261201T023315Z")
        for args in (("--inspect", "--write"), ("--unknown",), ("/tmp/receipt",)):
            with self.subTest(args=args):
                r = self.run_check(*args)
                self.assertEqual(r.returncode, 2)
                self.assertIn("BLOCKED_ARGUMENTS", r.stderr)
        self.assertFalse(self.receipts.exists())

    def test_empty_vault_fails_closed(self):
        self.assertEqual(self.run_check().returncode, 1)


if __name__ == "__main__":
    unittest.main()
