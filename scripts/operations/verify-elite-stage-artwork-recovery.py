#!/usr/bin/env python3
"""Stage-only recovery supplement for the one canonical shared artwork link.

Preserve the original backup and its checksum manifest. Independently archive
the artwork target as regular files at its logical upload path, restore into
private scratch and compare every byte. No link is extracted, no service or
release pointer is changed, and no approval is issued. The separate target
must be reconstructed at its canonical location by an authorized restore
operator; this is content recovery, not an atomic cross-database snapshot.
"""
from __future__ import annotations
import argparse
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import re
import shutil
import socket
import stat
import tarfile
import tempfile

HERE = Path(__file__).resolve().parent
STAGE = Path("/home/kmjstage")
SHARED = STAGE / "shared/storage-app-b2e69decab3a"
ARTWORK = STAGE / "shared/product-artwork"
LINK = "storage/app/private/product-artwork"
DIR_FLAGS = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC


def need(ok, reason):
    if not ok:
        raise ValueError(reason)


def load(name, filename):
    spec = importlib.util.spec_from_file_location(name, HERE / filename)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


verify = load("upload_recovery", "verify-elite-local-upload-restore-20261119.py")
stage = load("stage_inventory", "verify-elite-staging-shared-continuity-20261128.py")


def inventory_archive(path, artwork=None):
    entries = {}
    total = 0
    with tarfile.open(path, "r:gz") as archive:
        for item in archive:
            key = "/".join(verify.safe_member_name(item.name))
            need(key not in entries and len(entries) < verify.MAX_ENTRIES, "ARCHIVE_MEMBER_SET")
            need(key == ".env" or key == "storage/app" or key.startswith("storage/app/"),
                 "ARCHIVE_SCOPE")
            need(item.size >= 0 and item.sparse is None, "ARCHIVE_SIZE")
            if artwork is not None and key == LINK:
                need(item.issym() and item.linkname == str(artwork) and item.size == 0,
                     "CANONICAL_ARTWORK_LINK")
                entries[key] = ("link", "canonical-artwork")
                continue
            need(artwork is None or not key.startswith(LINK + "/"), "LINK_DESCENDANT")
            if item.isdir():
                need(key != ".env", "ENV_TYPE")
                entries[key] = ("dir", "")
            elif item.isfile():
                need(key != "storage/app", "APP_TYPE")
                total += item.size
                need(total <= verify.MAX_UNPACKED, "ARCHIVE_CAP")
                entries[key] = ("file", verify.read_tar_member(archive, item, verify.MAX_UNPACKED))
            else:
                raise ValueError("UNREVIEWED_LINK_OR_SPECIAL")
    need(entries.get("storage/app") == ("dir", "") and
         entries.get(".env", ("", ""))[0] == "file", "ARCHIVE_REQUIRED")
    if artwork is not None:
        need(entries.get(LINK) == ("link", "canonical-artwork"), "ARTWORK_LINK_MISSING")
    for key in entries:
        if key in (".env", "storage/app"):
            continue
        need(entries.get(key.rsplit("/", 1)[0]) == ("dir", ""), "ARCHIVE_PARENT")
    return entries, total


