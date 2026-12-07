#!/usr/bin/env python3
"""Prepare the exact owner-approved staging SHA without touching LIVE pointers.

Reviewed root-only KMJ-elite operation:
  --inspect <sha> <stage-current-sha> <live-release>
  --prepare <sha> <stage-current-sha> <live-release> OWNER_STAGE_PREPARE

PREPARE locks the existing stage parent directory identities (with scoped,
reversible ACL metadata), builds the approved source as unprivileged kmjstage
in a private scratch directory, freezes the entire executable tree as
root-owned and publishes no-clobber. It then compiles final-path Blade views
as the stage user, installs a frozen cache and proves HTML rendering before
writing the INSTALLED guarded runner's immutable tree digest.

It does NOT write protected staging/production approval, move either active
pointer, contact production DB, start units, or certify rollback/storage.
"""
from __future__ import annotations

import argparse
import ctypes
import fcntl
import hashlib
import os
from pathlib import Path
import re
import shutil
import socket
import stat
import subprocess
import sys
import tempfile

SHA_RE = re.compile(r"[a-f0-9]{40}\Z")
LIVE_RE = re.compile(r"platform-[a-f0-9]{12}\Z")
REMOTE = "https://github.com/kmjtechno/kmj-main-platform.git"
STAGE = Path("/home/kmjstage")
RELEASES = STAGE / "releases"
SITE = STAGE / "htdocs/staging.kmjtechno.com"
LIVE = Path("/home/kmjprod/current")
RUNNER = Path("/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh")
SEAL_DIR = Path("/etc/kmj-codebridge")
PARENTS = (STAGE, STAGE / "htdocs", RELEASES)
STAGE_USER = "kmjstage"
WEB_USER = "www-data"
MIN_SPACE = 2 * 1024**3
ENV = {"PATH": "/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin", "LANG": "C",
       "GIT_TERMINAL_PROMPT": "0"}


class Block(Exception):
    pass


def require(ok: bool, reason: str) -> None:
    if not ok:
        raise Block(reason)


def fixed(argv: list[str], *, timeout: int = 60, env=None) -> str:
    try:
        r = subprocess.run(argv, capture_output=True, text=True,
                           env=env or ENV, timeout=timeout, check=False)
    except (OSError, subprocess.TimeoutExpired):
        raise Block("FIXED_COMMAND_FAILED") from None
    require(r.returncode == 0 and len(r.stdout) < 65536,
            "FIXED_COMMAND_FAILED")
    return r.stdout.strip()


def stage_run(*args: str, timeout=3600, home: Path | None = None) -> str:
    allowed_env = dict(ENV)
    if home:
        allowed_env.update(HOME=str(home), COMPOSER_HOME=str(home / "composer"),
                           npm_config_cache=str(home / "npm"))
    injected = ["/usr/bin/env", "PATH=" + ENV["PATH"], "LANG=C"]
    if home:
        injected += ["HOME=" + str(home),
                     "COMPOSER_HOME=" + str(home / "composer"),
                     "npm_config_cache=" + str(home / "npm")]
    return fixed(["/usr/sbin/runuser", "-u", STAGE_USER, "--",
                  *injected, *args], timeout=timeout, env=allowed_env)


def exact_link(link: Path, target: Path) -> bool:
    try:
        return (stat.S_ISLNK(os.lstat(link).st_mode)
                and link.resolve(strict=True) == target
                and target.is_dir())
    except OSError:
        return False


def lstat_real_dir(path: Path) -> os.stat_result:
    try:
        st = os.lstat(path)
        require(stat.S_ISDIR(st.st_mode) and st.st_nlink >= 2,
                "PARENT_NOT_REAL_DIRECTORY")
        return st
    except OSError:
        raise Block("PARENT_DIRECTORY_MISSING") from None


def parent_plan(uid: int) -> list[tuple[Path, int, int, int]]:
    require(lstat_real_dir(Path("/home")).st_uid == 0,
            "HOME_PARENT_NOT_ROOT")
    seen = []
    for path in PARENTS:
        st = lstat_real_dir(path)
        require(st.st_uid in (0, uid) and not st.st_mode & 0o022,
                "STAGING_PARENT_UNSAFE")
        seen.append((path, st.st_uid, st.st_gid, stat.S_IMODE(st.st_mode)))
    require(STAGE != RELEASES and SITE.parent in PARENTS,
            "FIXED_PATH_LAYOUT")
    return seen


