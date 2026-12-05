"""No-network proof that remote ciphertext requires independently pinned SHA-256.

All samples are synthetic; tests never read customer archives or private keys.
"""
from __future__ import annotations

import hashlib
from pathlib import Path
import os
import subprocess
import sys
import tempfile
import unittest

SCRIPT = Path(__file__).resolve().parent / "operations/check-independent-offsite-cipher-sha.py"


class IndependentCipherWitnessTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.cipher = self.root / "remote-downloaded.tar.age"
        self.cipher.write_bytes(b"synthetic ciphertext")
        self.digest = hashlib.sha256(b"synthetic ciphertext").hexdigest()

    def check(self, path, digest, success):
        p = subprocess.run(
            [sys.executable, str(SCRIPT), str(path), digest],
            capture_output=True, text=True, timeout=10, check=False,
        )
        self.assertEqual(p.returncode == 0, success, p.stdout + p.stderr)
        self.assertEqual(p.stdout.strip(),
                         "REMOTE_CIPHER_SHA256=PASS" if success else "REMOTE_CIPHER_SHA256=FAIL")
        self.assertNotIn(self.digest, p.stdout + p.stderr)
        self.assertNotIn("synthetic ciphertext", p.stdout + p.stderr)

    def test_match_authenticates_exact_bytes_without_claiming_restore(self):
        self.check(self.cipher, self.digest, True)

    def test_mismatch_rejected_before_decrypt(self):
        self.check(self.cipher, "0" * 64, False)

    def test_same_size_forged_cipher_rejected(self):
        original = self.cipher.read_bytes()
        self.cipher.write_bytes(b"x" + original[1:])
        self.check(self.cipher, self.digest, False)

    def test_missing_cipher_never_passes(self):
        self.check(self.root / "not-found.age", self.digest, False)

    def test_symlink_to_matching_cipher_never_passes(self):
        p = self.root / "link.age"
        p.symlink_to(self.cipher)
        self.check(p, self.digest, False)


    def test_symlinked_ancestor_cannot_reuse_local_cipher(self):
        # The final basename is a normal file, but its parent is a symlink.
        # O_NOFOLLOW on only the basename previously accepted this path.
        alias = self.root / "alias"
        alias.symlink_to(self.root, target_is_directory=True)
        self.check(alias / self.cipher.name, self.digest, False)

    def test_relative_path_cannot_avoid_parent_anchor(self):
        relative = Path(os.path.relpath(self.cipher, Path.cwd()))
        self.check(relative, self.digest, False)

    def test_dotdot_path_is_rejected_even_when_target_bytes_match(self):
        (self.root / "intermediate").mkdir()
        indirect = self.root / "intermediate" / ".." / self.cipher.name
        self.check(indirect, self.digest, False)

    def test_hardlink_to_matching_cipher_never_passes(self):
        p = self.root / "hardlink.age"
        os.link(self.cipher, p)
        self.check(p, self.digest, False)

    def test_open_rejects_fifo_substituted_after_regular_file_stat(self):
        import importlib.util
        from unittest import mock
        spec = importlib.util.spec_from_file_location("cipher_witness", SCRIPT)
        mod = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(mod)
        original_open = os.open
        observed = []

        def swap_before_open(path, flags, *args, **kwargs):
            if path == self.cipher.name and kwargs.get("dir_fd") is not None:
                observed.append(flags)
                # Assert before opening a FIFO so the regression cannot hang
                # even if the nonblocking guard is removed.
                self.assertTrue(flags & os.O_NONBLOCK)
                self.cipher.unlink()
                os.mkfifo(self.cipher)
            return original_open(path, flags, *args, **kwargs)

        with mock.patch.object(mod.os, "open", side_effect=swap_before_open):
            self.assertFalse(mod.verify(self.cipher, self.digest))
        self.assertEqual(len(observed), 1)

    def test_invalid_witness_format_rejected(self):
        for digest in ("", "bad", "a"*63, "a"*65,
                       self.digest.upper(), self.digest + "\n",
                       self.digest + " ", "0"*63 + "\xff"):
            with self.subTest(digest=repr(digest)):
                self.check(self.cipher, digest, False)

    def test_empty_cipher_is_not_a_backup(self):
        self.cipher.write_bytes(b"")
        self.check(self.cipher, hashlib.sha256(b"").hexdigest(), False)

    def test_bad_argument_count_never_accepts_remote(self):
        p = subprocess.run(
            [sys.executable, str(SCRIPT)], capture_output=True,
            text=True, check=False, timeout=5,
        )
        self.assertEqual(p.returncode, 2)
        self.assertIn("REMOTE_CIPHER_SHA256=BLOCKED", p.stderr)


if __name__ == "__main__":
    unittest.main()
