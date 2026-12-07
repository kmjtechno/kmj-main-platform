import importlib.util
import pathlib
import tarfile
import tempfile
import unittest
from unittest.mock import patch

SCRIPT = pathlib.Path(__file__).resolve().parent / "operations/verify-elite-stage-artwork-recovery.py"
spec = importlib.util.spec_from_file_location("stage_artwork_recovery", SCRIPT)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class ArtworkRecoveryTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = pathlib.Path(self.temp.name)
        self.shared = self.root / "shared"
        self.art = self.root / "artwork"
        self.art.mkdir()
        (self.art / "nested").mkdir()
        (self.art / "nested/image.bin").write_bytes(b"image-data")
        (self.shared / "private").mkdir(parents=True)
        (self.shared / "private/sample").write_bytes(b"upload")
        (self.shared / "private/product-artwork").symlink_to(self.art)
        (self.root / ".env").write_bytes(b"APP_ENV=staging\n")
        self.archive = self.root / "original.tar.gz"
        with tarfile.open(self.archive, "w:gz") as archive:
            archive.add(self.root / ".env", arcname=".env")
            archive.add(self.shared, arcname="storage/app")

    def supplement(self):
        scratch = self.root / "scratch"
        scratch.mkdir()
        # The independent verifier's 4 GiB host reserve is unrelated to
        # these tiny synthetic fixtures; production retains its real limit.
        with patch.object(mod.verify, "RESERVE", 0):
            return mod.supplement(self.archive, self.root / "normalized.tar.gz",
                                  self.shared, self.art, scratch)

    def test_exact_artwork_bytes_and_unchanged_original(self):
        before = mod.file_hash(self.archive)
        result = self.supplement()
        self.assertEqual(result["uploadsRestored"], 2)
        self.assertEqual(result["artworkFilesRestored"], 1)
        self.assertEqual(result["sourceStorageSha256"], before)
        self.assertEqual(mod.file_hash(self.archive), before)
        self.assertTrue((self.shared / "private/product-artwork").is_symlink())
        self.assertEqual((self.root / "scratch/restored/storage/app/private/product-artwork/nested/image.bin").read_bytes(), b"image-data")
        self.assertEqual((self.root / "scratch/restored/storage/app/private/sample").read_bytes(), b"upload")

    def test_wrong_canonical_target_rejected(self):
        with self.assertRaises(ValueError):
            mod.inventory_archive(self.archive, self.root / "elsewhere")

    def test_storage_drift_rejected(self):
        (self.shared / "private/sample").write_bytes(b"changed")
        with self.assertRaisesRegex(ValueError, "STAGING_STORAGE_CHANGED"):
            self.supplement()

    def test_artwork_link_rejected(self):
        (self.art / "unexpected").symlink_to(self.root / ".env")
        with self.assertRaises(ValueError):
            self.supplement()

    def test_artwork_hardlink_rejected(self):
        (self.art / "hardlink").hardlink_to(self.root / ".env")
        with self.assertRaises(ValueError):
            self.supplement()

    def test_archive_unknown_link_and_traversal_rejected(self):
        for name in ("storage/app/unexpected", "storage/app/../escape"):
            with self.subTest(name=name):
                other = self.root / "bad.tar.gz"
                with tarfile.open(other, "w:gz") as archive:
                    item = tarfile.TarInfo(name)
                    item.type = tarfile.SYMTYPE
                    item.linkname = str(self.root / ".env")
                    archive.addfile(item)
                with self.assertRaises((ValueError, mod.verify.Blocked)):
                    mod.inventory_archive(other, self.art)


if __name__ == "__main__":
    unittest.main()