def protected_root_file(path: Path) -> bytes:
    require(path.is_absolute() and path.parent == RUNNER.parent,
            "RUNNER_PATH_UNEXPECTED")
    parent = path.parent
    while parent != Path("/"):
        st = lstat_real_dir(parent)
        require(st.st_uid == 0 and not st.st_mode & 0o022,
                "RUNNER_PARENT_UNTRUSTED")
        parent = parent.parent
    try:
        st = os.lstat(path)
        require(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and st.st_nlink == 1
                and 0 < st.st_size < 65536 and not st.st_mode & 0o022,
                "RUNNER_UNTRUSTED")
        fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC)
        try:
            opened = os.fstat(fd)
            data = os.read(fd, 65536)
            after = os.fstat(fd)
            now = os.lstat(path)
            stamp = lambda x: (x.st_dev, x.st_ino, x.st_uid, x.st_nlink,
                               x.st_size, x.st_mode, x.st_mtime_ns, x.st_ctime_ns)
            require(stamp(st) == stamp(opened) == stamp(after) == stamp(now)
                    and len(data) == st.st_size, "RUNNER_CHANGED")
            return data
        finally:
            os.close(fd)
    except OSError:
        raise Block("RUNNER_UNREADABLE") from None


def digest_program(script: bytes) -> str:
    match = re.search(rb"<<'DIGEST_PY'\n(.*?)\nDIGEST_PY\n", script, re.S)
    require(match is not None, "INSTALLED_RUNNER_DIGEST_ABSENT")
    return match.group(1).decode("ascii", "strict")


def approved_ref_sha() -> str:
    out = fixed(["/usr/bin/git", "ls-remote", "--exit-code",
                 REMOTE, "refs/heads/staging-approved"], timeout=20)
    parts = out.split()
    require(len(parts) == 2 and parts[1] == "refs/heads/staging-approved"
            and SHA_RE.fullmatch(parts[0]) is not None,
            "APPROVED_REF_UNVERIFIED")
    return parts[0]



def staging_env_policy_failures(raw: bytes) -> tuple[str, ...]:
    """Fail-closed policy reasons; never return input, credential values or names."""
    try:
        text = raw.decode("utf-8", "strict")
    except UnicodeError:
        return ("ENCODING",)
    values: dict[str, str] = {}
    for line in text.splitlines():
        if not line or line.lstrip().startswith("#"):
            continue
        if "=" not in line:
            return ("SYNTAX",)
        key, value = line.split("=", 1)
        if not re.fullmatch(r"[A-Z][A-Z0-9_]{0,80}", key):
            return ("SYNTAX",)
        if key in values:
            return ("DUPLICATE",)
        values[key] = value.strip()
    tests = (
        ("APP_ENV", values.get("APP_ENV") == "staging"),
        ("APP_URL", values.get("APP_URL") == "https://staging.kmjtechno.com"),
        ("DB_CONNECTION", values.get("DB_CONNECTION") == "pgsql"),
        ("DB_DATABASE", re.fullmatch(r"kmj_stage_[a-z0-9_]{2,64}",
                                      values.get("DB_DATABASE", "")) is not None),
        ("DB_USERNAME", re.fullmatch(r"kmjstage(?:_[a-z0-9_]{1,64})?",
                                      values.get("DB_USERNAME", "")) is not None),
        ("DB_HOST", values.get("DB_HOST") in {
            "127.0.0.1", "localhost", "/var/run/postgresql"
        }),
        ("DB_PORT", values.get("DB_PORT", "5432") == "5432"),
        # Laravel's DB_URL takes precedence over DB_HOST/DB_DATABASE.
        # Never allow a hidden production DSN to override the stage identity.
        ("DB_URL", values.get("DB_URL", "") == ""),
        ("MAIL_MAILER", values.get("MAIL_MAILER") in {"log", "array"}),
        ("APP_DEBUG", values.get("APP_DEBUG") in {"false", "0"}),
    )
    return tuple(field for field, valid in tests if not valid)


def staging_env_isolated(raw: bytes) -> bool:
    return not staging_env_policy_failures(raw)


def normalize_candidate_mailer(raw: bytes) -> bytes:
    """Repair only candidate mail transport; never change predecessor .env.

    Preserve every other environment byte, including database credentials and
    application key. Explicitly refuse ANY other environment policy mismatch.
    """
    failures = staging_env_policy_failures(raw)
    require(not set(failures) - {"MAIL_MAILER"},
            "STAGING_ENV_HAS_UNSAFE_NONMAILER_FIELD")
    require(len(raw) <= 1024 * 1024, "STAGING_ENV_OVERSIZED")
    output = []
    replaced = False
    for line in raw.splitlines(keepends=True):
        if line.startswith(b"MAIL_MAILER="):
            require(not replaced, "STAGING_ENV_DUPLICATE_MAILER")
            output.append(b"MAIL_MAILER=log\n")
            replaced = True
        else:
            output.append(line)
    result = b"".join(output)
    if not replaced:
        if result and not result.endswith(b"\n"):
            result += b"\n"
        result += b"MAIL_MAILER=log\n"
    require(staging_env_isolated(result),
            "STAGING_ENV_CANDIDATE_NOT_ISOLATED")
    return result


