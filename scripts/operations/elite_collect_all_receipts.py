#!/usr/bin/env python3
"""Owner-invoked root runner: collect every non-owner evidence receipt for the
CURRENT protected approval, in a fixed order, via fixed argv (source only until installed).

It reads the approved SHA and predecessor ONLY from the root-protected approval file,
never from arguments. It writes receipts and nothing else: no admission, no approval
change, no unit start, no pointer change. Independent steps continue after failure;
dependent rehearsal and derived evidence steps fail closed;
the exit code is 0 only when every step passed.
"""
import fcntl
import os
import stat
from contextlib import contextmanager
import socket
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
import main_platform_autopublish_gate as gate  # noqa: E402
import release_admission_receipts as ra  # noqa: E402

RECEIPT_DIR = Path("/var/lib/kmj-release-receipts")

STEPS = (
    ("STAGING_ORIGIN", "elite_collect_staging_origin_receipt.py", "--write"),
    ("PUBLIC_QA", "elite_collect_public_qa_receipt.py", "--write"),
    ("BACKUP_AND_RESTORE", "elite_collect_backup_receipts.py", "--write"),
    ("REHEARSAL_WORKSPACE", "elite_prepare_rehearsal.py", "--write"),
    ("ROLLBACK_REHEARSAL", "elite_collect_rollback_rehearsal_receipt.py", "--write"),
    ("REHEARSAL_CLEANUP", "elite_prepare_rehearsal.py", "--cleanup"),
    ("MIGRATION_STORAGE", "elite_derive_migration_storage_receipt.py", "--write"),
)


def identity(approval):
    if not isinstance(approval, dict) or set(approval) != gate.APPROVAL_KEYS:
        raise ValueError("BLOCKED_APPROVAL_SCHEMA")
    sha, expected = approval.get("approvedSha"), approval.get("expectedCurrentRelease")
    if (not isinstance(sha, str) or not ra.SHA_RE.fullmatch(sha)
            or not isinstance(expected, str) or not ra.RELEASE_RE.fullmatch(expected)
            or approval.get("backupVerified") is not True
            or approval.get("rollbackVerified") is not True):
        raise ValueError("BLOCKED_PROTECTED_APPROVAL")
    return sha, expected


def run_step(script, mode, sha, expected):
    proc = subprocess.run(
        ["/usr/bin/python3", "-I", "-B", str(HERE / script), mode, sha, expected],
        cwd="/", env={"PATH": "/usr/bin:/bin", "LANG": "C"}, stdout=subprocess.PIPE,
        stderr=subprocess.DEVNULL, text=True, check=False, timeout=7200)
    return proc.returncode == 0


@contextmanager
def collection_lock(directory=RECEIPT_DIR, uid=0):
    """Lock the protected receipt directory inode; no lock file or cleanup mutation."""
    for parent in reversed(directory.parents):
        info = parent.lstat()
        if (not stat.S_ISDIR(info.st_mode) or info.st_uid != uid
                or info.st_mode & 0o022):
            raise ValueError("BLOCKED_RECEIPT_PARENT")
    before = directory.lstat()
    fd = os.open(directory, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC)
    try:
        info = os.fstat(fd)
        if (not stat.S_ISDIR(info.st_mode) or info.st_uid != uid
                or info.st_mode & 0o077
                or (info.st_dev, info.st_ino) != (before.st_dev, before.st_ino)):
            raise ValueError("BLOCKED_RECEIPT_DIRECTORY")
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)

        def intact():
            try:
                current = directory.lstat()
                return (stat.S_ISDIR(current.st_mode) and current.st_uid == uid
                        and not current.st_mode & 0o077
                        and (current.st_dev, current.st_ino) == (info.st_dev, info.st_ino))
            except OSError:
                return False

        yield intact
    finally:
        os.close(fd)


def collect(runner, approval, still_current):
    try:
        sha, expected = identity(approval)
    except ValueError as exc:
        print("KMJ_COLLECT_ALL=" + str(exc))
        return 2
    failed = []
    passed = set()
    dependencies = {
        'ROLLBACK_REHEARSAL': {'REHEARSAL_WORKSPACE'},
        'REHEARSAL_CLEANUP': {'REHEARSAL_WORKSPACE'},
        'MIGRATION_STORAGE': {'BACKUP_AND_RESTORE', 'ROLLBACK_REHEARSAL', 'REHEARSAL_CLEANUP'},
    }
    for label, script, mode in STEPS:
        if not still_current():
            print("KMJ_COLLECT_ALL=BLOCKED_IDENTITY_DRIFT")
            print("ADMISSION_WRITTEN=NO PRODUCTION_RELEASE=NOT_ATTEMPTED")
            return 2
        if not dependencies.get(label, set()) <= passed:
            print('KMJ_COLLECT_{}=BLOCKED_DEPENDENCY'.format(label))
            failed.append(label)
            continue
        ok = False
        try:
            ok = runner(script, mode, sha, expected)
        except (OSError, subprocess.SubprocessError):
            ok = False
        if not still_current():
            print("KMJ_COLLECT_ALL=BLOCKED_IDENTITY_DRIFT")
            print("ADMISSION_WRITTEN=NO PRODUCTION_RELEASE=NOT_ATTEMPTED")
            return 2
        print("KMJ_COLLECT_{}={}".format(label, "PASS" if ok else "FAIL"))
        if ok:
            passed.add(label)
        else:
            failed.append(label)
    print("KMJ_COLLECT_ALL=" + ("PASS" if not failed else "INCOMPLETE"))
    print("AUTHENTICATED_QA=OWNER_CLICK_REQUIRED ADMISSION_WRITTEN=NO PRODUCTION_RELEASE=NOT_ATTEMPTED")
    return 0 if not failed else 1


def main(runner=run_step, approval=None):
    # The injected approval is a unit-test seam, never caller input in the CLI.
    if approval is not None:
        return collect(runner, approval, lambda: True)
    if os.geteuid() != 0 or socket.gethostname().split(".")[0] != "KMJ-elite":
        print("KMJ_COLLECT_ALL=BLOCKED_HOST_ROOT")
        return 2
    try:
        with collection_lock() as intact:
            approved = gate.protected_json(gate.APPROVAL)
            _, expected = identity(approved)

            def still_current():
                return (intact() and gate.protected_json(gate.APPROVAL) == approved
                        and gate.live_release() == expected)

            return collect(runner, approved, still_current)
    except (OSError, ValueError, TypeError):
        print("KMJ_COLLECT_ALL=BLOCKED_LOCK_OR_IDENTITY")
        print("ADMISSION_WRITTEN=NO PRODUCTION_RELEASE=NOT_ATTEMPTED")
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