def file_hash(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def add_artwork(out, root, initial_bytes, initial_count):
    total = initial_bytes
    count = initial_count

    def visit(fd, relative):
        nonlocal total, count
        before = os.fstat(fd)
        for name in sorted(os.listdir(fd)):
            rel = relative + "/" + name
            verify.safe_member_name(rel)
            count += 1
            need(count <= verify.MAX_ENTRIES, "ARTWORK_ENTRY_CAP")
            s = os.stat(name, dir_fd=fd, follow_symlinks=False)
            need(s.st_dev == before.st_dev, "ARTWORK_CROSS_DEVICE")
            item = tarfile.TarInfo(rel)
            if stat.S_ISDIR(s.st_mode):
                child = os.open(name, DIR_FLAGS, dir_fd=fd)
                try:
                    need(stage.stamp(os.fstat(child)) == stage.stamp(s), "ARTWORK_DIR_DRIFT")
                    item.type, item.mode = tarfile.DIRTYPE, 0o700
                    out.addfile(item)
                    visit(child, rel)
                finally:
                    os.close(child)
            elif stat.S_ISREG(s.st_mode):
                need(s.st_nlink == 1, "ARTWORK_HARDLINK")
                total += s.st_size
                need(total <= verify.MAX_UNPACKED, "ARTWORK_BYTE_CAP")
                child = os.open(name, os.O_RDONLY | os.O_NOFOLLOW |
                                os.O_NONBLOCK | os.O_CLOEXEC, dir_fd=fd)
                with os.fdopen(child, "rb") as stream:
                    need(stage.stamp(os.fstat(stream.fileno())) == stage.stamp(s),
                         "ARTWORK_FILE_DRIFT")
                    item.size, item.mode = s.st_size, 0o600
                    out.addfile(item, stream)
                    need(stage.stamp(os.fstat(stream.fileno())) == stage.stamp(s),
                         "ARTWORK_FILE_DRIFT")
            else:
                raise ValueError("ARTWORK_LINK_OR_SPECIAL")
            need(stage.stamp(os.stat(name, dir_fd=fd, follow_symlinks=False)) == stage.stamp(s),
                 "ARTWORK_ENTRY_DRIFT")
        need(stage.stamp(os.fstat(fd)) == stage.stamp(before), "ARTWORK_TREE_DRIFT")

    need(stage.real_dir(root), "ARTWORK_ROOT")
    fd = os.open(root, DIR_FLAGS)
    try:
        before = stage.stamp(os.fstat(fd))
        item = tarfile.TarInfo(LINK)
        item.type, item.mode = tarfile.DIRTYPE, 0o700
        out.addfile(item)
        visit(fd, LINK)
        need(stage.stamp(root.lstat()) == before, "ARTWORK_ROOT_DRIFT")
    finally:
        os.close(fd)


def supplement(source, destination, shared, artwork, scratch):
    original, size = inventory_archive(source, artwork)
    original_hash = file_hash(source)
    source_tree = stage.inventory(shared, artwork)
    wanted_source = {k.removeprefix("storage/app/"): v for k, v in original.items()
                     if k.startswith("storage/app/")}
    need(source_tree == wanted_source, "STAGING_STORAGE_CHANGED_SINCE_BACKUP")
    art = stage.inventory(artwork, artwork)
    need(all(kind in ("dir", "file") for kind, _ in art.values()), "ARTWORK_UNREVIEWED_LINK")
    fd = os.open(destination, os.O_WRONLY | os.O_CREAT | os.O_EXCL |
                 os.O_NOFOLLOW | os.O_CLOEXEC, 0o600)
    with os.fdopen(fd, "wb") as output:
        with tarfile.open(fileobj=output, mode="w:gz") as out, tarfile.open(source, "r:gz") as src:
            for item in src:
                key = "/".join(verify.safe_member_name(item.name))
                if key == LINK:
                    continue
                # No source metadata or links are used for extraction.
                clean = tarfile.TarInfo(key)
                if item.isdir():
                    clean.type, clean.mode = tarfile.DIRTYPE, 0o700
                    out.addfile(clean)
                else:
                    need(item.isfile() and item.sparse is None, "ARCHIVE_CHANGED")
                    clean.size, clean.mode = item.size, 0o600
                    with src.extractfile(item) as stream:
                        out.addfile(clean, stream)
            add_artwork(out, artwork, size, len(original))
        output.flush()
        os.fsync(output.fileno())
    expected = dict(original)
    expected[LINK] = ("dir", "")
    expected.update({LINK + "/" + k: v for k, v in art.items()})
    actual, _ = inventory_archive(destination)
    need(actual == expected, "NORMALIZED_ARCHIVE_PARITY")
    files, byte_count = verify.verify_inner_and_restore(destination, scratch)
    need(file_hash(source) == original_hash, "ORIGINAL_ARCHIVE_CHANGED")
    need(stage.inventory(shared, artwork) == source_tree and
         stage.inventory(artwork, artwork) == art, "STAGING_TREE_CHANGED")
    return {"uploadsRestored": files, "uploadBytesRestored": byte_count,
            "artworkFilesRestored": sum(v[0] == "file" for v in art.values()),
            "sourceStorageSha256": original_hash,
            "normalizedStorageSha256": file_hash(destination),
            "artworkLogicalPath": LINK, "artworkCanonicalTarget": str(artwork)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--candidate-sha", required=True)
    parser.add_argument("--expected-stage", required=True)
    parser.add_argument("--expected-release", required=True)
    parser.add_argument("--backup-dir", required=True, type=Path)
    args = parser.parse_args()
    output = None
    try:
        need(os.geteuid() == 0 and socket.gethostname().split(".")[0] == "KMJ-elite", "ROOT_ELITE_ONLY")
        need(re.fullmatch(r"[a-f0-9]{40}", args.candidate_sha) and
             re.fullmatch(r"[a-f0-9]{40}", args.expected_stage) and
             args.candidate_sha != args.expected_stage and
             re.fullmatch(r"platform-[a-f0-9]{12}", args.expected_release), "EXACT_RELEASE_IDENTITY")
        old = STAGE / "releases" / args.expected_stage / "apps/platform"
        new = STAGE / "releases" / args.candidate_sha / "apps/platform"
        live = Path("/home/kmjprod/releases") / args.expected_release

        def check_scope():
            need(stage.exact_link(STAGE / "htdocs/staging.kmjtechno.com", old) and
                 stage.exact_link(Path("/home/kmjprod/current"), live), "POINTER_DRIFT")
            need(stage.real_dir(SHARED) and stage.real_dir(ARTWORK), "STAGING_SHARED_ROOT")
            for parent in (STAGE, STAGE / "shared"):
                s = parent.lstat()
                need(stat.S_ISDIR(s.st_mode) and s.st_uid == 0 and not s.st_mode & 0o022,
                     "STAGING_SHARED_PARENT")
            for app in (old, new):
                p = app / "storage/app"
                need(stage.real_dir(app) and stage.real_dir(p) and os.path.samefile(p, SHARED),
                     "STAGING_STORAGE_IDENTITY")

        check_scope()
        d = args.backup_dir
        need(d.parent == Path("/root") and d.name.startswith("kmj-stage-recovery-") and
             stage.real_dir(d), "BACKUP_ROOT")
        st = d.lstat()
        need(st.st_uid == 0 and not st.st_mode & 0o077, "BACKUP_ROOT_PERMISSIONS")
        raw = verify.read_protected(d / "SHA256SUMS", 4096, 0).decode("ascii").splitlines()
        hashes = {}
        for line in raw:
            match = re.fullmatch(r"([a-f0-9]{64})  (database\.dump|storage\.tar\.gz)", line)
            need(match and match[2] not in hashes, "BACKUP_MANIFEST")
            hashes[match[2]] = match[1]
        need(set(hashes) == {"database.dump", "storage.tar.gz"}, "BACKUP_MANIFEST_SET")
        for name, digest in hashes.items():
            f = d / name
            s = f.lstat()
            need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and
                 not s.st_mode & 0o077 and 0 < s.st_size <= verify.MAX_ARCHIVE and
                 file_hash(f) == digest, "BACKUP_HASH")
        original, _ = inventory_archive(d / "storage.tar.gz", ARTWORK)
        env = new / ".env"
        s = env.lstat()
        need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1 and
             not s.st_mode & 0o027 and file_hash(env) == original[".env"][1], "STAGE_ENV_DRIFT")
        output = Path(tempfile.mkdtemp(prefix="artwork-recovery-", dir=d))
        with tempfile.TemporaryDirectory(prefix="restore-", dir=output) as temp:
            result = supplement(d / "storage.tar.gz", output / "storage-with-artwork.tar.gz",
                                SHARED, ARTWORK, Path(temp))
        check_scope()
        need(result["sourceStorageSha256"] == hashes["storage.tar.gz"] and
             file_hash(d / "database.dump") == hashes["database.dump"], "BACKUP_DRIFT")
        result.update({"schema": "kmj.stage.artwork-content-restore.v1",
                       "candidateSha": args.candidate_sha, "expectedStageSha": args.expected_stage,
                       "expectedCurrentRelease": args.expected_release,
                       "databaseArchiveSha256": hashes["database.dump"],
                       "atomicDatabaseStorageSnapshot": False, "approvalGranted": False})
        with (output / "receipt.json").open("x") as stream:
            json.dump(result, stream, sort_keys=True)
            stream.write("\n")
            stream.flush()
            os.fsync(stream.fileno())
        print("STAGING_UPLOAD_FILES_RESTORED=" + str(result["uploadsRestored"]))
        print("STAGING_ARTWORK_FILES_RESTORED=" + str(result["artworkFilesRestored"]))
        print("STAGING_ARTWORK_CONTENT_RESTORE=PASS")
        print("STAGING_RECOVERY_SUPPLEMENT=" + str(output))
        print("PRODUCTION_POINTER=UNCHANGED APPROVAL_MUTATION=NONE")
        return 0
    except (OSError, ValueError, verify.Blocked, tarfile.TarError):
        if output is not None:
            shutil.rmtree(output)
        print("STAGING_ARTWORK_CONTENT_RESTORE=BLOCKED")
        print("APPROVAL_MUTATION=NONE")
        return 2


if __name__ == "__main__":
    os.umask(0o077)
    raise SystemExit(main())