def predecessor_env_metadata_valid(st: os.stat_result, stage_uid: int,
                                   stage_gid: int, root_chain: bool) -> bool:
    """Allow legacy private staging env or the exact root-sealed format we publish."""
    if not (stat.S_ISREG(st.st_mode) and st.st_nlink == 1
            and 0 < st.st_size <= 1024 * 1024):
        return False
    mode = stat.S_IMODE(st.st_mode)
    return ((stage_uid != 0 and st.st_uid == stage_uid and mode in (0o400, 0o600))
            or (root_chain and st.st_uid == 0 and st.st_gid == stage_gid
                and mode == 0o640))


def read_predecessor_env(app: Path, stage_uid: int, stage_gid: int) -> bytes:
    """Bounded, descriptor-relative no-follow read; never print dotenv bytes."""
    require(app.is_absolute() and ".." not in app.parts,
            "PREDECESSOR_ENV_PATH")
    flags = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
    dirs = []
    try:
        dirs.append(os.open("/", flags))
        root_chain = True
        for part in app.parts[1:]:
            dirs.append(os.open(part, flags, dir_fd=dirs[-1]))
            directory = os.fstat(dirs[-1])
            require(directory.st_uid in (0, stage_uid)
                    and not directory.st_mode & 0o022,
                    "PREDECESSOR_ENV_PARENT_UNTRUSTED")
            root_chain = root_chain and directory.st_uid == 0
        fd = os.open(".env", os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK
                     | os.O_CLOEXEC, dir_fd=dirs[-1])
        with os.fdopen(fd, "rb") as stream:
            before = os.fstat(stream.fileno())
            require(predecessor_env_metadata_valid(
                before, stage_uid, stage_gid, root_chain),
                "PREDECESSOR_ENV_UNTRUSTED")
            data = stream.read(1024 * 1024 + 1)
            current = os.stat(".env", dir_fd=dirs[-1], follow_symlinks=False)
            require(len(data) == before.st_size and file_stamp(before)
                    == file_stamp(os.fstat(stream.fileno())) == file_stamp(current),
                    "PREDECESSOR_ENV_DRIFT")
            return data
    except OSError:
        raise Block("PREDECESSOR_ENV_UNREADABLE") from None
    finally:
        for directory in reversed(dirs):
            os.close(directory)


def inspect(sha: str, old: str, live: str) -> tuple[Path, Path, list]:
    require(os.geteuid() == 0 and socket.gethostname().split(".")[0] ==
            "KMJ-elite", "ROOT_ELITE_ONLY")
    require(SHA_RE.fullmatch(sha) is not None and
            SHA_RE.fullmatch(old) is not None and
            LIVE_RE.fullmatch(live) is not None and sha != old,
            "RELEASE_IDENTITY_INVALID")
    require(exact_link(LIVE, Path("/home/kmjprod/releases") / live),
            "LIVE_RELEASE_DRIFT")
    old_app = RELEASES / old / "apps/platform"
    require(exact_link(SITE, old_app), "STAGE_POINTER_DRIFT")
    require(approved_ref_sha() == sha, "APPROVED_SOURCE_MOVED")
    st_uid = int(fixed(["/usr/bin/id", "-u", STAGE_USER]))
    plan = parent_plan(st_uid)
    require(fixed(["/usr/bin/systemctl", "is-active", "nginx"]) == "active"
            and fixed(["/usr/bin/systemctl", "is-active", "php8.4-fpm"]) == "active",
            "STAGE_SERVICES_INACTIVE")
    require(Path("/run/php/kmjstage-php84-fpm.sock").is_socket(),
            "STAGE_PHP_SOCKET_MISSING")
    st_gid = int(fixed(["/usr/bin/id", "-g", STAGE_USER]))
    data = read_predecessor_env(old_app, st_uid, st_gid)
    failed_fields = staging_env_policy_failures(data)
    # Never call a safely isolated legacy mailer an unresolved blocker.
    # Only fixed policy labels are emitted, never values or secrets.
    unresolved = tuple(field for field in failed_fields if field != "MAIL_MAILER")
    for field in unresolved:
        print("STAGING_ENV_POLICY_" + field + "=BLOCKED")
    require(not unresolved, "PREDECESSOR_STAGING_DATABASE_NOT_ISOLATED")
    if "MAIL_MAILER" in failed_fields:
        print("STAGING_LEGACY_MAILER=REPAIR_CANDIDATE_ONLY")
    require(staging_env_isolated(normalize_candidate_mailer(data)),
            "CANDIDATE_MAILER_REPAIR_UNSAFE")
    require(not (RELEASES / sha).exists() and
            not (RELEASES / sha).is_symlink(),
            "CANDIDATE_ALREADY_PRESENT")
    require(shutil.disk_usage(RELEASES).free > MIN_SPACE,
            "STAGING_DISK_UNAVAILABLE")
    require(lstat_real_dir(SEAL_DIR).st_uid == 0 and
            not lstat_real_dir(SEAL_DIR).st_mode & 0o022,
            "SEAL_DIR_UNTRUSTED")
    require(not (SEAL_DIR / ("main-platform-staging-seal-" + sha + ".sha256")).exists(),
            "SEAL_ALREADY_PRESENT")
    digest_program(protected_root_file(RUNNER))
    return old_app, RELEASES / sha, plan


