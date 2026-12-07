#!/usr/bin/env python3
"""Owner-only, staging-only source proposal for lossless artwork backup.

Create two separate no-follow archives: staging storage/app (preserving its
canonical product-artwork symlink as a link) and the actual shared artwork
files. Verify both members and bytes before issuing a private manifest.

This does NOT establish a production release, offsite copy, independent restore,
writer quiescence or approval. No staging/live links, DB or services are changed.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import tarfile

STAGE = Path('/home/kmjstage')
BACKUP_ROOT = Path('/var/backups/kmj-platform/staging-artwork-snapshots')
HEX40 = re.compile(r'[a-f0-9]{40}\Z')
MAX_ENTRIES = 100_000
MAX_BYTES = 64 * 1024**3
D = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
F = os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK


class Blocked(Exception):
    pass


def need(ok, reason):
    if not ok:
        raise Blocked(reason)


def identity(s):
    return (s.st_dev, s.st_ino, s.st_mode, s.st_uid, s.st_gid,
            s.st_nlink, s.st_size, s.st_mtime_ns, s.st_ctime_ns)


def real_dir(path):
    return path.is_dir() and not path.is_symlink() and path.resolve(strict=True) == path


def fixed_sources(stage, expected_stage_sha):
    need(HEX40.fullmatch(expected_stage_sha) is not None, 'STAGE_SHA_INVALID')
    expected = stage / 'releases' / expected_stage_sha / 'apps/platform'
    active = stage / 'htdocs/staging.kmjtechno.com'
    need(active.is_symlink() and active.resolve(strict=True) == expected and
         real_dir(expected), 'STAGING_POINTER_DRIFT')
    link = expected / 'storage/app'
    need(link.is_symlink(), 'STORAGE_LINK_ABSENT')
    storage = link.resolve(strict=True)
    shared = stage / 'shared'
    need(real_dir(shared) and real_dir(storage) and
         storage.parent == shared, 'STORAGE_OUTSIDE_SHARED')
    artwork = shared / 'product-artwork'
    need(real_dir(artwork), 'ARTWORK_ROOT_UNSAFE')
    canonical = storage / 'private/product-artwork'
    need(canonical.is_symlink() and os.readlink(canonical) == str(artwork) and
         canonical.resolve(strict=True) == artwork, 'ARTWORK_LINK_NONCANONICAL')
    return storage, artwork


def _name_ok(name):
    need(name not in ('', '.', '..') and '/' not in name and '\\' not in name and
         len(name.encode('utf-8', errors='strict')) <= 255 and
         all(ord(c) >= 32 and ord(c) != 127 for c in name), 'UNSAFE_NAME')


class Reader:
    def __init__(self, fd):
        self.fd = fd
        self.hash = hashlib.sha256()
        self.count = 0

    def read(self, size):
        chunk = os.read(self.fd, size)
        self.hash.update(chunk)
        self.count += len(chunk)
        return chunk


def archive_tree(root, tar, prefix, *, artwork_link=None):
    """No traversal through links; hash each file from the opened inode.

    Names/content hashes are returned ONLY to a private manifest, not stdout.
    """
    need(real_dir(root), 'TREE_ROOT_UNSAFE')
    rows = []
    total_bytes = 0
    root_fd = os.open(root, D)
    try:
        device = os.fstat(root_fd).st_dev

        def walk(dirfd, rel):
            nonlocal total_bytes
            before = os.fstat(dirfd)
            need(before.st_dev == device and stat.S_ISDIR(before.st_mode), 'DIRECTORY_UNSAFE')
            for name in sorted(os.listdir(dirfd)):
                _name_ok(name)
                short = f'{rel}/{name}' if rel else name
                entry = f'{prefix}/{short}'
                need(len(rows) < MAX_ENTRIES and short.count('/') < 32, 'ENTRY_LIMIT')
                st = os.stat(name, dir_fd=dirfd, follow_symlinks=False)
                need(st.st_dev == device, 'CROSS_DEVICE')
                item = tarfile.TarInfo(entry)
                item.uid, item.gid = st.st_uid, st.st_gid
                item.mode, item.mtime = stat.S_IMODE(st.st_mode), int(st.st_mtime)
                if stat.S_ISDIR(st.st_mode):
                    item.type = tarfile.DIRTYPE
                    tar.addfile(item)
                    rows.append(('dir', entry, '', item.mode, item.uid, item.gid, item.mtime))
                    child = os.open(name, D, dir_fd=dirfd)
                    try:
                        need(identity(os.fstat(child)) == identity(st), 'DIRECTORY_CHANGED')
                        walk(child, short)
                    finally:
                        os.close(child)
                elif stat.S_ISREG(st.st_mode):
                    need(st.st_nlink == 1, 'HARDLINK_REJECTED')
                    total_bytes += st.st_size
                    need(total_bytes <= MAX_BYTES, 'BYTE_LIMIT')
                    fd = os.open(name, F, dir_fd=dirfd)
                    try:
                        need(identity(os.fstat(fd)) == identity(st), 'FILE_CHANGED')
                        item.type, item.size = tarfile.REGTYPE, st.st_size
                        reader = Reader(fd)
                        tar.addfile(item, reader)
                        need(reader.count == st.st_size and
                             identity(os.fstat(fd)) == identity(st), 'FILE_CHANGED')
                        rows.append(('file', entry, reader.hash.hexdigest(), item.mode, item.uid, item.gid, item.mtime))
                    finally:
                        os.close(fd)
                elif stat.S_ISLNK(st.st_mode):
                    need(artwork_link is not None and short == 'private/product-artwork' and
                         os.readlink(name, dir_fd=dirfd) == str(artwork_link) and
                         real_dir(artwork_link), 'UNEXPECTED_SYMLINK')
                    item.type, item.linkname = tarfile.SYMTYPE, str(artwork_link)
                    tar.addfile(item)
                    rows.append(('link', entry, 'canonical-artwork', item.mode, item.uid, item.gid, item.mtime))
                else:
                    raise Blocked('SPECIAL_NODE_REJECTED')
                need(identity(os.stat(name, dir_fd=dirfd, follow_symlinks=False)) ==
                     identity(st), 'ENTRY_CHANGED')
            need(identity(os.fstat(dirfd)) == identity(before), 'DIRECTORY_CHANGED')

        root_before = os.fstat(root_fd)
        walk(root_fd, '')
        need(identity(os.fstat(root_fd)) == identity(root_before) and
             identity(os.stat(root, follow_symlinks=False)) == identity(root_before),
             'ROOT_CHANGED_DURING_SNAPSHOT')
    finally:
        os.close(root_fd)
    return rows, total_bytes


def verify_archive(path, rows, *, artwork_link=None):
    """Read members without extraction; fail on any traversal, link or SHA drift."""
    # Preserve and check metadata as well as file bytes. A forged archive with
    # unchanged hashes but new ownership, mode or mtime is not an exact backup.
    expected = {}
    for row in rows:
        need(len(row) == 7, 'SOURCE_RECORD_INVALID')
        kind, name, digest, mode, uid, gid, mtime = row
        need(name not in expected, 'DUPLICATE_SOURCE_NAME')
        expected[name] = (kind, digest, mode, uid, gid, mtime)
    seen = set()
    total = 0
    with tarfile.open(path, mode='r:gz') as tar:
        for item in tar:
            name = item.name.rstrip('/')
            parts = name.split('/')
            need(parts and all(p not in ('', '.', '..') and '\\' not in p
                               for p in parts), 'ARCHIVE_TRAVERSAL')
            need(name in expected and name not in seen and
                 len(seen) < MAX_ENTRIES, 'ARCHIVE_UNEXPECTED_MEMBER')
            seen.add(name)
            kind, digest, mode, uid, gid, mtime = expected[name]
            need((item.mode, item.uid, item.gid, item.mtime) ==
                 (mode, uid, gid, mtime), 'ARCHIVE_METADATA_DRIFT')
            if kind == 'dir':
                need(item.isdir() and item.size == 0, 'ARCHIVE_TYPE_DRIFT')
            elif kind == 'link':
                need(item.issym() and artwork_link is not None and
                     item.linkname == str(artwork_link), 'ARCHIVE_LINK_DRIFT')
            else:
                need(item.isfile() and item.sparse is None and item.size >= 0,
                     'ARCHIVE_TYPE_DRIFT')
                total += item.size
                need(total <= MAX_BYTES, 'ARCHIVE_BYTE_LIMIT')
                h = hashlib.sha256()
                src = tar.extractfile(item)
                need(src is not None, 'ARCHIVE_UNREADABLE')
                count = 0
                with src:
                    while block := src.read(1024 * 1024):
                        count += len(block)
                        need(count <= item.size, 'ARCHIVE_FILE_OVERRUN')
                        h.update(block)
                need(count == item.size and h.hexdigest() == digest,
                     'ARCHIVE_CONTENT_MISMATCH')
    need(seen == set(expected), 'ARCHIVE_MISSING_MEMBER')


def digest_file(path):
    h = hashlib.sha256()
    fd = os.open(path, F)
    try:
        before = os.fstat(fd)
        need(stat.S_ISREG(before.st_mode) and before.st_nlink == 1, 'OUTPUT_UNSAFE')
        while block := os.read(fd, 1024 * 1024):
            h.update(block)
        need(identity(os.fstat(fd)) == identity(before), 'OUTPUT_CHANGED')
    finally:
        os.close(fd)
    return h.hexdigest()


def unique_manifest_pairs(pairs):
    result = {}
    for key, value in pairs:
        need(key not in result, 'MANIFEST_DUPLICATE_KEY')
        result[key] = value
    return result


def read_private_manifest(path):
    before = os.lstat(path)
    need(stat.S_ISREG(before.st_mode) and before.st_uid == os.geteuid() and
         before.st_nlink == 1 and not before.st_mode & 0o077 and
         0 < before.st_size < 4096, 'MANIFEST_FILE_UNSAFE')
    fd = os.open(path, F)
    try:
        need(identity(os.fstat(fd)) == identity(before), 'MANIFEST_INODE_CHANGED')
        content = os.read(fd, 4096)
        need(len(content) == before.st_size and
             identity(os.fstat(fd)) == identity(before) and
             identity(os.lstat(path)) == identity(before), 'MANIFEST_CHANGED')
        return json.loads(content.decode('ascii'), object_pairs_hook=unique_manifest_pairs)
    finally:
        os.close(fd)


def scan_existing_archive(path, prefix, *, artwork_link=None):
    """Check stored tar is structurally usable, without extracting any member.

    A correct SHA alone is not an extraction/recovery proof. This bounded
    scan checks names, directory ancestry, file bytes and link identity.
    """
    kinds = {}
    files = 0
    size = 0
    links = 0
    with tarfile.open(path, mode='r:gz') as tar:
        for item in tar:
            name = item.name.rstrip('/')
            need(name.startswith(prefix + '/') and
                 len(kinds) < MAX_ENTRIES, 'ARCHIVE_PREFIX_OR_ENTRY_LIMIT')
            relative = name[len(prefix) + 1:]
            parts = relative.split('/')
            need(0 < len(parts) <= 32, 'ARCHIVE_DEPTH_INVALID')
            for part in parts:
                _name_ok(part)
            need(name not in kinds, 'ARCHIVE_DUPLICATE_MEMBER')
            if len(parts) > 1:
                parent = prefix + '/' + '/'.join(parts[:-1])
                need(kinds.get(parent) == 'dir', 'ARCHIVE_PARENT_INVALID')
            if item.isdir():
                need(item.size == 0, 'ARCHIVE_DIRECTORY_SIZE')
                kinds[name] = 'dir'
            elif item.isfile():
                need(item.sparse is None and 0 <= item.size <= MAX_BYTES,
                     'ARCHIVE_UNSUPPORTED_FILE')
                size += item.size
                files += 1
                need(size <= MAX_BYTES and files <= MAX_ENTRIES,
                     'ARCHIVE_CONTENT_LIMIT')
                src = tar.extractfile(item)
                need(src is not None, 'ARCHIVE_UNREADABLE')
                read_bytes = 0
                with src:
                    while data := src.read(1024 * 1024):
                        read_bytes += len(data)
                        need(read_bytes <= item.size, 'ARCHIVE_FILE_OVERRUN')
                need(read_bytes == item.size, 'ARCHIVE_FILE_SHORT')
                kinds[name] = 'file'
            elif item.issym():
                need(artwork_link is not None and
                     name == prefix + '/private/product-artwork' and
                     item.linkname == str(artwork_link) and item.size == 0,
                     'ARCHIVE_UNEXPECTED_LINK')
                links += 1
                kinds[name] = 'link'
            else:
                raise Blocked('ARCHIVE_UNSUPPORTED_TYPE')
    need(links == (1 if artwork_link is not None else 0),
         'ARCHIVE_CANONICAL_LINK_MISSING')
    return files, size


def verify_existing_snapshot(output, stage_sha, candidate_sha, *, artwork_link=None):
    """Rehash one exact private snapshot for restart/readback, never restore.

    This verifies archived bytes against the original root-only manifest.
    It is NOT live-source parity, quiescence, offsite or owner approval.
    """
    need(real_dir(output.parent) and output.parent.lstat().st_uid == os.geteuid() and
         not stat.S_IMODE(output.parent.lstat().st_mode) & 0o077,
         'BACKUP_PARENT_UNSAFE')
    need(real_dir(output) and output.lstat().st_uid == os.geteuid() and
         not stat.S_IMODE(output.lstat().st_mode) & 0o077,
         'SNAPSHOT_DIRECTORY_UNSAFE')
    need(set(os.listdir(output)) == {'manifest.json', 'storage.tar.gz',
                                    'artwork.tar.gz'}, 'SNAPSHOT_UNEXPECTED_ENTRY')
    report = read_private_manifest(output / 'manifest.json')
    need(type(report) is dict and set(report) == {
        'schema', 'stageSha', 'candidateSha', 'storageFiles', 'artworkFiles',
        'storageBytes', 'artworkBytes', 'storageTarSha256', 'artworkTarSha256',
        'offsiteRestoreVerified', 'productionApproval',
    }, 'SNAPSHOT_MANIFEST_SCHEMA')
    need(report['schema'] == 'kmj.stage.artwork-snapshot.v1' and
         report['stageSha'] == stage_sha and report['candidateSha'] == candidate_sha and
         report['offsiteRestoreVerified'] is False and
         report['productionApproval'] is False, 'SNAPSHOT_IDENTITY_MISMATCH')
    for key in ('storageFiles', 'artworkFiles', 'storageBytes', 'artworkBytes'):
        limit = MAX_ENTRIES if key.endswith('Files') else MAX_BYTES
        need(type(report[key]) is int and 0 <= report[key] <= limit,
             'SNAPSHOT_COUNTER_INVALID')
    for filename, digest_key in (
        ('storage.tar.gz', 'storageTarSha256'),
        ('artwork.tar.gz', 'artworkTarSha256'),
    ):
        want = report[digest_key]
        need(isinstance(want, str) and re.fullmatch(r'[a-f0-9]{64}', want),
             'SNAPSHOT_SHA_INVALID')
        archive = output / filename
        st = os.lstat(archive)
        need(stat.S_ISREG(st.st_mode) and st.st_uid == os.geteuid() and
             st.st_nlink == 1 and not st.st_mode & 0o077 and
             0 < st.st_size <= MAX_BYTES,
             'SNAPSHOT_ARCHIVE_UNSAFE')
        need(digest_file(archive) == want, 'SNAPSHOT_ARCHIVE_DIGEST_MISMATCH')
        prefix = 'storage/app' if filename == 'storage.tar.gz' else 'product-artwork'
        link = artwork_link if filename == 'storage.tar.gz' else None
        actual_files, actual_bytes = scan_existing_archive(
            archive, prefix, artwork_link=link,
        )
        count_key = 'storageFiles' if filename == 'storage.tar.gz' else 'artworkFiles'
        bytes_key = 'storageBytes' if filename == 'storage.tar.gz' else 'artworkBytes'
        need(actual_files == report[count_key] and
             actual_bytes == report[bytes_key], 'SNAPSHOT_COUNTER_MISMATCH')
        need(digest_file(archive) == want, 'SNAPSHOT_ARCHIVE_CHANGED')
    return report


def write_snapshot(storage, artwork, output, stage_sha, candidate_sha):
    """New private directory only. Existing names are never overwritten."""
    need(real_dir(output.parent) and output.parent.lstat().st_uid == os.geteuid()
         and not stat.S_IMODE(output.parent.lstat().st_mode) & 0o077,
         'BACKUP_PARENT_UNSAFE')
    need(not output.exists() and not output.is_symlink(), 'SNAPSHOT_ALREADY_EXISTS')
    output.mkdir(mode=0o700)
    try:
        def new_private_archive(filename, build):
            flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW | os.O_CLOEXEC
            fd = os.open(output / filename, flags, 0o600)
            with os.fdopen(fd, 'wb') as sink:
                with tarfile.open(fileobj=sink, mode='w:gz', format=tarfile.PAX_FORMAT) as tar:
                    result = build(tar)
                sink.flush()
                os.fsync(sink.fileno())
            return result

        storage_rows, storage_bytes = new_private_archive(
            'storage.tar.gz', lambda t: archive_tree(storage, t, 'storage/app', artwork_link=artwork))
        artwork_rows, artwork_bytes = new_private_archive(
            'artwork.tar.gz', lambda t: archive_tree(artwork, t, 'product-artwork'))
        need(any(row[:3] == ('link', 'storage/app/private/product-artwork',
                             'canonical-artwork') for row in storage_rows),
             'CANONICAL_LINK_MISSING')
        verify_archive(output / 'storage.tar.gz', storage_rows, artwork_link=artwork)
        verify_archive(output / 'artwork.tar.gz', artwork_rows)
        report = {
            'schema': 'kmj.stage.artwork-snapshot.v1', 'stageSha': stage_sha,
            'candidateSha': candidate_sha,
            'storageFiles': sum(r[0] == 'file' for r in storage_rows),
            'artworkFiles': sum(r[0] == 'file' for r in artwork_rows),
            'storageBytes': storage_bytes, 'artworkBytes': artwork_bytes,
            'storageTarSha256': digest_file(output / 'storage.tar.gz'),
            'artworkTarSha256': digest_file(output / 'artwork.tar.gz'),
            'offsiteRestoreVerified': False, 'productionApproval': False,
        }
        flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW | os.O_CLOEXEC
        fd = os.open(output / 'manifest.json', flags, 0o600)
        with os.fdopen(fd, 'w', encoding='ascii') as f:
            json.dump(report, f, sort_keys=True, separators=(',', ':'))
            f.write('\n')
            f.flush()
            os.fsync(f.fileno())
        dirfd = os.open(output, D)
        try:
            os.fsync(dirfd)
        finally:
            os.close(dirfd)
        return report
    except BaseException:
        # Keep failed root-private evidence for investigation; never overwrite or
        # remove a directory that another actor may already be inspecting.
        raise


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--expected-stage-sha', required=True)
    parser.add_argument('--candidate-sha', required=True)
    actions = parser.add_mutually_exclusive_group()
    actions.add_argument('--backup', action='store_true')
    actions.add_argument('--verify-existing', action='store_true')
    args = parser.parse_args(argv)
    try:
        need(os.geteuid() == 0 and socket.gethostname().split('.')[0] == 'KMJ-elite',
             'ROOT_ELITE_REQUIRED')
        need(HEX40.fullmatch(args.candidate_sha) is not None and
             args.candidate_sha != args.expected_stage_sha, 'CANDIDATE_INVALID')
        os.umask(0o077)
        storage, artwork = fixed_sources(STAGE, args.expected_stage_sha)
        if args.verify_existing:
            # Only the original root-owned, immutable archive set is read;
            # do not call this a source parity check or production authorization.
            verify_existing_snapshot(BACKUP_ROOT / args.candidate_sha,
                                     args.expected_stage_sha, args.candidate_sha,
                                     artwork_link=artwork)
            print('STAGE_ARTWORK_EXISTING_SNAPSHOT=SHA256_AND_TAR_VERIFIED')
            print('WRITER_EXCLUSION=NOT_ATTESTED OFFSITE_RESTORE=NOT_VERIFIED PRODUCTION=UNCHANGED')
            return 0
        if not args.backup:
            print('STAGE_ARTWORK_PREFLIGHT=PASS BACKUP=NOT_ATTEMPTED')
            return 0
        # The backup destination is installed by a separate reviewed root step.
        # Never create a new unapproved top-level backup path implicitly.
        report = write_snapshot(storage, artwork, BACKUP_ROOT / args.candidate_sha,
                                args.expected_stage_sha, args.candidate_sha)
        need(fixed_sources(STAGE, args.expected_stage_sha) == (storage, artwork),
             'STAGING_CHANGED_DURING_BACKUP')
        print('STAGE_ARTWORK_LOCAL_SNAPSHOT=PASS')
        print('STAGE_ARTWORK_FILE_COUNT=' + str(report['artworkFiles']))
        print('STAGE_STORAGE_FILE_COUNT=' + str(report['storageFiles']))
        print('WRITER_EXCLUSION=NOT_ATTESTED OFFSITE_RESTORE=NOT_VERIFIED PRODUCTION=UNCHANGED')
        return 0
    except (OSError, ValueError, UnicodeError, Blocked, tarfile.TarError) as exc:
        reason = str(exc)
        if not re.fullmatch(r'[A-Z0-9_]+', reason):
            reason = 'VALIDATION_FAILED'
        print('STAGE_ARTWORK_LOCAL_SNAPSHOT=BLOCKED_' + reason)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
