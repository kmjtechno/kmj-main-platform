"""Regression for the staging backup reader. Does not need a DB or root."""
import hashlib
import importlib.util
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch


def load_owner():
    path = Path(__file__).with_name("elite-sales-staging-owner-20122026.py")
    spec = importlib.util.spec_from_file_location("stage_owner", path)
    owner = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(owner)
    return owner


owner = load_owner()


class StreamTest(unittest.TestCase):
    def run_archive(self, payload, directory, failure=None):
        # Pass the real FD across an exec boundary. A mocked .tell() cannot
        # demonstrate where a child such as pg_restore starts reading.
        launch = subprocess.run

        def read_like_child(argv, **kw):
            self.assertEqual(argv[-1], "--list")
            self.assertIn("pg_restore", argv[-2])
            self.assertEqual(argv[:len(owner.AS_STAGE)], owner.AS_STAGE)
            child = (
                "import os,sys,hashlib;"
                "assert os.lseek(0,0,os.SEEK_CUR)==0;"
                "data=sys.stdin.buffer.read();"
                "assert data.startswith(b'PGDMP');"
                "assert hashlib.sha256(data).hexdigest()==sys.argv[1];"
                "sys.exit(int(sys.argv[2]))"
            )
            return launch([sys.executable, "-I", "-c", child, hashlib.sha256(payload).hexdigest(),
                           str(failure or 0)], **kw)

        def dump(mode, stream):
            self.assertEqual(mode, "backup")
            stream.write(payload)

        with patch.object(owner, "php", side_effect=dump), patch.object(owner.subprocess, "run", side_effect=read_like_child):
            owner.stage_backup(directory)

    def test_descriptor_offset(self):
        for size in (0, 45, 4091, 4096, 8192, 2**20):
            data = b"PGDMP" + b"z" * size
            with self.subTest(size=size), tempfile.TemporaryDirectory() as tmp:
                d = Path(tmp)
                self.run_archive(data, d)
                self.assertEqual((d/"SHA256SUMS").read_text(),
                                 hashlib.sha256(data).hexdigest() + "  staging.pgdump\n")

    def test_bad_magic_is_blocked(self):
        with tempfile.TemporaryDirectory() as tmp:
            d = Path(tmp)
            with self.assertRaisesRegex(owner.Blocked, 'DUMP_FORMAT'):
                self.run_archive(b'invalid', d)
            self.assertFalse((d/"SHA256SUMS").exists())

    def test_restore_failure_stops(self):
        with tempfile.TemporaryDirectory() as tmp:
            d = Path(tmp)
            with self.assertRaisesRegex(owner.Blocked, "PG18_LIST_EXIT_3"):
                self.run_archive(b'PGDMP'+b'z'*8192, d, 3)
            self.assertFalse((d/"SHA256SUMS").exists())

    def test_never_replaces_a_previous_dump(self):
        with tempfile.TemporaryDirectory() as tmp:
            d = Path(tmp)
            old = d/"staging.pgdump"
            old.write_bytes(b'original')
            with self.assertRaises(FileExistsError):
                self.run_archive(b'PGDMP'+b'z'*200, d)
            self.assertEqual(old.read_bytes(), b'original')


if __name__ == '__main__':
    unittest.main()