def restore_metadata(backups: list[bytes]) -> bool:
    # Restore ONLY the three fixed original paths saved by getfacl -p.
    ok = True
    for content in reversed(backups):
        try:
            result = subprocess.run(
                ["/usr/bin/setfacl", "--restore=-"], input=content,
                capture_output=True, timeout=15, check=False)
            ok &= result.returncode == 0
        except (OSError, subprocess.TimeoutExpired):
            ok = False
    return ok


def lock_stage_parents(plan: list, old_app: Path) -> None:
    backups: list[bytes] = []
    for path, *_ in plan:
        backups.append(subprocess.run(
            ["/usr/bin/getfacl", "-p", str(path)], check=True,
            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
            timeout=10).stdout)
    try:
        for path, *_ in plan:
            os.chown(path, 0, 0, follow_symlinks=False)
            os.chmod(path, 0o750, follow_symlinks=False)
            fixed(["/usr/bin/setfacl", "-m",
                   "u:kmjstage:r-x,u:www-data:--x", str(path)])
        require(all(lstat_real_dir(path).st_uid == 0 and
                    not lstat_real_dir(path).st_mode & 0o022 for path in PARENTS),
                "PARENT_LOCK_INCOMPLETE")
        stage_run("/usr/bin/test", "-r", str(old_app / ".env"))
        fixed(["/usr/sbin/runuser", "-u", WEB_USER, "--",
               "/usr/bin/test", "-r", str(old_app / "public/index.php")])
    except (Block, OSError, subprocess.SubprocessError):
        restored = restore_metadata(backups)
        raise Block("STAGE_PARENT_LOCK_FAILED" if restored else
                    "STAGE_PARENT_ROLLBACK_UNVERIFIED") from None


def build_stage(sha: str, old_app: Path, scratch: Path) -> Path:
    tree = scratch / "repo"
    home = scratch / "home"
    home.mkdir(mode=0o700)
    os.chown(home, int(fixed(["/usr/bin/id", "-u", STAGE_USER])),
             int(fixed(["/usr/bin/id", "-g", STAGE_USER])),
             follow_symlinks=False)
    stage_run("/usr/bin/git", "clone", "--quiet", "--depth", "1",
              "--single-branch", "--branch", "staging-approved", "--",
              REMOTE, str(tree), timeout=240, home=home)
    require(stage_run("/usr/bin/git", "-C", str(tree), "rev-parse", "HEAD") ==
            sha, "CLONE_HEAD_MISMATCH")
    app = tree / "apps/platform"
    require((app / "composer.lock").is_file() and
            (app / "package-lock.json").is_file() and
            not (app / ".env").exists(), "APP_TREE_INCOMPLETE")
    # Copy all stage-only credentials byte-for-byte; replace/append ONLY
    # MAIL_MAILER=log in the *new scratch candidate*. Old staging remains
    # unchanged. Re-validate on this second read to reject concurrent drift.
    env = app / ".env"
    uid = int(fixed(["/usr/bin/id", "-u", STAGE_USER]))
    gid = int(fixed(["/usr/bin/id", "-g", STAGE_USER]))
    candidate_env = normalize_candidate_mailer(
        read_predecessor_env(old_app, uid, gid))
    fd = os.open(env, os.O_WRONLY | os.O_CREAT | os.O_EXCL |
                 os.O_NOFOLLOW | os.O_CLOEXEC, 0o600)
    with os.fdopen(fd, "wb") as stream:
        stream.write(candidate_env)
        stream.flush()
        os.fsync(stream.fileno())
    require(env.read_bytes() == candidate_env and
            staging_env_isolated(candidate_env),
            "STAGING_ENV_CANDIDATE_READBACK_FAILED")
    os.chown(env, uid, gid, follow_symlinks=False)
    stage_run("/bin/bash", "-c",
              'set -Eeuo pipefail; cd "$1"; COMPOSER_MEMORY_LIMIT=-1 '
              'composer install --no-dev --no-plugins --no-scripts --no-interaction '
              '--prefer-dist --optimize-autoloader --no-progress --no-ansi; '
              'npm ci --ignore-scripts --no-audit --no-fund; '
              'npm run build; '
              '/usr/bin/php8.4 artisan view:cache --no-ansi',
              "stage-build", str(app), timeout=1800, home=home)
    require((app / "vendor/autoload.php").is_file() and
            (app / "public/build/manifest.json").is_file() and
            any((app / "storage/framework/views").glob("*.php")),
            "STAGE_BUILD_INCOMPLETE")
    require(stage_run("/usr/bin/git", "-C", str(tree),
                      "status", "--porcelain", "--untracked-files=normal") == "",
            "STAGE_SOURCE_DIRTY")
    # Remove generated Node dependencies from this never-live isolated
    # candidate after frontend output is sealed. They are not runtime code.
    deps = app / "node_modules"
    if deps.exists() and deps.is_dir() and not deps.is_symlink():
        shutil.rmtree(deps)
    return tree


