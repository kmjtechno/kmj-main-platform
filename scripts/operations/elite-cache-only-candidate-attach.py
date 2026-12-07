#!/usr/bin/env python3
"""Stage a cache-only production candidate on existing persistent storage.

Never freeze or write shared storage. Park the complete disposable scaffold
in a root-private directory using an atomic cross-directory exchange. Refuse
any non-cache data, untracked placeholder, existing V6 snapshot or journal.
This is a distinct preparation path, not a V6 transaction or a release approval.
An interrupted or ambiguous operation is preserved for explicit review.
"""
from __future__ import annotations
import argparse
import ctypes
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import socket
import stat
import subprocess

ROOT = Path("/home/kmjprod")
SHARED = ROOT / "shared/storage"
SCANNER = Path("/usr/local/libexec/kmj-codebridge/main-platform-storage-switch-v6.py")
ATTESTOR = Path("/usr/local/libexec/kmj-codebridge/main-platform-storage-snapshot-attest.py")
SCANNER_HASH = "f4d01f6e3b40c9ad774c8ada5129b241cee93dac782ce75bb0e229b26bbc95ba"
ATTESTOR_HASH = "72fe5702c59599bd1b28b88dad808dda5d6be97b61f0db06dc3a7295258a51b6"
STATE = Path("/var/lib/kmj-main-platform-storage-switch")
LOCK = Path("/run/lock/kmj-main-platform-production-release.lock")
APPROVAL = Path("/etc/kmj-codebridge/main-platform-production-release.json")
STAGE_APPROVAL = Path("/etc/kmj-codebridge/main-platform-staging-approval.json")
SHA_RE = re.compile(r"[0-9a-f]{40}\Z")
RELEASE_RE = re.compile(r"platform-[0-9a-f]{12}\Z")
DIR = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
ENV = {"PATH": "/usr/bin:/usr/sbin:/bin:/sbin", "HOME": "/home/kmjprod",
       "LC_ALL": "C", "GIT_CONFIG_NOSYSTEM": "1", "GIT_CONFIG_GLOBAL": "/dev/null",
       "GIT_OPTIONAL_LOCKS": "0", "GIT_TERMINAL_PROMPT": "0"}


def require(value, reason):
    if not value:
        raise ValueError(reason)


def load_pinned(path, expected):
    require(path.resolve(strict=True) == path, "HELPER_PATH")
    for parent in path.parents:
        s = parent.lstat()
        require(stat.S_ISDIR(s.st_mode) and s.st_uid == 0 and not s.st_mode & 0o022, "HELPER_PARENT")
    s = path.lstat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
            and not s.st_mode & 0o022 and 0 < s.st_size <= 1048576, "HELPER_METADATA")
    raw = path.read_bytes()
    require(hashlib.sha256(raw).hexdigest() == expected, "HELPER_PIN")
    return runpy.run_path(str(path))


def protected_json(path):
    for parent in path.parents:
        s = parent.lstat()
        require(stat.S_ISDIR(s.st_mode) and s.st_uid == 0 and not s.st_mode & 0o022, "APPROVAL_PARENT")
    try:
        s = path.lstat()
    except FileNotFoundError:
        return None
    require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
            and not s.st_mode & 0o077 and 0 < s.st_size <= 4096, "APPROVAL_METADATA")
    return json.loads(path.read_bytes())


def git(release, *args):
    return subprocess.run(["/usr/sbin/runuser", "-u", "kmjprod", "--",
                           "/usr/bin/git", "--no-optional-locks", "-c", "core.fsmonitor=false",
                           "-c", "core.untrackedCache=false", "-C", str(release), *args],
                          env=ENV, cwd="/", capture_output=True, check=True, timeout=60).stdout


def reject_candidate_mounts(storage, mountinfo=None):
    if mountinfo is None:
        mountinfo = Path("/proc/self/mountinfo").read_text()
    for line in mountinfo.splitlines():
        fields = line.split()
        require(len(fields) >= 10 and "-" in fields, "MOUNTINFO_FORMAT")
        raw = fields[4]
        mount = Path(re.sub(r"\\([0-7]{3})", lambda m: chr(int(m[1], 8)), raw))
        require(mount != storage and storage not in mount.parents, "CANDIDATE_STORAGE_MOUNT")


