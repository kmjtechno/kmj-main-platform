#!/usr/bin/env python3
"""Collect the existing rollback receipt from a fresh isolated PG18 rehearsal.

Uses the independently pinned, already owner-reviewed preapproval launcher
instead of adding a live-cluster HBA role. Does not change production approval,
admission, database, pointers or services. A previous console transcript cannot
be substituted for the real bounded child process.
"""
from __future__ import annotations
import argparse
import hashlib
import os
from pathlib import Path
import re
import socket
import stat
import subprocess
import sys
import time

HERE = Path(__file__).resolve().parent
PINS = {
    "elite-preapproval-disposable-rehearsal.py": "f6961cbcef90b5d79a219f6a8b85bf7d3742668d",
    "rehearse-app-http-db-rollback-20261029.py": "7293e23835c2fdab27be02283bd4d729dff56fb5",
    "release_admission_receipts.py": "413ea041ee8ae2200cffd86d54acbb72afada94b",
    "check-staging-readback.py": "d981481eb6f18ddb2376608a8238cbbd01d4e49f",
    "elite_collect_staging_origin_receipt.py": "d596b5b6b8bd93f9d63aec0f76b100f67654869b",
    "verify-elite-local-upload-restore-20261119.py": "841f65d9716d94d881343f6a5516271ff09dc270",
    "elite_collect_backup_receipts.py": "6fa64e295d720065ba5d399e45e2f867ac9f930c",
}
LAUNCHER = "elite-preapproval-disposable-rehearsal.py"
ROOT = Path("/home/kmjprod")
STAGE = Path("/home/kmjstage")
RECEIPTS = Path("/var/lib/kmj-release-receipts")
PASS = (
    "PREAPPROVAL_PG18_BACKUP_RESTORE",
    "PREVIOUS_MIGRATE", "PREVIOUS_HTTP_HEALTH_UP", "PREVIOUS_HTTP_LOGIN_PAGE",
    "PREVIOUS_HTTP_ROOT_NO_SERVER_ERROR",
    "CANDIDATE_MIGRATE", "SCHEMA_CHANGE_ADDITIVE_ONLY",
    "CANDIDATE_HTTP_HEALTH_UP", "CANDIDATE_HTTP_LOGIN_PAGE",
    "CANDIDATE_HTTP_ROOT_NO_SERVER_ERROR",
    "CODE_ROLLBACK_PREVIOUS_HTTP_HEALTH_UP",
    "CODE_ROLLBACK_PREVIOUS_HTTP_LOGIN_PAGE",
    "CODE_ROLLBACK_PREVIOUS_HTTP_ROOT_NO_SERVER_ERROR",
    "CODE_ROLLBACK_ON_MIGRATED_SCHEMA", "APP_HTTP_DB_ROLLBACK_REHEARSAL",
    "PREAPPROVAL_ISOLATED_DB_AND_CODE_ROLLBACK", "PREAPPROVAL_REHEARSAL",
)


def need(ok, code):
    if not ok:
        raise ValueError(code)


def verify_dependencies():
    for parent in (HERE, *HERE.parents):
        info = parent.lstat()
        need(stat.S_ISDIR(info.st_mode) and info.st_uid == 0 and
             not info.st_mode & 0o022, "DEPENDENCY_DIRECTORY")
    for name, pin in PINS.items():
        fd = os.open(HERE / name, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC)
        with os.fdopen(fd, "rb") as stream:
            s = os.fstat(stream.fileno())
            need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
                 and not s.st_mode & 0o022 and 0 < s.st_size <= 65536, "DEPENDENCY_METADATA")
            raw = stream.read(65537)
        need(hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest()
             == pin, "DEPENDENCY_PIN")


def validate_output(output, expected_new):
    need(len(output) <= 65536, "OUTPUT_LIMIT")
    markers = {}
    for line in output.decode("utf-8", "strict").splitlines():
        key, sep, value = line.partition("=")
        if sep and re.fullmatch(r"[A-Z][A-Z0-9_]{1,80}", key):
            need(key not in markers, "DUPLICATE_MARKER")
            markers[key] = value
    need(all(markers.get(k) == "PASS" for k in PASS), "REQUIRED_MARKER")
    need(markers.get("REHEARSAL_DATABASE") == "DISPOSABLE_ATTESTED" and
         markers.get("FAILURES") == "NONE" and
         markers.get("PRODUCTION_DATABASE_TOUCHED") == "NO" and
         markers.get("PRODUCTION_APPROVAL") == "NOT_GRANTED PRODUCTION_POINTER=UNCHANGED",
         "ISOLATION_MARKER")
    need(not any(v.startswith(("FAIL", "BLOCKED")) for v in markers.values()), "FAILURE_MARKER")
    need(markers.get("NEW_MIGRATIONS") == str(expected_new), "MIGRATION_COUNT")
    if markers.get("CANDIDATE_HAS_WORKSPACE_ROUTES") == "YES":
        need(markers.get("CANDIDATE_HTTP_WORKSPACE_REQUIRES_LOGIN") == "PASS", "AUTH_REDIRECT")
    if expected_new:
        need(markers.get("SCHEMA_ROLLBACK_RESTORES_BASELINE_EXACTLY") == "PASS" and
             markers.get("SCHEMA_REAPPLY_MATCHES_FORWARD_EXACTLY") == "PASS", "SCHEMA_ROLLBACK")
    return markers