def mutable(relative: str) -> bool:
    """Only these Laravel runtime directories may remain stage-user writable."""
    paths = ("apps/platform/storage/app",
             "apps/platform/storage/logs",
             "apps/platform/storage/framework/cache",
             "apps/platform/storage/framework/sessions")
    return any(relative == p or relative.startswith(p + "/") for p in paths)


def freeze_plan(tree: Path, stage_uid: int, stage_gid: int) -> list:
    """Pure metadata plan: strict no-follow type and link validation."""
    paths = []
    for root, subdirs, files in os.walk(tree, followlinks=False):
        rootp = Path(root)
        for name in subdirs + files:
            path = rootp / name
            st = os.lstat(path)
            rel = path.relative_to(tree).as_posix()
            allow_symlink = (rel.startswith("apps/platform/node_modules/")
                             or rel.startswith(".git/"))
            require(stat.S_ISREG(st.st_mode) or stat.S_ISDIR(st.st_mode)
                    or (stat.S_ISLNK(st.st_mode) and allow_symlink),
                    "EXECUTABLE_TREE_SYMLINK_OR_SPECIAL")
            if stat.S_ISLNK(st.st_mode):
                subdirs[:] = [d for d in subdirs if d != name]
                continue
            require(st.st_nlink == 1 if stat.S_ISREG(st.st_mode) else True,
                    "EXECUTABLE_TREE_HARDLINK")
            paths.append((path, rel, st))
    operations = []
    for path, rel, st in reversed(paths):
        isdir = stat.S_ISDIR(st.st_mode)
        if rel == "apps/platform/.env":
            owner, group, mode = 0, stage_gid, 0o640
        elif mutable(rel):
            owner, group = stage_uid, stage_gid
            mode = (0o750 if isdir else 0o640)
        elif (rel in {"apps/platform/storage",
                      "apps/platform/storage/framework",
                      "apps/platform/storage/framework/views"} or
              rel.startswith("apps/platform/storage/framework/views/")):
            # Existing guarded tree digest requires 0755 immutable Blade
            # parent chain and world-readable compiled PHP views.
            owner, group = 0, 0
            mode = (0o755 if isdir else 0o444)
        else:
            # Private source is accessible to PHP's staging group, NOT to
            # the untrusted www-data worker or other VPS users.
            owner, group = 0, stage_gid
            mode = (0o750 if isdir else
                    (0o550 if st.st_mode & 0o111 else 0o440))
        operations.append((path, rel, owner, group, mode))
    return operations


def freeze(tree: Path, stage_uid: int, stage_gid: int) -> None:
    """Stage-user cannot traverse tree; apply no-follow root metadata freeze."""
    for path, _rel, owner, group, mode in freeze_plan(tree, stage_uid, stage_gid):
        os.chown(path, owner, group, follow_symlinks=False)
        os.chmod(path, mode, follow_symlinks=False)
    os.chown(tree, 0, stage_gid, follow_symlinks=False)
    os.chmod(tree, 0o750, follow_symlinks=False)
    # www-data needs only public assets, never the private source or .env.
    for ancestor in (tree, tree / "apps", tree / "apps/platform"):
        fixed(["/usr/bin/setfacl", "-m", "u:www-data:--x", str(ancestor)])
    fixed(["/usr/bin/setfacl", "-R", "-m", "u:www-data:rX",
           str(tree / "apps/platform/public")], timeout=120)
    # The entire writable storage subtrees must be children of root-owned
    # storage parents, not a way to replace sealed compiled views.
    views = tree / "apps/platform/storage/framework/views"
    require(views.is_dir() and views.stat().st_uid == 0 and
            not views.stat().st_mode & 0o022, "VIEWS_NOT_FROZEN")


def seal_sha(app: Path) -> str:
    script = digest_program(protected_root_file(RUNNER))
    output = fixed(["/usr/bin/python3", "-I", "-c", script, str(app)],
                   timeout=240)
    require(re.fullmatch(r"OK [a-f0-9]{64}", output) is not None,
            "ROOT_STAGING_TREE_SEAL_FAILED")
    return output[3:]


def file_stamp(st: os.stat_result) -> tuple:
    return (st.st_dev, st.st_ino, st.st_mode, st.st_uid, st.st_gid,
            st.st_nlink, st.st_size, st.st_mtime_ns, st.st_ctime_ns)