def scope(sha, expected, release, app, stage, attest):
    live = ROOT / "releases" / expected
    require((ROOT / "current").is_symlink() and (ROOT / "current").resolve(strict=True) == live,
            "PRODUCTION_DRIFT")
    require((live / "apps/platform/storage").is_symlink() and
            (live / "apps/platform/storage").resolve(strict=True) == SHARED, "LIVE_SHARED_DRIFT")
    require(SHARED.is_dir() and SHARED.resolve(strict=True) == SHARED and not SHARED.is_symlink(),
            "SHARED_PATH")
    require(app.resolve(strict=True) == app and release.resolve(strict=True) == release, "CANDIDATE_PATH")
    require(stage.is_symlink() and stage.resolve(strict=True) ==
            Path("/home/kmjstage/releases") / sha / "apps/platform", "STAGE_DRIFT")
    a = protected_json(STAGE_APPROVAL)
    require(isinstance(a, dict) and a.get("approvedSha") == sha and
            a.get("expectedProductionRelease") == expected and
            all(a.get(k) is True for k in ("backupVerified", "rollbackVerified", "storageVerified",
                                            "zeroAdditionalCostVerified")), "STAGE_APPROVAL")
    p = protected_json(APPROVAL)
    require(p is None or (isinstance(p, dict) and p.get("approvedSha") != sha), "PRODUCTION_APPROVAL_PRESENT")
    require(not os.path.lexists(app / ".env"), "CANDIDATE_ALREADY_MATERIALIZED")
    require(not any(x.name.startswith(("storage.pre-shared-", "storage.shared-link-", ".kmj-storage-link-"))
                    for x in app.iterdir()), "EXISTING_STORAGE_TRANSACTION")
    key = hashlib.sha256(str(app).encode()).hexdigest()[:12]
    require(not os.path.lexists(STATE / (key + ".journal")), "V6_JOURNAL_PRESENT")
    attest["git_identity"](str(release), sha)
    require(not attest["git_read"](str(release), "status", "--porcelain=v1", "-z",
                "--untracked-files=all", "--", ".", ":(literal,exclude)apps/platform/storage",
                text=False), "CANDIDATE_OTHER_SOURCE_DRIFT")


def strict_inventory(fd, scanner, tracked, shared=None):
    """Read every entry, including ones skipped by the V6 scanner."""
    files, dirs = {}, {}
    def walk(parent, prefix):
        before = os.fstat(parent)
        for name in sorted(os.listdir(parent)):
            rel = prefix + name
            s = os.stat(name, dir_fd=parent, follow_symlinks=False)
            require(s.st_dev == before.st_dev, "CROSS_DEVICE_ENTRY")
            require(len(files) + len(dirs) < 20000, "ENTRY_LIMIT")
            if stat.S_ISDIR(s.st_mode):
                child = os.open(name, DIR, dir_fd=parent)
                try:
                    require(os.fstat(child).st_ino == s.st_ino, "DIRECTORY_DRIFT")
                    dirs[rel] = (stat.S_IMODE(s.st_mode), s.st_uid, s.st_gid)
                    if shared is not None and scanner["klass"](rel + "/") != "regenerable":
                        target = shared / rel
                        require(target.is_dir() and target.resolve(strict=True) == target, "SHARED_DIRECTORY_MISSING")
                    walk(child, rel + "/")
                finally:
                    os.close(child)
            elif stat.S_ISREG(s.st_mode):
                require(s.st_nlink == 1 and s.st_size <= 128 * 1024 * 1024, "UNSAFE_FILE")
                require((name == ".gitignore" and rel in tracked) or
                        (not name.startswith(".kmj-tmp-") and scanner["klass"](rel) == "regenerable"),
                        "NON_DISPOSABLE_FILE")
                child = os.open(name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC,
                                dir_fd=parent)
                with os.fdopen(child, "rb") as stream:
                    require(os.fstat(stream.fileno()).st_ino == s.st_ino, "FILE_DRIFT")
                    digest = hashlib.file_digest(stream, "sha256").hexdigest()
                    a = os.fstat(stream.fileno())
                    require((a.st_size, a.st_mtime_ns, a.st_ctime_ns) ==
                            (s.st_size, s.st_mtime_ns, s.st_ctime_ns), "FILE_DRIFT")
                if name == ".gitignore":
                    require(tracked.get(rel) == digest, "PLACEHOLDER_DRIFT")
                files[rel] = (digest, s.st_size, stat.S_IMODE(s.st_mode), s.st_uid, s.st_gid)
            else:
                raise ValueError("LINK_OR_SPECIAL_ENTRY")
        a = os.fstat(parent)
        require((a.st_ino, a.st_mtime_ns, a.st_ctime_ns) ==
                (before.st_ino, before.st_mtime_ns, before.st_ctime_ns), "DIRECTORY_DRIFT")
    walk(fd, "")
    return files, dirs


