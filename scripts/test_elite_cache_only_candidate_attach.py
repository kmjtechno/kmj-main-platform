import hashlib
import importlib.util
import os
from pathlib import Path
import tempfile
import unittest

SCRIPT = Path(__file__).resolve().parent / "operations/elite-cache-only-candidate-attach.py"
spec = importlib.util.spec_from_file_location("cache_attach", SCRIPT)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)
SCANNER = {"klass": lambda name: "regenerable" if name.startswith(("framework/cache/", "framework/views/")) else "persistent"}


class CacheAttachTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.old = self.root / "old"
        self.shared = self.root / "shared"
        for base in (self.old, self.shared):
            (base / "framework/views").mkdir(parents=True)
            (base / "app/private").mkdir(parents=True)
        (self.old / "framework/views/generated.php").write_bytes(b"cache")
        (self.old / "app/.gitignore").write_bytes(b"*\n!.gitignore\n")
        self.tracked = {"app/.gitignore": hashlib.sha256(b"*\n!.gitignore\n").hexdigest()}

    def scan(self):
        fd = os.open(self.old, mod.DIR)
        try:
            return mod.strict_inventory(fd, SCANNER, self.tracked, self.shared)
        finally:
            os.close(fd)

    def test_cache_and_tracked_placeholder(self):
        files, _ = self.scan()
        self.assertEqual(set(files), {"framework/views/generated.php", "app/.gitignore"})

    def test_persistent_file_is_refused(self):
        (self.old / "app/private/customer.bin").write_bytes(b"customer")
        with self.assertRaisesRegex(ValueError, "NON_DISPOSABLE_FILE"):
            self.scan()

    def test_hidden_temp_refused(self):
        (self.old / "framework/views/.kmj-tmp-unreviewed").write_bytes(b"unknown")
        with self.assertRaisesRegex(ValueError, "NON_DISPOSABLE_FILE"):
            self.scan()

    def test_placeholder_must_match(self):
        (self.old / "app/.gitignore").write_bytes(b"changed")
        with self.assertRaisesRegex(ValueError, "PLACEHOLDER_DRIFT"):
            self.scan()

    def test_links_refused(self):
        (self.old / "framework/views/link").symlink_to(self.shared)
        with self.assertRaisesRegex(ValueError, "LINK_OR_SPECIAL_ENTRY"):
            self.scan()

    def test_hardlinks_refused(self):
        (self.old / "framework/views/hard").hardlink_to(self.old / "framework/views/generated.php")
        with self.assertRaisesRegex(ValueError, "UNSAFE_FILE"):
            self.scan()

    def test_missing_shared_directory_refused(self):
        (self.old / "app/new-class").mkdir()
        with self.assertRaisesRegex(ValueError, "SHARED_DIRECTORY_MISSING"):
            self.scan()

    def test_same_device_bind_mount_rejected(self):
        mod.reject_candidate_mounts(self.old, "20 1 8:1 / / rw - ext4 /dev/sda1 rw\n")
        record = f"21 20 8:1 /shared {self.old}/app rw - ext4 /dev/sda1 rw\n"
        with self.assertRaisesRegex(ValueError, "CANDIDATE_STORAGE_MOUNT"):
            mod.reject_candidate_mounts(self.old, record)

    def test_atomic_cross_directory_exchange_preserves_scaffold_and_shared(self):
        candidate, park = self.root / "candidate", self.root / "park"
        candidate.mkdir()
        park.mkdir()
        self.old.rename(candidate / "storage")
        (park / "storage").symlink_to(self.shared)
        (self.shared / "app/private/witness").write_bytes(b"customer")
        a, b = os.open(candidate, mod.DIR), os.open(park, mod.DIR)
        try:
            mod.exchange(a, "storage", b, "storage")
        finally:
            os.close(a)
            os.close(b)
        self.assertEqual((candidate / "storage").resolve(), self.shared)
        self.assertEqual((park / "storage/framework/views/generated.php").read_bytes(), b"cache")
        self.assertEqual((self.shared / "app/private/witness").read_bytes(), b"customer")


if __name__ == "__main__":
    unittest.main()
