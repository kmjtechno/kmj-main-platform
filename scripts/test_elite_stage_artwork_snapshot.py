"""No privileged host or production paths; all fixtures are disposable."""
import importlib.util
import io
import json
import os
from pathlib import Path
import stat
import tarfile
import tempfile
import unittest

SPEC = importlib.util.spec_from_file_location(
    'artwork', Path(__file__).parent / 'operations/elite_stage_artwork_snapshot.py')
a = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(a)


class SnapshotTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.base = Path(self.temp.name)
        self.stage = self.base / 'stage'
        self.sha = 'a' * 40
        self.stage_dir = self.stage / 'releases' / self.sha / 'apps/platform'
        self.stage_dir.mkdir(parents=True)
        self.site = self.stage / 'htdocs/staging.kmjtechno.com'
        self.site.parent.mkdir(parents=True)
        self.site.symlink_to(self.stage_dir)
        self.shared = self.stage / 'shared'
        self.storage = self.shared / 'storage-live'
        self.artwork = self.shared / 'product-artwork'
        (self.storage / 'private').mkdir(parents=True)
        self.artwork.mkdir()
        (self.stage_dir / 'storage').mkdir()
        (self.stage_dir / 'storage/app').symlink_to(self.storage)
        (self.storage / 'private/product-artwork').symlink_to(self.artwork)
        (self.storage / 'private/info.txt').write_text('client data')
        (self.artwork / 'official-logo.png').write_bytes(b'ARTWORK TEST BYTES')
        self.backups = self.base / 'backup'
        self.backups.mkdir(mode=0o700)

    def test_separate_artwork_archive_is_verified_and_nofollow(self):
        storage, artwork = a.fixed_sources(self.stage, self.sha)
        out = self.backups / 'new'
        report = a.write_snapshot(storage, artwork, out, self.sha, 'b' * 40)
        self.assertEqual(report['artworkFiles'], 1)
        self.assertFalse(report['offsiteRestoreVerified'])
        self.assertEqual(report['candidateSha'], 'b' * 40)
        for filename in ('storage.tar.gz', 'artwork.tar.gz', 'manifest.json'):
            self.assertEqual((out / filename).stat().st_mode & 0o777, 0o600)
        self.assertEqual(json.loads((out / 'manifest.json').read_text()), report)
        verified = a.verify_existing_snapshot(out, self.sha, 'b' * 40, artwork_link=self.artwork)
        self.assertEqual(verified['storageTarSha256'], report['storageTarSha256'])
        with self.assertRaisesRegex(a.Blocked, 'SNAPSHOT_IDENTITY_MISMATCH'):
            a.verify_existing_snapshot(out, self.sha, 'c' * 40, artwork_link=self.artwork)
        with tarfile.open(out / 'storage.tar.gz', 'r:gz') as t:
            link = t.getmember('storage/app/private/product-artwork')
            self.assertTrue(link.issym())
            self.assertEqual(link.linkname, str(self.artwork))
            self.assertFalse(any(x.name.endswith('official-logo.png') for x in t))
        with tarfile.open(out / 'artwork.tar.gz', 'r:gz') as t:
            logo = t.extractfile('product-artwork/official-logo.png')
            self.assertEqual(logo.read(), b'ARTWORK TEST BYTES')
        with self.assertRaisesRegex(a.Blocked, 'SNAPSHOT_ALREADY_EXISTS'):
            a.write_snapshot(storage, artwork, out, self.sha, 'b' * 40)

    def test_reject_stale_stage_and_untrusted_canonical_link(self):
        self.site.unlink()
        self.site.symlink_to(self.shared)
        with self.assertRaisesRegex(a.Blocked, 'STAGING_POINTER_DRIFT'):
            a.fixed_sources(self.stage, self.sha)
        self.site.unlink()
        self.site.symlink_to(self.stage_dir)
        (self.storage / 'private/product-artwork').unlink()
        (self.storage / 'private/product-artwork').symlink_to(self.storage)
        with self.assertRaisesRegex(a.Blocked, 'ARTWORK_LINK_NONCANONICAL'):
            a.fixed_sources(self.stage, self.sha)

    def test_reject_artwork_symlink_hardlink_and_fifo(self):
        store, art = a.fixed_sources(self.stage, self.sha)
        (self.artwork / 'foreign').symlink_to('/etc/passwd')
        with self.assertRaisesRegex(a.Blocked, 'UNEXPECTED_SYMLINK'):
            a.write_snapshot(store, art, self.backups / 'unsafe1', self.sha, 'b' * 40)
        (self.artwork / 'foreign').unlink()
        os.link(self.artwork / 'official-logo.png', self.artwork / 'other.png')
        with self.assertRaisesRegex(a.Blocked, 'HARDLINK_REJECTED'):
            a.write_snapshot(store, art, self.backups / 'unsafe2', self.sha, 'b' * 40)
        (self.artwork / 'other.png').unlink()
        if hasattr(os, 'mkfifo'):
            os.mkfifo(self.artwork / 'pipe')
            with self.assertRaisesRegex(a.Blocked, 'SPECIAL_NODE_REJECTED'):
                a.write_snapshot(store, art, self.backups / 'unsafe3', self.sha, 'b' * 40)

    def test_reject_resume_archive_tampering_and_manifest_symlink(self):
        store, art = a.fixed_sources(self.stage, self.sha)
        out = self.backups / 'restore-check'
        a.write_snapshot(store, art, out, self.sha, 'b' * 40)
        # A changed archive with the original root-only manifest is refused.
        with (out / 'artwork.tar.gz').open('ab') as f:
            f.write(b'TAMPER')
        with self.assertRaisesRegex(a.Blocked, 'SNAPSHOT_ARCHIVE_DIGEST_MISMATCH'):
            a.verify_existing_snapshot(out, self.sha, 'b' * 40, artwork_link=self.artwork)
        # Do not follow a forged manifest link, even when its target exists.
        (out / 'manifest.json').unlink()
        (out / 'manifest.json').symlink_to('/etc/passwd')
        with self.assertRaisesRegex(a.Blocked, 'MANIFEST_FILE_UNSAFE'):
            a.verify_existing_snapshot(out, self.sha, 'b' * 40, artwork_link=self.artwork)

    def test_reject_unexpected_private_snapshot_entry(self):
        storage, artwork = a.fixed_sources(self.stage, self.sha)
        out = self.backups / 'extra'
        a.write_snapshot(storage, artwork, out, self.sha, 'b' * 40)
        (out / 'unexpected').write_bytes(b'never publish extra payloads')
        with self.assertRaisesRegex(a.Blocked, 'SNAPSHOT_UNEXPECTED_ENTRY'):
            a.verify_existing_snapshot(out, self.sha, 'b' * 40, artwork_link=self.artwork)

    def test_readback_rejects_false_manifest_counts(self):
        storage, artwork = a.fixed_sources(self.stage, self.sha)
        out = self.backups / 'bad-counts'
        a.write_snapshot(storage, artwork, out, self.sha, 'b' * 40)
        manifest = out / 'manifest.json'
        data = json.loads(manifest.read_text())
        data['artworkFiles'] += 1
        manifest.write_text(json.dumps(data, sort_keys=True))
        with self.assertRaisesRegex(a.Blocked, 'SNAPSHOT_COUNTER_MISMATCH'):
            a.verify_existing_snapshot(
                out, self.sha, 'b' * 40, artwork_link=self.artwork,
            )

    def test_readback_rejects_traversal_even_with_updated_archive_sha(self):
        storage, artwork = a.fixed_sources(self.stage, self.sha)
        out = self.backups / 'bad-members'
        a.write_snapshot(storage, artwork, out, self.sha, 'b' * 40)
        archive = out / 'artwork.tar.gz'
        with tarfile.open(archive, mode='w:gz') as tar:
            member = tarfile.TarInfo('product-artwork/../../escape')
            member.size = 1
            tar.addfile(member, io.BytesIO(b'X'))
        manifest = out / 'manifest.json'
        data = json.loads(manifest.read_text())
        data['artworkTarSha256'] = a.digest_file(archive)
        data['artworkBytes'] = 1
        manifest.write_text(json.dumps(data, sort_keys=True))
        with self.assertRaisesRegex(a.Blocked, 'UNSAFE_NAME'):
            a.verify_existing_snapshot(
                out, self.sha, 'b' * 40, artwork_link=self.artwork,
            )

    def test_local_snapshot_receipt_never_claims_full_recovery(self):
        source = (Path(__file__).parent /
                  'operations/elite_stage_artwork_snapshot.py').read_text()
        self.assertIn('STAGE_ARTWORK_LOCAL_SNAPSHOT=PASS', source)
        self.assertIn('WRITER_EXCLUSION=NOT_ATTESTED', source)
        self.assertIn('OFFSITE_RESTORE=NOT_VERIFIED', source)
        self.assertNotIn('STAGE_ARTWORK_BACKUP=PASS', source)
        self.assertNotIn('PRODUCTION=LIVE', source)

    def test_reject_bad_archive_content_and_traversal(self):
        store, art = a.fixed_sources(self.stage, self.sha)
        out = self.backups / 'new'
        a.write_snapshot(store, art, out, self.sha, 'b' * 40)
        with tarfile.open(out / 'artwork.tar.gz', 'r:gz') as t:
            items = [(x, t.extractfile(x).read() if x.isfile() else None) for x in t]
        with tarfile.open(out / 'artwork.tar.gz', 'w:gz') as t:
            for item, data in items:
                if item.isfile():
                    data = b'WRONG' + data
                    item.size = len(data)
                    t.addfile(item, io.BytesIO(data))
                else:
                    t.addfile(item)
        file_stat = (self.artwork / 'official-logo.png').stat()
        expected_row = (
            'file', 'product-artwork/official-logo.png',
            a.hashlib.sha256(b'ARTWORK TEST BYTES').hexdigest(),
            stat.S_IMODE(file_stat.st_mode), file_stat.st_uid, file_stat.st_gid,
            int(file_stat.st_mtime),
        )
        with self.assertRaisesRegex(a.Blocked, 'ARCHIVE_CONTENT_MISMATCH'):
            a.verify_archive(out / 'artwork.tar.gz', [expected_row])
        # Even correct file bytes cannot justify a backup whose permissions,
        # ownership or modification time were changed inside the archive.
        with tarfile.open(out / 'artwork.tar.gz', 'w:gz') as t:
            item = tarfile.TarInfo('product-artwork/official-logo.png')
            item.size = len(b'ARTWORK TEST BYTES')
            item.mode = 0o777
            item.uid, item.gid = file_stat.st_uid, file_stat.st_gid
            item.mtime = int(file_stat.st_mtime)
            t.addfile(item, io.BytesIO(b'ARTWORK TEST BYTES'))
        with self.assertRaisesRegex(a.Blocked, 'ARCHIVE_METADATA_DRIFT'):
            a.verify_archive(out / 'artwork.tar.gz', [expected_row])
        with tarfile.open(out / 'artwork.tar.gz', 'w:gz') as t:
            item = tarfile.TarInfo('product-artwork/../../outside')
            item.size = 1
            t.addfile(item, io.BytesIO(b'x'))
        with self.assertRaisesRegex(a.Blocked, 'ARCHIVE_TRAVERSAL'):
            a.verify_archive(out / 'artwork.tar.gz', [])


if __name__ == '__main__':
    unittest.main()
