#!/usr/bin/env python3
"""Pre-approval exact-candidate rollback rehearsal against a private PG18 clone.

No production HBA changes, no production approval, no release-pointer or service
changes. The existing reviewed rehearsal is run inside a transient unprivileged
unit, with its own network namespace, private /tmp, disposable PostgreSQL and
read-only copies of both code trees. Never issue the existing broker receipt or
claim authenticated QA; the result is a separate pre-approval witness.
The prestage mode uses an exact root-sealed, non-active staging candidate and
keeps the old staging pointer pinned; it never consumes or grants approval.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import stat
import subprocess
import sys
import tempfile

ROOT = Path("/home/kmjprod")
STAGE = Path("/home/kmjstage")
PG = Path("/usr/lib/postgresql/18/bin")
SHA = re.compile(r"[0-9a-f]{40}\Z")
REL = re.compile(r"platform-[0-9a-f]{12}\Z")
DIGEST = re.compile(r"[0-9a-f]{64}\Z")
WORK_PREFIX = "kmj-preapproval-rehearsal."
RUNNER_NAME = "rehearse-app-http-db-rollback-20261029.py"
RUNNER_BLOB = "7293e23835c2fdab27be02283bd4d729dff56fb5"
BACKUPS = Path("/var/backups/kmj-platform")
STAGE_RUNNER = Path("/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh")
STAGE_RUNNER_BLOB = "2fa8ef2631f48b4fd902e644cd2f7948615ffc55"
STAGE_SEALS = Path("/etc/kmj-codebridge")
REMOTE = "https://github.com/kmjtechno/kmj-main-platform.git"
ENV = {"PATH": "/usr/local/bin:/usr/bin:/bin", "LANG": "C.UTF-8",
       "GIT_CONFIG_NOSYSTEM": "1", "GIT_CONFIG_GLOBAL": "/dev/null",
       "GIT_TERMINAL_PROMPT": "0"}


def need(ok, reason):
    if not ok:
        raise ValueError(reason)


def protected_json(path):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK)
    with os.fdopen(fd, "rb") as stream:
        s = os.fstat(stream.fileno())
        need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
             and not s.st_mode & 0o077 and 0 < s.st_size <= 4096, "PROTECTED_JSON")
        raw = stream.read(4097)
    def pairs(items):
        d = {}
        for key, value in items:
            need(key not in d, "DUPLICATE_JSON_KEY")
            d[key] = value
        return d
    return json.loads(raw, object_pairs_hook=pairs)


def file_digest(path):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK)
    with os.fdopen(fd, "rb") as stream:
        before = os.fstat(stream.fileno())
        need(stat.S_ISREG(before.st_mode) and before.st_uid == 0
             and before.st_nlink == 1 and not before.st_mode & 0o077,
             "PROTECTED_BACKUP")
        h = hashlib.file_digest(stream, "sha256").hexdigest()
        after = os.fstat(stream.fileno())
        need((before.st_size, before.st_mtime_ns, before.st_ctime_ns) ==
             (after.st_size, after.st_mtime_ns, after.st_ctime_ns), "BACKUP_DRIFT")
    return h


def scope(sha, expected):
    need(SHA.fullmatch(sha) and REL.fullmatch(expected)
         and expected != "platform-" + sha[:12], "RELEASE_IDENTITY")
    live = ROOT / "releases" / expected
    stage_release = STAGE / "releases" / sha
    stage_app = stage_release / "apps/platform"
    need((ROOT / "current").is_symlink() and
         (ROOT / "current").resolve(strict=True) == live, "LIVE_DRIFT")
    site = STAGE / "htdocs/staging.kmjtechno.com"
    need(site.is_symlink() and site.resolve(strict=True) == stage_app, "STAGING_DRIFT")
    for app in (live / "apps/platform", stage_app):
        need(app.is_dir() and app.resolve(strict=True) == app, "TREE_SCOPE")
    a = protected_json(Path("/etc/kmj-codebridge/main-platform-staging-approval.json"))
    need(isinstance(a, dict) and a.get("approvedSha") == sha and
         a.get("expectedProductionRelease") == expected and
         all(a.get(k) is True for k in ("backupVerified", "rollbackVerified",
                                     "storageVerified", "zeroAdditionalCostVerified")),
         "STAGING_APPROVAL")
    return live / "apps/platform", stage_app


def trusted_directory(path):
    for parent in (path, *path.parents):
        s = parent.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid == 0 and not s.st_mode & 0o022,
             "PRESTAGE_DIRECTORY")


def protected_bytes(path, maximum):
    trusted_directory(path.parent)
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK)
    with os.fdopen(fd, "rb") as stream:
        s = os.fstat(stream.fileno())
        need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
             and not s.st_mode & 0o022 and 0 < s.st_size <= maximum,
             "PRESTAGE_PROTECTED_FILE")
        raw = stream.read(maximum + 1)
        after = os.fstat(stream.fileno())
        now = path.lstat()
        stamp = lambda x: (x.st_dev, x.st_ino, x.st_size, x.st_mtime_ns, x.st_ctime_ns)
        need(len(raw) == s.st_size and stamp(s) == stamp(after) == stamp(now),
             "PRESTAGE_PROTECTED_DRIFT")
        return raw


def git_output(args):
    return subprocess.run(
        ["/usr/bin/git", "-c", "core.hooksPath=/dev/null",
         "-c", "core.fsmonitor=false", *args],
        cwd="/", env={**ENV, "HOME": "/root", "GIT_OPTIONAL_LOCKS": "0"},
        capture_output=True, text=True, check=True, timeout=60).stdout.strip()


def prestage_seal(sha, release):
    trusted_directory(release)
    trusted_directory(release / ".git")
    app = release / "apps/platform"
    trusted_directory(app)
    args = ["-c", "safe.directory=" + str(release), "-C", str(release)]
    need(git_output([*args, "rev-parse", "HEAD"]) == sha, "PRESTAGE_HEAD")
    need(not git_output([*args, "status", "--porcelain", "--untracked-files=no"]),
         "PRESTAGE_DIRTY")
    refs = git_output(["ls-remote", "--exit-code", REMOTE,
                       "refs/heads/main", "refs/heads/staging-approved"]).splitlines()
    need(len(refs) == 2 and set(refs) == {
        sha + "\trefs/heads/main", sha + "\trefs/heads/staging-approved"},
        "PRESTAGE_REMOTE_REF")
    runner = protected_bytes(STAGE_RUNNER, 100000)
    need(hashlib.sha1(b"blob " + str(len(runner)).encode() + b"\0" + runner).hexdigest()
         == STAGE_RUNNER_BLOB, "PRESTAGE_RUNNER_PIN")
    code = re.search(r"<<'DIGEST_PY'\n(.*?)\nDIGEST_PY\n", runner.decode("utf-8"), re.S)
    need(code is not None, "PRESTAGE_RUNNER_FORMAT")
    seal = protected_bytes(STAGE_SEALS / ("main-platform-staging-seal-" + sha + ".sha256"), 65)
    need(re.fullmatch(rb"[a-f0-9]{64}\n?", seal) is not None, "PRESTAGE_SEAL_FORMAT")
    expected = seal.decode("ascii").strip()
    out = subprocess.run(
        ["/usr/bin/python3", "-I", "-B", "-c", code.group(1), str(app)],
        cwd="/", env=ENV, capture_output=True, text=True, check=True, timeout=300)
    need(out.stdout.strip() == "OK " + expected, "PRESTAGE_SEAL_MISMATCH")
    return expected


def prestage_scope(sha, expected, expected_stage):
    """Isolated preflight only: the owner-sealed candidate need not be active.
    No staging/production approval is read, written or inferred here.
    """
    need(SHA.fullmatch(sha) and REL.fullmatch(expected)
         and SHA.fullmatch(expected_stage) and sha != expected_stage
         and expected != "platform-" + sha[:12], "RELEASE_IDENTITY")
    live = ROOT / "releases" / expected
    stage_release = STAGE / "releases" / sha
    old_stage = STAGE / "releases" / expected_stage / "apps/platform"
    site = STAGE / "htdocs/staging.kmjtechno.com"
    prod = ROOT / "current"
    need(prod.is_symlink() and prod.resolve(strict=True) == live, "LIVE_DRIFT")
    need(site.is_symlink() and site.resolve(strict=True) == old_stage, "STAGING_DRIFT")
    apps = (live / "apps/platform", stage_release / "apps/platform")
    for app in apps:
        need(app.is_dir() and app.resolve(strict=True) == app, "TREE_SCOPE")
    seal = prestage_seal(sha, stage_release)
    need(prod.resolve(strict=True) == live and site.resolve(strict=True) == old_stage,
         "POINTER_CHANGED")
    return (*apps, seal)


def pinned_runner(path):
    raw = path.read_bytes()
    need(0 < len(raw) < 65536 and
         hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest()
         == RUNNER_BLOB, "RUNNER_PIN")
    return raw


def copy_trees(work, sources):
    import grp
    gid = grp.getgrnam("kmjstage").gr_gid
    for label, source in zip(("previous", "candidate"), sources):
        destination = work / label
        destination.mkdir(mode=0o750)
        subprocess.run([
            "/usr/bin/rsync", "-r", "-t", "-o", "-g", "-p", "--no-links", "--no-devices",
            "--no-specials", "--chown=root:kmjstage", "--chmod=D750,F640",
            "--exclude=.env*", "--exclude=/storage", "--exclude=/public/storage",
            "--exclude=/node_modules", "--exclude=/.git", "--exclude=/bootstrap/cache/*.php",
            "--", str(source) + "/", str(destination) + "/"
        ], cwd="/", env=ENV, check=True, stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL, timeout=900)
        for base, dirs, files in os.walk(destination, followlinks=False):
            for name in dirs + files:
                s = (Path(base) / name).lstat()
                need((stat.S_ISDIR(s.st_mode) or stat.S_ISREG(s.st_mode))
                     and s.st_uid == 0 and s.st_gid == gid and not s.st_mode & 0o022
                     and stat.S_IMODE(s.st_mode) == (0o750 if stat.S_ISDIR(s.st_mode) else 0o640),
                     "COPIED_TREE_UNSAFE")
        need((destination / "artisan").is_file() and
             (destination / "vendor/autoload.php").is_file(), "COPY_INCOMPLETE")


def sandbox_argv(work, sha, host_netns):
    return [
        "/usr/bin/systemd-run", "--quiet", "--wait", "--pipe", "--collect",
        "-p", "DynamicUser=yes", "-p", "SupplementaryGroups=kmjstage",
        "-p", "UMask=0077", "-p", "PrivateNetwork=yes", "-p", "PrivateTmp=yes",
        "-p", "ProtectSystem=strict", "-p", "ProtectHome=yes",
        "-p", "NoNewPrivileges=yes", "-p", "PrivateDevices=yes",
        "-p", "RestrictSUIDSGID=yes", "-p", "CapabilityBoundingSet=",
        "-p", "ProtectKernelTunables=yes", "-p", "ProtectKernelModules=yes",
        "-p", "ProtectControlGroups=yes", "-p", "RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6",
        "-p", "InaccessiblePaths=-/run/postgresql -/var/lib/postgresql -/var/backups -/etc/kmj-codebridge -/run/php -/run/redis -/run/dbus -/run/docker.sock",
        "-p", "MemoryMax=3G", "-p", "CPUQuota=200%", "-p", "TasksMax=256",
        "-p", "RuntimeMaxSec=3500s",
        "/usr/bin/python3", "-I", "-B", str(work / "launcher.py"),
        "--sandbox", "--candidate-sha", sha, "--work", str(work),
        "--host-netns", str(host_netns)
    ]


def inaccessible(path):
    try:
        path.stat()
        return False
    except (FileNotFoundError, PermissionError):
        return True


def sandbox(work, sha, host_netns):
    need(os.geteuid() != 0 and SHA.fullmatch(sha) and
         work.parent == Path("/var/lib") and work.name.startswith(WORK_PREFIX),
         "SANDBOX_SCOPE")
    need(type(host_netns) is int and host_netns > 0 and
         os.stat("/proc/self/ns/net").st_ino != host_netns and
         inaccessible(Path("/home/kmjprod/current")) and
         inaccessible(Path("/home/kmjstage/htdocs")) and
         inaccessible(Path("/run/postgresql/.s.PGSQL.5432")), "HOST_NOT_ISOLATED")
    for name in ("initdb", "pg_ctl", "psql", "pg_restore", "createdb"):
        need((PG / name).is_file(), "PG18_MISSING")
    with tempfile.TemporaryDirectory(prefix="kmj-pg18-rehearsal-") as tmp:
        d = Path(tmp)
        pgdata, archive = d / "data", d / "database.dump"
        with archive.open("xb") as out:
            shutil.copyfileobj(sys.stdin.buffer, out, 1024 * 1024)
        need(archive.stat().st_size > 0, "DUMP_EMPTY")
        env = {**ENV, "HOME": tmp, "TMPDIR": tmp, "PATH": str(PG) + ":" + ENV["PATH"]}
        log = d / "private.log"
        started = False

        def run(label, args, input=None, timeout=600):
            with log.open("ab") as out:
                p = subprocess.run(args, cwd=tmp, env=env, input=input,
                                   stdout=out, stderr=out, timeout=timeout)
            need(p.returncode == 0, label)

        admin = "kmj_rehearsal_admin"
        user = "kmj_rehearsal_app"
        db = "kmj_rehearsal_" + sha[:12]
        addr = ["-h", tmp, "-p", "55481"]
        nonce = secrets.token_hex(16)
        try:
            run("PG18_INIT", [str(PG/"initdb"), "-D", str(pgdata), "-U", admin,
                              "--auth-local=trust", "--auth-host=reject"])
            run("PG18_START", [str(PG/"pg_ctl"), "-D", str(pgdata), "-l", str(d/"pg.log"),
                               "-o", "-c listen_addresses='' -c unix_socket_permissions=0700 -k "
                               + tmp + " -p 55481", "-w", "start"])
            started = True
            run("ISOLATED_ROLE", [str(PG/"psql"), *addr, "-U", admin, "-d", "postgres",
                                 "-X", "-v", "ON_ERROR_STOP=1", "-c",
                                 "CREATE ROLE " + user + " LOGIN NOSUPERUSER NOCREATEROLE NOCREATEDB NOREPLICATION NOBYPASSRLS"])
            run("ISOLATED_DATABASE", [str(PG/"createdb"), *addr, "-U", admin, "-O", user, db])
            run("PG18_BACKUP_RESTORE", [str(PG/"pg_restore"), *addr, "-U", user, "-d", db,
                                       "--exit-on-error", "--no-owner", "--no-acl", str(archive)])
            archive.unlink()
            run("DISPOSABLE_NONCE", [str(PG/"psql"), *addr, "-U", admin, "-d", "postgres",
                                    "-X", "-v", "ON_ERROR_STOP=1", "-c",
                                    "COMMENT ON DATABASE " + db + " IS 'kmj-disposable-rehearsal:" + nonce + "'"])
            print("PREAPPROVAL_PG18_BACKUP_RESTORE=PASS", flush=True)
            run_env = {**env, "DB_HOST": tmp, "DB_PORT": "55481", "DB_DATABASE": db,
                       "DB_USERNAME": user, "DB_PASSWORD": "",
                       "KMJ_REHEARSAL_DB_NONCE": nonce,
                       "KMJ_REHEARSAL_PREVIOUS_APP": str(work/"previous"),
                       "KMJ_REHEARSAL_CANDIDATE_APP": str(work/"candidate")}
            with log.open("ab") as out:
                p = subprocess.run([sys.executable, "-I", "-B", str(work/RUNNER_NAME)],
                                   env=run_env, cwd=tmp, stderr=out, timeout=3000)
            need(p.returncode == 0, "APP_MIGRATION_ROLLBACK_REHEARSAL")
        finally:
            if started:
                run("PG18_STOP", [str(PG/"pg_ctl"), "-D", str(pgdata),
                                  "-m", "fast", "-w", "stop"], timeout=30)
    print("PREAPPROVAL_ISOLATED_DB_AND_CODE_ROLLBACK=PASS", flush=True)


def root_run(sha, expected, expected_stage=None):
    need(os.geteuid() == 0 and socket.gethostname().split(".")[0] == "KMJ-elite",
         "ROOT_ELITE_ONLY")
    def observed_scope():
        return (scope(sha, expected) if expected_stage is None else
                prestage_scope(sha, expected, expected_stage))

    identity = observed_scope()
    apps = identity[:2]
    bundle = BACKUPS / ("pre-deploy-" + sha[:12] + ".tar.gz")
    witness = protected_json(bundle.with_suffix("").with_suffix(".json"))
    need(witness.get("approvedSha") == sha and witness.get("currentRelease") == expected,
         "BACKUP_WITNESS_IDENTITY")
    h = witness.get("backupSha256", "")
    need(isinstance(h, str) and DIGEST.fullmatch(h) and file_digest(bundle) == h,
         "BACKUP_SHA256")
    raw = pinned_runner(Path(__file__).resolve().parent / RUNNER_NAME)
    with tempfile.TemporaryDirectory(prefix=WORK_PREFIX, dir="/var/lib") as tmp:
        work = Path(tmp)
        copy_trees(work, apps)
        (work / RUNNER_NAME).write_bytes(raw)
        (work / "launcher.py").write_bytes(Path(__file__).read_bytes())
        import grp
        gid = grp.getgrnam("kmjstage").gr_gid
        for p in (work/"previous", work/"candidate", work/RUNNER_NAME, work/"launcher.py"):
            os.chown(p, 0, gid)
            p.chmod(0o750 if p.is_dir() else 0o640)
        os.chown(work, 0, gid)
        work.chmod(0o750)
        need(observed_scope() == identity, "POINTER_OR_SEAL_CHANGED")
        tar = subprocess.Popen(["/usr/bin/tar", "-xOzf", str(bundle), "database.dump"],
                               cwd="/", env=ENV, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
        try:
            result = subprocess.run(sandbox_argv(work, sha, os.stat("/proc/self/ns/net").st_ino), stdin=tar.stdout,
                                    cwd="/", env=ENV, stderr=subprocess.DEVNULL,
                                    timeout=3600)
        finally:
            tar.stdout.close()
            if tar.poll() is None:
                tar.terminate()
            tar_code = tar.wait(timeout=30)
        need(result.returncode == 0 and tar_code == 0, "ISOLATED_REHEARSAL_FAILED")
    need(observed_scope() == identity and file_digest(bundle) == h, "FINAL_IDENTITY_DRIFT")
    if expected_stage is not None:
        print("PRESTAGE_ROLLBACK_SCOPE=SEALED_CANDIDATE_ONLY")
    print("PREAPPROVAL_REHEARSAL=PASS")
    print("PRODUCTION_APPROVAL=NOT_GRANTED PRODUCTION_POINTER=UNCHANGED")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument("--run", action="store_true")
    mode.add_argument("--run-prestage", action="store_true")
    mode.add_argument("--sandbox", action="store_true")
    parser.add_argument("--candidate-sha", required=True)
    parser.add_argument("--expected-release", default="")
    parser.add_argument("--expected-stage", default="")
    parser.add_argument("--work", type=Path)
    parser.add_argument("--host-netns", type=int)
    a = parser.parse_args()
    os.umask(0o077)
    try:
        if a.run or a.run_prestage:
            need(a.work is None and a.host_netns is None, "ROOT_WORK_OVERRIDE_FORBIDDEN")
            need(bool(a.expected_stage) == a.run_prestage, "PRESTAGE_ARGUMENTS")
            root_run(a.candidate_sha, a.expected_release, a.expected_stage or None)
        else:
            need(a.work is not None and not a.expected_release and not a.expected_stage,
                 "SANDBOX_ARGUMENTS")
            sandbox(a.work, a.candidate_sha, a.host_netns)
        return 0
    except (ValueError, OSError, KeyError, subprocess.SubprocessError) as exc:
        reason = str(exc)
        print("PREAPPROVAL_REHEARSAL=BLOCKED_" +
              (reason if re.fullmatch(r"[A-Z0-9_]{3,80}", reason) else type(exc).__name__))
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