def copy_compiled_views(source: Path, destination: Path, producer_uid: int) -> int:
    """Copy a revoked producer's bounded snapshot, never following generated links.

    The caller owns both parent directories. Production calls this as root;
    tests can exercise the same descriptor checks in private temporary files.
    """
    require(lstat_real_dir(source).st_uid == producer_uid,
            "COMPILED_SOURCE_OWNER")
    target = lstat_real_dir(destination)
    require(target.st_uid == os.geteuid() and not target.st_mode & 0o077
            and not list(destination.iterdir()), "COMPILED_TARGET_UNSAFE")
    names = sorted(os.listdir(source))
    require(1 <= len(names) <= 1000, "COMPILED_VIEW_COUNT")
    # Only the two fixed Inertia inline raw templates may accompany compiled PHP.
    require(sum(name.endswith(".blade.php") for name in names) <= 2,
            "COMPILED_INLINE_COUNT")
    total = 0
    for name in names:
        require(re.fullmatch(r"[a-f0-9]{32}(?:\.blade)?\.php", name) is not None,
                "COMPILED_VIEW_NAME")
        path = source / name
        before = os.lstat(path)
        fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC)
        with os.fdopen(fd, "rb") as stream:
            opened = os.fstat(stream.fileno())
            require(stat.S_ISREG(opened.st_mode) and opened.st_uid == producer_uid
                    and opened.st_nlink == 1 and not opened.st_mode & 0o022
                    and 0 < opened.st_size <= 4 * 1024 * 1024,
                    "COMPILED_VIEW_METADATA")
            data = stream.read(4 * 1024 * 1024 + 1)
            require(len(data) == opened.st_size
                    and file_stamp(before) == file_stamp(opened)
                    == file_stamp(os.fstat(stream.fileno())) == file_stamp(os.lstat(path)),
                    "COMPILED_VIEW_DRIFT")
        total += len(data)
        require(total <= 64 * 1024 * 1024, "COMPILED_VIEW_BYTES")
        out_fd = os.open(destination / name,
                         os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW | os.O_CLOEXEC,
                         0o400)
        with os.fdopen(out_fd, "wb") as output:
            output.write(data)
            output.flush()
            os.fchmod(output.fileno(), 0o444)
            # Equal or older cache mtimes cause Laravel to attempt a runtime write.
            os.utime(output.fileno(), ns=(opened.st_mtime_ns, opened.st_mtime_ns))
            os.fsync(output.fileno())
    require(sorted(os.listdir(source)) == names, "COMPILED_VIEW_LIST_DRIFT")
    return len(names)


def exchange_view_directories(first: Path, second: Path) -> None:
    for path in (first, second):
        st = lstat_real_dir(path)
        require(st.st_uid == 0 and stat.S_IMODE(st.st_mode) == 0o755,
                "VIEW_EXCHANGE_DIRECTORY_UNTRUSTED")
    libc = ctypes.CDLL(None, use_errno=True)
    exchange = getattr(libc, "renameat2", None)
    require(exchange is not None, "ATOMIC_EXCHANGE_UNAVAILABLE")
    exchange.argtypes = [ctypes.c_int, ctypes.c_char_p, ctypes.c_int,
                         ctypes.c_char_p, ctypes.c_uint]
    exchange.restype = ctypes.c_int
    require(exchange(-100, os.fsencode(first), -100, os.fsencode(second), 2) == 0,
            "VIEW_EXCHANGE_FAILED")


def copy_view_marker(views: Path, destination: Path) -> None:
    """Preserve the tracked cache marker, not arbitrary producer-generated names."""
    source = views / ".gitignore"
    require(os.path.lexists(source), "VIEW_MARKER_MISSING")
    before = os.lstat(source)
    fd = os.open(source, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC)
    with os.fdopen(fd, "rb") as stream:
        opened = os.fstat(stream.fileno())
        require(stat.S_ISREG(opened.st_mode) and opened.st_uid == 0
                and opened.st_nlink == 1 and stat.S_IMODE(opened.st_mode) == 0o444
                and opened.st_size == 14, "VIEW_MARKER_NOT_FROZEN")
        data = stream.read(15)
        require(data == b"*\n!.gitignore\n" and file_stamp(before) == file_stamp(opened)
                == file_stamp(os.fstat(stream.fileno())) == file_stamp(os.lstat(source)),
                "VIEW_MARKER_DRIFT")
    fd = os.open(destination / ".gitignore",
                 os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW | os.O_CLOEXEC, 0o400)
    with os.fdopen(fd, "wb") as output:
        output.write(data)
        output.flush()
        os.fchmod(output.fileno(), 0o444)
        os.utime(output.fileno(), ns=(opened.st_mtime_ns, opened.st_mtime_ns))
        os.fsync(output.fileno())


