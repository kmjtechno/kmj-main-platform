#!/usr/bin/env python3
"""Hermetic fixtures: no production files, keys, or services."""
import hashlib
import importlib.util
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

SCRIPT = Path(__file__).with_name("verify-age-sidecar-nofollow-20261119.py")
spec = importlib.util.spec_from_file_location("age_verifier", SCRIPT)
v = importlib.util.module_from_spec(spec)
spec.loader.exec_module(v)

class SidecarTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.c = self.root / "20261118T074553Z.tar.age"
        self.s = self.root / "20261118T074553Z.sha256"
        self.c.write_bytes(b"synthetic encrypted bytes only")
        self.good = hashlib.sha256(self.c.read_bytes()).hexdigest() + "  " + self.c.name + "\n"
        self.s.write_text(self.good, encoding="ascii")

    def write_pair(self, stamp):
        cipher = self.root / (stamp + ".tar.age")
        sidecar = self.root / (stamp + ".sha256")
        cipher.write_bytes(b"abc")
        sidecar.write_text(
            "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad"
            + "  " + cipher.name + "\n", encoding="ascii")
        return cipher, sidecar

    def test_relative_cipher_rejected(self):
        with self.assertRaises(v.Rejected):
            v.verify(self.c.name, str(self.s))

    def test_relative_sidecar_rejected(self):
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), self.s.name)

    def test_cipher_dot_segment_rejected(self):
        path = str(self.root) + "/./" + self.c.name
        with self.assertRaises(v.Rejected):
            v.verify(path, str(self.s))

    def test_sidecar_parent_segment_rejected(self):
        path = str(self.root) + "/../" + self.root.name + "/" + self.s.name
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), path)

    def test_double_slash_parent_rejected(self):
        path = str(self.root) + "//" + self.c.name
        with self.assertRaises(v.Rejected):
            v.verify(path, str(self.s))

    def test_valid(self):
        v.verify(str(self.c), str(self.s))

    def test_canonical_known_digest_vector(self):
        cipher, sidecar = self.write_pair("20261204T120000Z")
        self.assertEqual(sidecar.stat().st_size, 91)
        v.verify(str(cipher), str(sidecar))

    def test_valid_leap_day_and_v3_year_boundaries(self):
        for stamp in ("20000101T000000Z", "20000229T000000Z",
                      "20240229T235959Z", "20991231T235959Z"):
            with self.subTest(stamp=stamp):
                cipher, sidecar = self.write_pair(stamp)
                v.verify(str(cipher), str(sidecar))

    def test_invalid_calendar_stamp_rejected(self):
        for stamp in ("20260229T000000Z", "20260230T000000Z",
                      "20260431T000000Z", "20261301T000000Z",
                      "20260001T000000Z", "20261100T000000Z",
                      "20261118T240000Z", "20261118T006000Z",
                      "20261118T000060Z"):
            with self.subTest(stamp=stamp):
                cipher, sidecar = self.write_pair(stamp)
                with self.assertRaises(v.Rejected):
                    v.verify(str(cipher), str(sidecar))

    def test_noncanonical_timestamp_rejected(self):
        for stamp in ("backup-from-another-source", "19991231T235959Z",
                      "21000101T000000Z", "20261118t074553z",
                      "2026118T074553Z", "20261118T74553Z",
                      "20261118T074553Z-extra"):
            with self.subTest(stamp=stamp):
                cipher, sidecar = self.write_pair(stamp)
                with self.assertRaises(v.Rejected):
                    v.verify(str(cipher), str(sidecar))

    def test_legacy_cipher_suffix_sidecar_rejected(self):
        legacy = self.root / (self.c.name + ".sha256")
        legacy.write_text(self.good, encoding="ascii")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(legacy))

    def test_sidecar_must_name_same_stamp(self):
        other = self.root / "20261118T074554Z.sha256"
        other.write_text(self.good, encoding="ascii")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(other))

    def test_record_spacing_is_exact(self):
        for separator in (" ", "   ", "\t", " *"):
            with self.subTest(separator=separator):
                self.s.write_text(self.good.replace("  ", separator), encoding="ascii")
                with self.assertRaises(v.Rejected):
                    v.verify(str(self.c), str(self.s))

    def test_record_final_newline_is_exact(self):
        for ending in (b"", b"\r\n", b"\x00"):
            with self.subTest(ending=ending):
                self.s.write_bytes(self.good[:-1].encode("ascii") + ending)
                with self.assertRaises(v.Rejected):
                    v.verify(str(self.c), str(self.s))

    def test_cli_success_is_digest_only_and_read_only(self):
        before = {p.name: (p.read_bytes(), p.stat()) for p in self.root.iterdir()}
        result = subprocess.run([sys.executable, "-I", "-B", str(SCRIPT),
                                 str(self.c), str(self.s)], capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout, "AGE_SIDECAR_VERIFY=PASS_LOCAL_DIGEST_ONLY\n")
        self.assertEqual(result.stderr, "")
        self.assertEqual({p.name for p in self.root.iterdir()}, set(before))
        for name, (content, old) in before.items():
            path = self.root / name
            self.assertEqual(path.read_bytes(), content)
            new = path.stat()
            self.assertEqual((new.st_dev, new.st_ino, new.st_mode, new.st_size,
                              new.st_mtime_ns, new.st_ctime_ns),
                             (old.st_dev, old.st_ino, old.st_mode, old.st_size,
                              old.st_mtime_ns, old.st_ctime_ns))

    def test_cli_failure_is_redacted(self):
        self.c.write_bytes(b"tampered synthetic ciphertext")
        result = subprocess.run([sys.executable, "-I", "-B", str(SCRIPT),
                                 str(self.c), str(self.s)], capture_output=True, text=True)
        self.assertEqual(result.returncode, 1)
        self.assertEqual(result.stdout, "")
        self.assertEqual(result.stderr, "AGE_SIDECAR_VERIFY=FAIL\n")

    def test_sidecar_wrong_filename_rejected(self):
        alias = self.root / "unrelated.sha256"
        alias.write_text(self.good, encoding="ascii")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(alias))

    def test_sidecar_wrong_ciphertext_suffix_rejected(self):
        alias = self.root / (self.c.name + ".sha256.backup")
        alias.write_text(self.good, encoding="ascii")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(alias))

    def test_matching_sidecar_in_different_directory_rejected(self):
        other = self.root / "untrusted"
        other.mkdir()
        remote_sidecar = other / self.s.name
        remote_sidecar.write_text(self.good, encoding="ascii")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(remote_sidecar))

    def test_zero_byte_cipher_rejected_even_with_matching_digest(self):
        self.c.write_bytes(b"")
        self.s.write_text(hashlib.sha256(b"").hexdigest() + "  " + self.c.name + "\n", encoding="ascii")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_zero_byte_sidecar_rejected(self):
        self.s.write_bytes(b"")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_digest_mismatch(self):
        self.c.write_bytes(b"modified")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_duplicate_line(self):
        self.s.write_text(self.good * 2)
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_trailing_data(self):
        self.s.write_text(self.good + "\n")
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_wrong_basename(self):
        self.s.write_text(self.good.replace(self.c.name, "other.tar.age"))
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_uppercase_digest(self):
        self.s.write_text(self.good[:64].upper() + self.good[64:])
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_cipher_symlink(self):
        link = self.root / "20261118T074554Z.tar.age"
        link.symlink_to(self.c)
        matching_sidecar = self.root / "20261118T074554Z.sha256"
        matching_sidecar.write_text(self.good.replace(self.c.name, link.name), encoding="ascii")
        with self.assertRaises(OSError):
            v.verify(str(link), str(matching_sidecar))

    def test_sidecar_symlink(self):
        link = self.s
        self.s.unlink()
        link.symlink_to(self.root / "real.sha256")
        (self.root / "real.sha256").write_text(self.good, encoding="ascii")
        with self.assertRaises(OSError):
            v.verify(str(self.c), str(link))

    def test_parent_symlink(self):
        link = self.root / "linked"
        link.symlink_to(self.root, target_is_directory=True)
        with self.assertRaises(OSError):
            v.verify(str(link / self.c.name), str(self.s))

    def test_hardlink(self):
        link = self.root / "copy.tar.age"
        os.link(self.c, link)
        with self.assertRaises(v.Rejected):
            v.verify(str(self.c), str(self.s))

    def test_fifo(self):
        self.c.unlink()
        os.mkfifo(self.c)
        with self.assertRaisesRegex(v.Rejected, "not a singly-linked regular file"):
            v.verify(str(self.c), str(self.s))

    def test_missing_sidecar(self):
        self.s.unlink()
        with self.assertRaises(OSError):
            v.verify(str(self.c), str(self.s))

    def test_cipher_swap_during_hash(self):
        original = v.os.read
        swapped = False
        def swap(fd, size):
            nonlocal swapped
            data = original(fd, size)
            if size == 1024 * 1024 and not swapped:
                swapped = True
                self.c.rename(self.root / "old.tar.age")
                self.c.write_bytes(b"replacement")
            return data
        v.os.read = swap
        try:
            with self.assertRaises(v.Rejected):
                v.verify(str(self.c), str(self.s))
            self.assertTrue(swapped)
        finally:
            v.os.read = original

    def test_cipher_entry_swap_at_final_rewalk(self):
        original = v.open_parent
        calls = 0
        def rewalk(path):
            nonlocal calls
            calls += 1
            if calls == 3:
                self.c.rename(self.root / "cipher-original.tar.age")
                self.c.write_bytes(b"replacement")
            return original(path)
        v.open_parent = rewalk
        try:
            with self.assertRaises(v.Rejected):
                v.verify(str(self.c), str(self.s))
            self.assertGreaterEqual(calls, 3)
        finally:
            v.open_parent = original

    def test_sidecar_entry_swap_at_final_rewalk(self):
        original = v.open_parent
        calls = 0
        def rewalk(path):
            nonlocal calls
            calls += 1
            if calls == 4:
                self.s.rename(self.root / "sidecar-original.sha256")
                self.s.write_text(self.good, encoding="ascii")
            return original(path)
        v.open_parent = rewalk
        try:
            with self.assertRaises(v.Rejected):
                v.verify(str(self.c), str(self.s))
            self.assertGreaterEqual(calls, 4)
        finally:
            v.open_parent = original

    def test_parent_directory_swap_during_hash(self):
        original = v.os.read
        archive_dir = self.root / "archive"
        archive_dir.mkdir()
        moved_cipher = archive_dir / self.c.name
        moved_sidecar = archive_dir / self.s.name
        self.c.rename(moved_cipher)
        self.s.rename(moved_sidecar)
        swapped = False
        def swap(fd, size):
            nonlocal swapped
            data = original(fd, size)
            if size == 1024 * 1024 and not swapped:
                swapped = True
                archive_dir.rename(self.root / "renamed")
                archive_dir.mkdir()
            return data
        v.os.read = swap
        try:
            with self.assertRaises(v.Rejected):
                v.verify(str(moved_cipher), str(moved_sidecar))
            self.assertTrue(swapped)
        finally:
            v.os.read = original


    def test_sidecar_inplace_mutation_during_cipher_hash(self):
        # A sidecar opened before hashing must remain byte-for-byte stable.
        original_read = v.os.read
        changed = False
        def mutate(fd, size):
            nonlocal changed
            data = original_read(fd, size)
            if size == 1024 * 1024 and not changed:
                changed = True
                self.s.write_text(self.good.replace("  ", " *", 1), encoding="ascii")
            return data
        v.os.read = mutate
        try:
            with self.assertRaises(v.Rejected):
                v.verify(str(self.c), str(self.s))
            self.assertTrue(changed)
        finally:
            v.os.read = original_read

    def test_cipher_inplace_mutation_during_hash(self):
        # A stable pathname alone is insufficient: reject modified opened data.
        original_read = v.os.read
        changed = False
        def mutate(fd, size):
            nonlocal changed
            data = original_read(fd, size)
            if size == 1024 * 1024 and not changed:
                changed = True
                with self.c.open("r+b") as out:
                    out.seek(0)
                    out.write(b"X")
            return data
        v.os.read = mutate
        try:
            with self.assertRaises(v.Rejected):
                v.verify(str(self.c), str(self.s))
            self.assertTrue(changed)
        finally:
            v.os.read = original_read


    def test_sidecar_unlinked_during_cipher_hash(self):
        # An opened sidecar FD is not proof that its original pathname survives.
        original_read = v.os.read
        changed = False
        def unlink(fd, size):
            nonlocal changed
            data = original_read(fd, size)
            if size == 1024 * 1024 and not changed:
                changed = True
                self.s.unlink()
            return data
        v.os.read = unlink
        try:
            with self.assertRaises((OSError, v.Rejected)):
                v.verify(str(self.c), str(self.s))
            self.assertTrue(changed)
        finally:
            v.os.read = original_read

    def test_parent_replaced_by_symlink_at_final_rewalk(self):
        # An open directory FD must not authorize a newly symlinked path.
        archive = self.root / "archive"
        archive.mkdir()
        cipher = archive / self.c.name
        sidecar = archive / self.s.name
        self.c.rename(cipher)
        self.s.rename(sidecar)
        original_open = v.open_parent
        calls = 0
        def rewalk(path):
            nonlocal calls
            calls += 1
            if calls == 3:
                moved = self.root / "moved"
                archive.rename(moved)
                archive.symlink_to(moved, target_is_directory=True)
            return original_open(path)
        v.open_parent = rewalk
        try:
            with self.assertRaises((OSError, v.Rejected)):
                v.verify(str(cipher), str(sidecar))
            self.assertGreaterEqual(calls, 3)
        finally:
            v.open_parent = original_open

if __name__ == "__main__":
    unittest.main()
