"""Hermetic P0 backup verifier cases: no DB, age keys, shell or network.

The real outer-bundle validation program is extracted from the here-doc in
verify_backup_bundle.sh and exercised against tiny temporary gzip archives.
A syntactically valid, checksum-shaped bundle must never get archive PASS
when an inner member uses a spelling forbidden by the actual restore drill.
"""
from __future__ import annotations

import hashlib
import io
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
VERIFIER = ROOT / "scripts/verify_backup_bundle.sh"


def embedded_verifier() -> str:
    text = VERIFIER.read_text(encoding="utf-8")
    start = "python3 - \"$bundle_tar\" \"$WORKDIR\" <<'PY'\n"
    return text.split(start, 1)[1].split("\nPY\n", 1)[0]


def make_archive(path: Path, objects: list[tuple[str, bytes | None]]) -> None:
    with tarfile.open(path, "w:gz") as tar:
        for name, payload in objects:
            directory = payload is None
            item = tarfile.TarInfo(name)
            item.type = tarfile.DIRTYPE if directory else tarfile.REGTYPE
            item.mode = 0o700 if directory else 0o600
            item.size = 0 if directory else len(payload)
            tar.addfile(item, None if directory else io.BytesIO(payload))


def build_bundle(work: Path, member: str) -> Path:
    inner = work / "storage.tar.gz"
    make_archive(inner, [
        ("storage/app/", None),
        ("storage/app/assets/", None),
        (member, b"non-sensitive synthetic file"),
    ])
    values = {
        "database.dump": b"synthetic-pg-dump-not-real-db",
        "storage.tar.gz": inner.read_bytes(),
        "metadata.txt": b"created_at_utc=20261202T000000Z\n",
    }
    values["SHA256SUMS"] = "".join(
        f"{hashlib.sha256(values[name]).hexdigest()}  {name}\n"
        for name in ("database.dump", "storage.tar.gz", "metadata.txt")
    ).encode("ascii")
    bundle = work / "bundle.tar.gz"
    make_archive(bundle, [(name, contents) for name, contents in values.items()])
    return bundle


class BackupBundleRawMemberTests(unittest.TestCase):
    def check_member(self, member: str, expected_pass: bool) -> None:
        with tempfile.TemporaryDirectory(prefix="kmj-canonical-inner-") as directory:
            work = Path(directory)
            bundle = build_bundle(work, member)
            output = work / "out"
            output.mkdir(mode=0o700)
            result = subprocess.run(
                [sys.executable, "-B", "-c", embedded_verifier(), str(bundle), str(output)],
                capture_output=True, text=True, check=False, timeout=15,
            )
            if expected_pass:
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertIn("PASS: bounded backup archive", result.stdout)
            else:
                self.assertEqual(result.returncode, 3, (member, result.stdout, result.stderr))
                self.assertNotIn("BACKUP_ARCHIVE_INTEGRITY=PASS", result.stdout)
                self.assertIn("unsafe or invalid decrypted backup archive", result.stderr)

    def test_regular_canonical_storage_path_passes(self) -> None:
        self.check_member("storage/app/assets/photo.jpg", True)

    def test_dot_segment_refused_before_archive_pass(self) -> None:
        self.check_member("storage/app/./photo.jpg", False)

    def test_duplicate_separator_refused_before_archive_pass(self) -> None:
        self.check_member("storage/app//photo.jpg", False)

    def test_dotdot_traversal_refused_before_archive_pass(self) -> None:
        self.check_member("storage/app/../photo.jpg", False)

    def test_backslash_refused_before_archive_pass(self) -> None:
        self.check_member(r"storage/app\\photo.jpg", False)

    def test_file_masquerading_as_storage_root_refused(self) -> None:
        self.check_member("storage/app", False)


if __name__ == "__main__":
    unittest.main()