def finalize_view_cache(candidate: Path, stage_uid: int, stage_gid: int,
                        original_digest: str) -> str:
    """Keep the published candidate unsealed until its final-path HTML works."""
    app = candidate / "apps/platform"
    helper = candidate / "scripts/operations/prepare-staging-blade-cache.php"
    helper_stat = os.lstat(helper)
    require(stat.S_ISREG(helper_stat.st_mode) and helper_stat.st_uid == 0
            and helper_stat.st_nlink == 1 and not helper_stat.st_mode & 0o022,
            "BLADE_HELPER_NOT_FROZEN")
    views = app / "storage/framework/views"
    scratch = Path(tempfile.mkdtemp(prefix=".kmj-stage-views-", dir=RELEASES))
    swapped = False
    complete = False
    original = None
    try:
        os.chown(scratch, 0, stage_gid, follow_symlinks=False)
        os.chmod(scratch, 0o710, follow_symlinks=False)
        compiled = scratch / "compiled"
        compiled.mkdir(mode=0o700)
        os.chown(compiled, stage_uid, stage_gid, follow_symlinks=False)
        command = ("/usr/bin/env", "-u", "VIEW_COMPILED_PATH",
                   "/usr/bin/php8.4", "-d", "display_errors=0", "-d", "log_errors=0",
                   str(helper))
        require(stage_run(*command, "compile", str(app), str(compiled), timeout=240)
                == "STAGING_BLADE_COMPILE=PASS", "FINAL_PATH_VIEW_COMPILE_FAILED")
        # Revoke traversal before privileged reads; the producer never owns its parent.
        os.chmod(scratch, 0o700, follow_symlinks=False)
        original = scratch / "frozen"
        original.mkdir(mode=0o700)
        copy_compiled_views(compiled, original, stage_uid)
        copy_view_marker(views, original)
        os.chmod(original, 0o755, follow_symlinks=False)
        # Compilation must not alter any other immutable executable or configuration.
        require(seal_sha(app) == original_digest, "SOURCE_CHANGED_DURING_VIEW_COMPILE")
        exchange_view_directories(views, original)
        swapped = True
        installed_digest = seal_sha(app)
        expected = "\n".join("STAGING_BLADE_" + kind + "=PASS"
                             for kind in ("HEALTH", "FIXTURE", "ERROR", "INERTIA"))
        require(stage_run(*command, "probe", str(app), "all", timeout=90) == expected,
                "FINAL_PATH_HTML_PROBE_FAILED")
        require(seal_sha(app) == installed_digest, "SOURCE_CHANGED_DURING_HTML_PROBE")
        print("STAGING_FINAL_PATH_HTML=PASS")
        complete = True
        return installed_digest
    except BaseException:
        if swapped:
            exchange_view_directories(views, original)
            require(seal_sha(app) == original_digest, "VIEW_CACHE_ROLLBACK_UNVERIFIED")
            swapped = False
        raise
    finally:
        # Only this invocation's private generated views; never customer storage.
        if (complete or not swapped) and scratch.is_dir() and not scratch.is_symlink():
            os.chmod(scratch, 0o700, follow_symlinks=False)
            shutil.rmtree(scratch)
        elif swapped:
            print("STAGING_VIEW_CACHE_RECOVERY=RETAINED_NO_SEAL")


def publish_noclobber(source: Path, destination: Path) -> None:
    libc = ctypes.CDLL(None, use_errno=True)
    f = getattr(libc, "renameat2", None)
    require(f is not None, "ATOMIC_NOCLOBBER_UNAVAILABLE")
    f.argtypes = [ctypes.c_int, ctypes.c_char_p, ctypes.c_int,
                  ctypes.c_char_p, ctypes.c_uint]
    f.restype = ctypes.c_int
    require(f(-100, os.fsencode(source), -100,
              os.fsencode(destination), 1) == 0, "CANDIDATE_PUBLISH_CONFLICT")