def scope(sha, expected):
    live = ROOT / "current"
    stage = STAGE / "htdocs/staging.kmjtechno.com"
    need(live.is_symlink() and live.resolve(strict=True) == ROOT / "releases" / expected,
         "PRODUCTION_DRIFT")
    need(stage.is_symlink() and stage.resolve(strict=True) ==
         STAGE / "releases" / sha / "apps/platform", "STAGING_DRIFT")


def store_artifact(output, sha, digest):
    for parent in (RECEIPTS, *RECEIPTS.parents):
        s = parent.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid == 0 and not s.st_mode & 0o022,
             "RECEIPT_DIRECTORY")
    need(not RECEIPTS.lstat().st_mode & 0o077, "RECEIPT_PRIVATE_DIRECTORY")
    p = RECEIPTS / ("rollback-artifact-" + sha[:12] + "-" + digest + ".log")
    try:
        fd = os.open(p, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW | os.O_CLOEXEC, 0o600)
    except FileExistsError:
        fd = os.open(p, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC)
        with os.fdopen(fd, "rb") as stream:
            s = os.fstat(stream.fileno())
            need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
                 and not s.st_mode & 0o077 and stream.read(65537) == output, "ARTIFACT_DRIFT")
        return
    with os.fdopen(fd, "wb") as stream:
        stream.write(output)
        stream.flush()
        os.fsync(stream.fileno())
    fd = os.open(RECEIPTS, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    mode = p.add_mutually_exclusive_group(required=True)
    mode.add_argument("--check", action="store_true")
    mode.add_argument("--write", action="store_true")
    p.add_argument("--candidate-sha", required=True)
    p.add_argument("--expected-release", required=True)
    p.add_argument("--expected-new-migrations", type=int, required=True)
    a = p.parse_args()
    os.umask(0o077)
    try:
        need(os.geteuid() == 0 and socket.gethostname().split(".")[0] == "KMJ-elite",
             "ELITE_ROOT_ONLY")
        need(re.fullmatch(r"[a-f0-9]{40}", a.candidate_sha) and
             re.fullmatch(r"platform-[a-f0-9]{12}", a.expected_release) and
             a.expected_release != "platform-" + a.candidate_sha[:12] and
             0 <= a.expected_new_migrations <= 1000, "INPUT_IDENTITY")
        verify_dependencies()
        sys.path.insert(0, str(HERE))
        import release_admission_receipts as ra
        import elite_collect_backup_receipts as backup
        import elite_collect_staging_origin_receipt as common
        sha, prev = a.candidate_sha, a.expected_release
        scope(sha, prev)
        before = backup.witnessed_backup(sha, prev)
        output = subprocess.run(
            ["/usr/bin/python3", "-I", "-B", str(HERE / LAUNCHER),
             "--run", "--candidate-sha", sha, "--expected-release", prev],
            cwd="/", env={"PATH": "/usr/bin:/sbin:/bin:/usr/sbin", "LANG": "C.UTF-8"},
            capture_output=True, timeout=3600, check=False)
        need(output.returncode == 0, "ISOLATED_REHEARSAL_PROCESS")
        markers = validate_output(output.stdout, a.expected_new_migrations)
        verify_dependencies()
        scope(sha, prev)
        need(backup.witnessed_backup(sha, prev) == before, "BACKUP_DRIFT")
        digest = hashlib.sha256(output.stdout).hexdigest()
        receipt = {"schema": ra.RECEIPT_SCHEMA, "kind": "rollback-rehearsal",
                   "host": ra.HOST, "approvedSha": sha,
                   "expectedCurrentRelease": prev, "capturedAt": int(time.time()),
                   "result": "pass", "artifactSha256": digest}
        need(ra.receipt_problem(receipt, sha, prev, time.time()) is None, "RECEIPT_SCHEMA")
        if a.write:
            store_artifact(output.stdout, sha, digest)
            common.write_receipt(receipt)
        print("NEW_MIGRATIONS=" + markers["NEW_MIGRATIONS"])
        print("ROLLBACK_ARTIFACT_SHA256=" + digest)
        print("ROLLBACK_REHEARSAL_RECEIPT=PASS WRITTEN=" + ("YES" if a.write else "NO"))
        print("PRODUCTION_RELEASE=NOT_ATTEMPTED APPROVAL_UPDATED=NO ADMISSION_WRITTEN=NO")
        return 0
    except (ValueError, OSError, subprocess.SubprocessError) as exc:
        code = str(exc)
        print("ROLLBACK_REHEARSAL_RECEIPT=BLOCKED_" +
              (code if re.fullmatch(r"[A-Z0-9_]{3,80}", code) else type(exc).__name__))
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