def exchange(a, name_a, b, name_b):
    fn = ctypes.CDLL(None, use_errno=True).renameat2
    fn.argtypes = [ctypes.c_int, ctypes.c_char_p, ctypes.c_int, ctypes.c_char_p, ctypes.c_uint]
    fn.restype = ctypes.c_int
    if fn(a, os.fsencode(name_a), b, os.fsencode(name_b), 2):
        raise OSError(ctypes.get_errno(), "atomic exchange failed")


def witness(directory, phase, data):
    p = directory / (phase + ".json")
    fd = os.open(p, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, "w") as stream:
        json.dump({"phase": phase, **data}, stream, sort_keys=True)
        stream.write("\n")
        stream.flush()
        os.fsync(stream.fileno())
    fd = os.open(directory, DIR)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def run(sha, expected, apply, confirm):
    require(os.geteuid() == 0 and socket.gethostname().split(".")[0] == "KMJ-elite", "ELITE_ROOT_ONLY")
    require(SHA_RE.fullmatch(sha) and RELEASE_RE.fullmatch(expected)
            and expected != "platform-" + sha[:12], "EXACT_RELEASE")
    if apply:
        require(confirm == "OWNER_ATTACH_CACHE_ONLY_CANDIDATE", "OWNER_CONFIRMATION")
    release = ROOT / "releases" / ("platform-" + sha[:12])
    app = release / "apps/platform"
    stage = Path("/home/kmjstage/htdocs/staging.kmjtechno.com")
    scanner, attest = load_pinned(SCANNER, SCANNER_HASH), load_pinned(ATTESTOR, ATTESTOR_HASH)
    lock = os.open(LOCK, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK)
    appfd = oldfd = parkedfd = None
    frozen = exchanged = False
    try:
        s = os.fstat(lock)
        require(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
                and stat.S_IMODE(s.st_mode) == 0o600, "RELEASE_LOCK")
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        require(os.path.samestat(s, LOCK.lstat()), "RELEASE_LOCK_DRIFT")
        scope(sha, expected, release, app, stage, attest)
        require(not git(release, "status", "--porcelain=v1", "-z", "--untracked-files=no",
                        "--", "apps/platform/storage"), "TRACKED_STORAGE_DRIFT")
        tracked = {}
        for name in git(release, "ls-files", "-z", "--", "apps/platform/storage").split(b"\0"):
            if name:
                path = os.fsdecode(name)
                require(path.startswith("apps/platform/storage/") and Path(path).name == ".gitignore",
                        "NON_PLACEHOLDER_TRACKED_STORAGE")
                tracked[path.removeprefix("apps/platform/storage/")] = hashlib.sha256(
                    git(release, "show", "HEAD:" + path)).hexdigest()
        appfd = os.open(app, DIR)
        fcntl.flock(appfd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        oldfd = os.open("storage", DIR, dir_fd=appfd)
        shared_id = SHARED.stat()
        top = os.fstat(oldfd)
        require(not os.path.samestat(top, shared_id) and top.st_dev == shared_id.st_dev and
                (stat.S_IMODE(top.st_mode), top.st_uid, top.st_gid) ==
                (stat.S_IMODE(shared_id.st_mode), shared_id.st_uid, shared_id.st_gid),
                "SHARED_METADATA")
        reject_candidate_mounts(app / "storage")
        files, dirs = strict_inventory(oldfd, scanner, tracked, SHARED)
        scanned = scanner["scan"](oldfd, {})
        require(all(scanner["klass"](name) == "regenerable" for name in scanned),
                "PERSISTENT_DATA_PRESENT")
        require(not scanner["top_dir_holders"](app / "storage"), "CANDIDATE_STORAGE_IN_USE")
        park = Path("/root") / ("kmj-candidate-cache-park-" + sha)
        require(not os.path.lexists(park), "PARK_EXISTS_REVIEW")
        root_stat = Path("/root").lstat()
        require(root_stat.st_uid == 0 and not root_stat.st_mode & 0o077 and root_stat.st_dev == top.st_dev,
                "PARK_FILESYSTEM_OR_PERMISSIONS")
        print("CANDIDATE_CACHE_ONLY_PLAN=PASS", flush=True)
        print("CANDIDATE_REGENERABLE_FILES=" + str(len(scanned)), flush=True)
        if not apply:
            print("SHARED_STORAGE_MUTATION=NONE PRODUCTION=UNCHANGED")
            return
        park.mkdir(mode=0o700)
        rootfd = os.open("/root", DIR)
        try:
            os.fsync(rootfd)
        finally:
            os.close(rootfd)
        parkedfd = os.open(park, DIR)
        data = {"candidateSha": sha, "expectedCurrentRelease": expected,
                "files": files, "directories": dirs, "oldDevice": top.st_dev, "oldInode": top.st_ino,
                "sharedDevice": shared_id.st_dev, "sharedInode": shared_id.st_ino}
        witness(park, "prepared", data)
        # Only the unserved candidate's old directory is frozen.
        reject_candidate_mounts(app / "storage")
        scanner["freeze"](oldfd, include_top=False)
        frozen = True
        require(strict_inventory(oldfd, scanner, tracked, SHARED) == (files, dirs), "CANDIDATE_CHANGED")
        require(not scanner["top_dir_holders"](app / "storage"), "CANDIDATE_STORAGE_IN_USE")
        scope(sha, expected, release, app, stage, attest)
        require(os.path.samestat(os.fstat(appfd), app.stat()) and
                os.path.samestat(top, os.stat("storage", dir_fd=appfd, follow_symlinks=False)),
                "CANDIDATE_INODE_DRIFT")
        reject_candidate_mounts(app / "storage")
        os.symlink(str(SHARED), "storage", dir_fd=parkedfd)
        os.fsync(parkedfd)
        exchange(appfd, "storage", parkedfd, "storage")
        exchanged = True
        os.fsync(appfd)
        os.fsync(parkedfd)
        scanner["FREEZER"].set_immutable(oldfd, True)
        require(os.path.samestat(top, (park / "storage").lstat()), "PARKED_INODE")
        require((app / "storage").is_symlink() and (app / "storage").resolve(strict=True) == SHARED
                and os.path.samestat(shared_id, SHARED.stat()), "SHARED_LINK_READBACK")
        require(strict_inventory(oldfd, scanner, tracked, SHARED) == (files, dirs), "PARKED_TREE_DRIFT")
        scope(sha, expected, release, app, stage, attest)
        witness(park, "complete", data)
        print("CANDIDATE_STORAGE_ATTACHMENT=PASS")
        print("CANDIDATE_SCAFFOLD_PRESERVED=" + str(park / "storage"))
        print("SHARED_STORAGE_MUTATION=NONE PRODUCTION=UNCHANGED APPROVAL_MUTATION=NONE")
    finally:
        if frozen and not exchanged and oldfd is not None:
            scanner["thaw"](oldfd, include_top=False)
        for fd in (parkedfd, oldfd, appfd, lock):
            if fd is not None:
                os.close(fd)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    mode = p.add_mutually_exclusive_group(required=True)
    mode.add_argument("--plan", action="store_true")
    mode.add_argument("--apply", action="store_true")
    p.add_argument("--candidate-sha", required=True)
    p.add_argument("--expected-release", required=True)
    p.add_argument("--confirm", default="")
    a = p.parse_args()
    os.umask(0o077)
    try:
        run(a.candidate_sha, a.expected_release, a.apply, a.confirm)
        return 0
    except Exception as exc:
        reason = str(exc)
        print("CANDIDATE_STORAGE_ATTACHMENT=BLOCKED_" +
              (reason if re.fullmatch(r"[A-Z0-9_]{3,80}", reason) else type(exc).__name__))
        print("PRESERVE_ANY_PARKED_STATE_FOR_REVIEW")
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