def run(argv: list[str]) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument("--inspect", action="store_true")
    mode.add_argument("--prepare", action="store_true")
    parser.add_argument("sha")
    parser.add_argument("stage_current_sha")
    parser.add_argument("live_release")
    parser.add_argument("confirmation", nargs="?", default="")
    a = parser.parse_args(argv)
    a.mode = "--inspect" if a.inspect else "--prepare"
    require((a.mode == "--inspect" and a.confirmation == "") or
            (a.mode == "--prepare" and a.confirmation == "OWNER_STAGE_PREPARE"),
            "EXPLICIT_OWNER_CONFIRMATION_REQUIRED")
    old, candidate, parent_status = inspect(
        a.sha, a.stage_current_sha, a.live_release)
    print("STAGE_SOURCE_APPROVED_SHA=PASS")
    print("STAGE_PARENT_ROOT_LOCK=" +
          ("READY" if all(uid == 0 for _p, uid, _g, _m in parent_status)
           else "REQUIRED_EXPLICIT_OWNER_PREPARE"))
    print("STAGE_CANDIDATE=ABSENT_READY_FOR_ISOLATED_BUILD")
    if a.mode == "--inspect":
        print("STAGE_PREPARE=INSPECT_PASS_NO_CHANGES")
        print("PRODUCTION_SWITCH=NOT_ATTEMPTED")
        return 0

    # Untrusted sticky lock directory: never open through a symlink, never
    # truncate or chmod a pre-existing inode.
    lock_path = "/run/lock/kmj-stage-root-prepare.lock"
    lock_fd = os.open(lock_path, os.O_RDWR | os.O_CREAT |
                      os.O_NOFOLLOW | os.O_CLOEXEC, 0o600)
    with os.fdopen(lock_fd, "r+b", buffering=0) as lock:
        st = os.fstat(lock.fileno())
        require(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and
                st.st_nlink == 1 and stat.S_IMODE(st.st_mode) == 0o600,
                "STAGE_PREPARE_LOCK_INVALID")
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        # Recheck after acquiring lock to avoid changing staging after drift.
        old, candidate, parent_status = inspect(
            a.sha, a.stage_current_sha, a.live_release)
        lock_stage_parents(parent_status, old)
        scratch = Path(tempfile.mkdtemp(prefix=".kmj-stage-root-" + a.sha[:12] + "-",
                                        dir=RELEASES))
        stage_uid = int(fixed(["/usr/bin/id", "-u", STAGE_USER]))
        stage_gid = int(fixed(["/usr/bin/id", "-g", STAGE_USER]))
        try:
            os.chown(scratch, stage_uid, stage_gid, follow_symlinks=False)
            os.chmod(scratch, 0o700, follow_symlinks=False)
            tree = build_stage(a.sha, old, scratch)
            # Stage UID must lose scratch-parent write access BEFORE the
            # root-owned freeze; otherwise it could swap the final tree by
            # renaming a root-owned child from its stage-owned parent.
            os.chown(scratch, 0, 0, follow_symlinks=False)
            os.chmod(scratch, 0o700, follow_symlinks=False)
            os.chown(tree, 0, 0, follow_symlinks=False)
            os.chmod(tree, 0o700, follow_symlinks=False)
            freeze(tree, stage_uid, stage_gid)
            app = tree / "apps/platform"
            digest = seal_sha(app)
            require(exact_link(SITE, old) and exact_link(
                    LIVE, Path("/home/kmjprod/releases") / a.live_release),
                    "POINTER_DRIFT_DURING_PREPARE")
            require(approved_ref_sha() == a.sha, "APPROVED_REF_DRIFT")
            # Rename only after root has frozen the entire candidate tree.
            publish_noclobber(tree, candidate)
            final_digest = seal_sha(candidate / "apps/platform")
            require(final_digest == digest, "PUBLISHED_CANDIDATE_DRIFT")
            stage_run("/usr/bin/test", "-r", str(candidate / "apps/platform/.env"))
            fixed(["/usr/sbin/runuser", "-u", WEB_USER, "--", "/usr/bin/test",
                   "-r", str(candidate / "apps/platform/public/index.php")])
            # Enforce web-user denial of the root-sealed application .env.
            readable = subprocess.run(
                ["/usr/sbin/runuser", "-u", WEB_USER, "--", "/usr/bin/test",
                 "-r", str(candidate / "apps/platform/.env")],
                env=ENV, timeout=10, capture_output=True, check=False)
            require(readable.returncode == 1, "WEB_ENV_EXPOSED")
            digest = finalize_view_cache(candidate, stage_uid, stage_gid, digest)
            require(exact_link(SITE, old) and exact_link(
                    LIVE, Path("/home/kmjprod/releases") / a.live_release),
                    "POINTER_DRIFT_DURING_HTML_PROBE")
            require(approved_ref_sha() == a.sha, "APPROVED_REF_DRIFT_AFTER_HTML_PROBE")
            seal_path = SEAL_DIR / (
                "main-platform-staging-seal-" + a.sha + ".sha256")
            fd = os.open(seal_path, os.O_WRONLY | os.O_CREAT | os.O_EXCL |
                         os.O_NOFOLLOW | os.O_CLOEXEC, 0o644)
            with os.fdopen(fd, "w", encoding="ascii") as output:
                output.write(digest + "\n")
                output.flush()
                os.fsync(output.fileno())
            print("STAGING_CANDIDATE=ROOT_OWNED_SEALED_PASS")
            print("STAGING_CANDIDATE_MAILER=LOG_NO_EXTERNAL_SEND")
            print("STAGING_SOURCE_SHA=" + a.sha)
            print("STAGING_STORAGE_CONTINUITY=NOT_ATTESTED")
            print("STAGING_ROLLBACK=NOT_ATTESTED")
            print("STAGING_PROTECTED_APPROVAL=NOT_CREATED")
            print("STAGING_POINTER=UNCHANGED")
            print("PRODUCTION_POINTER=UNCHANGED")
            print("STAGE_ROOT_PREPARE=PASS")
            return 0
        finally:
            if scratch.is_dir() and not scratch.is_symlink():
                shutil.rmtree(scratch)


if __name__ == "__main__":
    try:
        raise SystemExit(run(sys.argv[1:]))
    except (Block, OSError, ValueError, subprocess.SubprocessError) as exc:
        code = str(exc) if isinstance(exc, Block) else "OPERATOR_FAILURE"
        print("STAGE_ROOT_PREPARE=BLOCKED_" + code)
        print("PRODUCTION_SWITCH=NOT_ATTEMPTED")
        print("STAGING_APPROVAL_MUTATION=NONE")
        raise SystemExit(2)
