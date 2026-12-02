"""Offline regression cases for the owner recovery storage-archive guard.

No production paths, database, root, network, or real customer files.
"""
from __future__ import annotations

import io
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest

SCRIPT = Path(__file__).resolve().parent / "operations/prepare-main-platform-local-recovery-exact.sh"
BEGIN = "python3 - \"$scratch/storage.tar.gz\" <<'STORAGE_ARCHIVE_VERIFY'\n"
END = "\nSTORAGE_ARCHIVE_VERIFY\n"
SOURCE = SCRIPT.read_text()
assert SOURCE.count(BEGIN) == 1
VALIDATOR = SOURCE.split(BEGIN, 1)[1].split(END, 1)[0]
RESTORE_BEGIN = "python3 - \"$scratch/storage.tar.gz\" <<'STORAGE_SCRATCH_RESTORE_VERIFY'\n"
RESTORE_END = "\nSTORAGE_SCRATCH_RESTORE_VERIFY\n"
assert SOURCE.count(RESTORE_BEGIN) == 1
RESTORER = SOURCE.split(RESTORE_BEGIN, 1)[1].split(RESTORE_END, 1)[0]


def entry(archive, name, data=b"", kind=tarfile.REGTYPE, link=""):
    item = tarfile.TarInfo(name)
    item.type = kind
    item.size = len(data) if kind == tarfile.REGTYPE else 0
    if kind in (tarfile.SYMTYPE, tarfile.LNKTYPE):
        item.linkname = link
    archive.addfile(item, io.BytesIO(data) if item.size else None)


def default_members(archive):
    entry(archive, "storage/app", kind=tarfile.DIRTYPE)
    entry(archive, "storage/app/public", kind=tarfile.DIRTYPE)
    entry(archive, "storage/app/public/customer-upload.bin", b"contents")
    entry(archive, ".env", b"PRIVATE-SYNTHETIC-SECRET")


class RecoveryArchiveGuardTests(unittest.TestCase):
    def make_archive(self, create):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        path = Path(tmp.name) / "storage.tar.gz"
        with tarfile.open(path, "w:gz") as archive:
            create(archive)
        return path

    def check(self, create, okay):
        path = self.make_archive(create)
        for program, success_marker, failure_marker in (
            (VALIDATOR, "BYTE_READ_PASS_RESTORE_NOT_VERIFIED", "LOCAL_STORAGE_ARCHIVE=BLOCKED"),
            (RESTORER, "LOCAL_STORAGE_SCRATCH_RESTORE=PASS_PRIVATE_ONLY",
             "LOCAL_STORAGE_SCRATCH_RESTORE=BLOCKED"),
        ):
            with self.subTest(program=success_marker):
                result = subprocess.run(
                    [sys.executable, "-", str(path)],
                    input=program, text=True, capture_output=True, timeout=10,
                    check=False,
                )
                self.assertEqual(result.returncode == 0, okay,
                                 result.stdout + result.stderr)
                if okay:
                    self.assertIn(success_marker, result.stdout)
                else:
                    self.assertIn(failure_marker, result.stderr)
                    self.assertNotIn(success_marker, result.stdout)
                self.assertNotIn("PRIVATE-SYNTHETIC-SECRET",
                                 result.stdout + result.stderr)

    def test_regular_content_passes_without_claiming_restore(self):
        self.check(default_members, True)

    def test_root_storage_symlink_is_not_backed_up_as_customer_bytes(self):
        def create(archive):
            entry(archive, "storage/app", kind=tarfile.SYMTYPE,
                  link="../../outside/customer")
            entry(archive, ".env", b"PRIVATE-SYNTHETIC-SECRET")
        self.check(create, False)

    def test_nested_symlink_is_never_counted_as_upload(self):
        def create(archive):
            default_members(archive)
            entry(archive, "storage/app/public/linked", kind=tarfile.SYMTYPE,
                  link="/private/missing")
        self.check(create, False)

    def test_hardlink_does_not_prove_independent_upload_bytes(self):
        def create(archive):
            default_members(archive)
            entry(archive, "storage/app/public/hard", kind=tarfile.LNKTYPE,
                  link="storage/app/public/customer-upload.bin")
        self.check(create, False)

    def test_duplicate_member_is_rejected(self):
        def create(archive):
            default_members(archive)
            entry(archive, "storage/app/public/customer-upload.bin", b"other")
        self.check(create, False)

    def test_path_traversal_is_rejected(self):
        def create(archive):
            default_members(archive)
            entry(archive, "storage/app/../private", b"unauthorized")
        self.check(create, False)

    def test_env_is_required_as_regular_file(self):
        def create(archive):
            entry(archive, "storage/app", kind=tarfile.DIRTYPE)
            entry(archive, ".env", kind=tarfile.DIRTYPE)
        self.check(create, False)

    def test_missing_storage_directory_fails(self):
        def create(archive):
            entry(archive, ".env", b"PRIVATE-SYNTHETIC-SECRET")
        self.check(create, False)

    def test_private_restore_has_strict_uncompressed_disk_reserve(self):
        path = self.make_archive(default_members)
        self.assertIn("MIN_FREE_RESERVE = 4 * 1024 * 1024 * 1024", RESTORER)
        # Change only the executed synthetic source, not a production path
        # or caller-controlled environment, to prove the fail-closed branch.
        low_capacity = RESTORER.replace(
            "MIN_FREE_RESERVE = 4 * 1024 * 1024 * 1024",
            "MIN_FREE_RESERVE = 1 << 62",
        )
        result = subprocess.run(
            [sys.executable, "-", str(path)], input=low_capacity,
            text=True, capture_output=True, check=False, timeout=10,
        )
        self.assertEqual(result.returncode, 2)
        self.assertIn("LOCAL_STORAGE_SCRATCH_RESTORE=BLOCKED", result.stderr)
        self.assertNotIn("PRIVATE-SYNTHETIC-SECRET", result.stdout + result.stderr)
        self.assertEqual(list(path.parent.glob("kmj-storage-scratch-*")), [])

    def test_corrupt_archive_fails_without_exposing_data(self):
        path = self.make_archive(default_members)
        path.write_bytes(b"not a valid archive PRIVATE-SYNTHETIC-SECRET")
        for program, marker in (
            (VALIDATOR, "LOCAL_STORAGE_ARCHIVE=BLOCKED"),
            (RESTORER, "LOCAL_STORAGE_SCRATCH_RESTORE=BLOCKED"),
        ):
            with self.subTest(marker=marker):
                result = subprocess.run(
                    [sys.executable, "-", str(path)], input=program,
                    text=True, capture_output=True, check=False, timeout=10,
                )
                self.assertEqual(result.returncode, 2)
                self.assertIn(marker, result.stderr)
                self.assertNotIn("PRIVATE-SYNTHETIC-SECRET", result.stderr)


if __name__ == "__main__":
    unittest.main()
