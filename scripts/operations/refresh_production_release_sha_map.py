"""Root-only map refresh for an already protected candidate; never deploys.

Run from the reviewed Elite prepare lane, not the read-only autopublish
sandbox. Existing backend header configuration is a prerequisite.
"""
import fcntl
import importlib.util
import os
from pathlib import Path
import re
import socket
import stat
import subprocess
import sys
import tempfile
import time


MAP = Path("/etc/nginx/conf.d/kmj-production-release-sha.conf")
GATE = Path("/opt/kmj-main-platform-autopublish/main_platform_autopublish_gate.py")
NGINX = "/usr/sbin/nginx"
STATE = Path("/var/lib/kmj-main-platform/production-sha-map")
PRODUCTION_LOCK = Path("/run/lock/kmj-main-platform-production-release.lock")

def protected(path):
    for p in path.parents:
        s = p.lstat()
        if not stat.S_ISDIR(s.st_mode) or s.st_uid != 0 or s.st_mode & 0o022:
            raise ValueError("BLOCKED_PARENT")
    s = path.lstat()
    if not stat.S_ISREG(s.st_mode) or s.st_uid != 0 or s.st_nlink != 1 or s.st_mode & 0o022:
        raise ValueError("BLOCKED_FILE")
    return s

def read_map(path):
    before = protected(path)
    if before.st_size > 1024:
        raise ValueError("BLOCKED_MAP_SIZE")
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC)
    with os.fdopen(fd, "rb") as handle:
        current = os.fstat(handle.fileno())
        data = handle.read(1025)
        if (current.st_dev, current.st_ino, current.st_mtime_ns, current.st_size) != (
                before.st_dev, before.st_ino, before.st_mtime_ns, before.st_size):
            raise ValueError("BLOCKED_MAP_RACE")
        if len(data) != before.st_size:
            raise ValueError("BLOCKED_MAP_SIZE")
    return data.decode("ascii"), stat.S_IMODE(before.st_mode)

def replace(path, content, mode):
    fd, name = tempfile.mkstemp(prefix=".kmj-map-", dir=path.parent)
    try:
        with os.fdopen(fd, "wb") as handle:
            os.fchmod(handle.fileno(), mode)
            handle.write(content.encode("ascii"))
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(name, path)
        parent = os.open(path.parent, os.O_DIRECTORY | os.O_CLOEXEC)
        try:
            os.fsync(parent)
        finally:
            os.close(parent)
    finally:
        if os.path.lexists(name):
            os.unlink(name)

def command(*args):
    subprocess.run(args, cwd="/", env={"PATH":"/usr/sbin:/usr/bin:/sbin:/bin","LANG":"C"},
                   check=True, timeout=45)

def transaction(old, new, unchanged, write, validate, reload, witness):
    """Testable bounded transaction; never reports PASS on failed rollback."""
    if not unchanged() or not witness():
        raise ValueError("BLOCKED_PREVIOUS_LIVE_WITNESS")
    validate()
    if old == new:
        return "MAP_ALREADY_READY"
    try:
        write(new)
        validate()
        reload()
        if not unchanged() or not witness():
            raise ValueError("BLOCKED_POST_MAP_WITNESS")
    except BaseException:
        write(old)
        validate()
        reload()
        if not unchanged() or not witness():
            raise RuntimeError("BLOCKED_MAP_ROLLBACK_WITNESS")
        raise
    return "MAP_REFRESHED"

def load_module(name, path):
    protected(path)
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

def acquire_lock(path):
    parent = path.parent.lstat()
    if (not stat.S_ISDIR(parent.st_mode) or parent.st_uid != 0
            or ((parent.st_mode & 0o022) and stat.S_IMODE(parent.st_mode) != 0o1777)):
        raise ValueError("BLOCKED_LOCK_PARENT")
    fd = os.open(path, os.O_RDWR | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK)
    try:
        info = os.fstat(fd)
        if (not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_nlink != 1
                or stat.S_IMODE(info.st_mode) != 0o600):
            raise ValueError("BLOCKED_LOCK")
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        after = path.lstat()
        if (not stat.S_ISREG(after.st_mode) or after.st_uid != 0
                or after.st_nlink != 1 or stat.S_IMODE(after.st_mode) != 0o600
                or (info.st_dev, info.st_ino) != (after.st_dev, after.st_ino)):
            raise ValueError("BLOCKED_LOCK_RACE")
        return fd
    except BaseException:
        os.close(fd)
        raise


def discover_current_sha(gate, live):
    """Recover only the full SHA of the exact canonical live release.

    The directory suffix alone is never evidence. Use the existing hardened
    unprivileged Git execution path and the full candidate verifier.
    """
    if not isinstance(live, str) or not gate.RELEASE_RE.fullmatch(live):
        raise ValueError("BLOCKED_CURRENT_RELEASE")
    folder = gate.RELEASES / live
    git = ["/usr/sbin/runuser", "-u", "kmjprod", "--", "/usr/bin/git",
           "--no-optional-locks", "-c", "core.fsmonitor=false",
           "-c", "core.untrackedCache=false", "-C", str(folder),
           "rev-parse", "--verify", "HEAD"]
    sha = gate.fixed_run(git)
    if (not gate.SHA_RE.fullmatch(sha) or live != "platform-" + sha[:12]
            or gate.candidate_sha(sha) != sha):
        raise ValueError("BLOCKED_CURRENT_GIT_IDENTITY")
    return sha


def http_identity(response):
    """One HTTP 200 response: exact SHA, empty (missing header), or None (bad)."""
    if not isinstance(response, str):
        return None
    lines = response.splitlines()
    if not lines or lines[-1] != "KMJ_HTTP_STATUS=200":
        return None
    statuses = [line for line in lines if line.startswith("HTTP/")]
    if len(statuses) != 1 or not re.fullmatch(
            r"HTTP/(?:1[.]0|1[.]1|2|3) 200(?: .*)?", statuses[0]):
        return None
    values = [line.split(":", 1)[1].strip() for line in lines
              if line.lower().startswith("x-kmj-deploy-sha:")]
    if not values:
        return ""
    if len(values) != 1 or not re.fullmatch(r"[a-f0-9]{40}", values[0]):
        return None
    return values[0]


def local_https_response(gate):
    return gate.fixed_run([
        "/usr/bin/curl", "--proto", "=https", "--noproxy", "*", "--silent",
        "--show-error", "--connect-timeout", "5", "--max-time", "15",
        "--max-redirs", "0", "--resolve", "kmjtechno.com:443:127.0.0.1",
        "--dump-header", "-", "--output", "/dev/null", "--write-out",
        "KMJ_HTTP_STATUS=%{http_code}", gate.URL,
    ], timeout=20)


def assert_nginx_binding(config, map_path, live_root):
    # Read config in memory only; never print a raw Nginx dump.
    if "# configuration file " + str(map_path) + ":" not in config:
        raise ValueError("BLOCKED_NGINX_MAP_NOT_LOADED")
    if not re.search(r"add_header\s+X-KMJ-Deploy-SHA\s+"
                     r"\$kmj_production_release_sha(?:\s+always)?\s*;",
                     config, re.I):
        raise ValueError("BLOCKED_NGINX_SHA_HEADER")
    roots = re.findall(r"(?m)^\s*root\s+([^;\n]+);", config)
    if not any(Path(v.strip().strip('"')).resolve() == live_root
               for v in roots if v.strip().startswith("/")):
        raise ValueError("BLOCKED_NGINX_LIVE_ROOT")


def read_nginx_config():
    result = subprocess.run(
        [NGINX, "-T"], cwd="/",
        env={"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LANG": "C"},
        capture_output=True, text=True, check=True, timeout=45)
    return result.stdout


def recovery_witness(old, new, read, probe, current_sha, sleep=time.sleep):
    """Never accept a wrong/duplicate SHA as a missing header.

    Before the repair (and after any rollback), both HTTPS witnesses must
    reproduce the healthy missing-header baseline. After the repair, both
    must identify the exact verified current SHA. Only transient absence
    during reload may be retried.
    """
    actual = read()
    if actual == old:
        return probe() == ("", "")
    if actual != new:
        return False
    for attempt in range(3):
        pair = probe()
        if pair == (current_sha, current_sha):
            return True
        if any(value not in ("", current_sha) for value in pair):
            return False
        if attempt < 2:
            sleep(1)
    return False


def main():
    if os.geteuid() != 0 or socket.gethostname().split(".")[0] != "KMJ-elite":
        raise ValueError("BLOCKED_HOST")
    if len(sys.argv) != 2 or sys.argv[1] not in ("--inspect", "--apply"):
        raise ValueError("BLOCKED_MODE")
    gate = load_module("installed_gate", GATE)
    planner = load_module("production_release_sha_map", Path(__file__).absolute().with_name("production_release_sha_map.py"))
    fd = acquire_lock(gate.LOCK)
    production_fd = None
    try:
        approval = gate.protected_json(gate.APPROVAL)
        if not isinstance(approval, dict) or set(approval) != gate.APPROVAL_KEYS:
            raise ValueError("BLOCKED_APPROVAL")
        target = approval.get("approvedSha")
        if not isinstance(target, str) or not gate.SHA_RE.fullmatch(target):
            raise ValueError("BLOCKED_SHA")
        live = gate.live_release()
        if live == "platform-" + target[:12]:
            old, _ = read_map(MAP)
            if (target not in planner.parse_existing(old) or gate.candidate_sha(target) != target
                    or not gate.exact_https_sha_ok(gate.public_https_response(), target)):
                raise ValueError("BLOCKED_ALREADY_LIVE_MAP")
            print("PRODUCTION_SHA_MAP=ALREADY_LIVE_VERIFIED")
            return
        if (approval.get("expectedCurrentRelease") != live
                or approval.get("backupVerified") is not True
                or approval.get("rollbackVerified") is not True
                or gate.remote_sha() != target):
            raise ValueError("BLOCKED_APPROVAL_IDENTITY")
        old, mode = read_map(MAP)
        current = [s for s in planner.parse_existing(old) if live == "platform-" + s[:12]]
        if len(current) > 1:
            raise ValueError("BLOCKED_CURRENT_MAP")
        recovering = not current
        if recovering:
            # A separate release controller may have advanced LIVE while
            # leaving a canonical but obsolete map. Never relax the normal
            # exact-SHA witness; use this narrowly bounded repair transaction.
            production_fd = acquire_lock(PRODUCTION_LOCK)
            if (gate.live_release() != live or gate.protected_json(gate.APPROVAL) != approval
                    or gate.remote_sha() != target or read_map(MAP) != (old, mode)):
                raise ValueError("BLOCKED_RECOVERY_DRIFT")
            current_sha = discover_current_sha(gate, live)
            if gate.candidate_sha(target) != target:
                raise ValueError("BLOCKED_MAP_UNVERIFIED_RELEASE")
            live_root = gate.RELEASES / live / "apps/platform/public"
            if not live_root.is_dir() or live_root.resolve(strict=True) != live_root:
                raise ValueError("BLOCKED_LIVE_ROOT")
            assert_nginx_binding(read_nginx_config(), MAP, live_root)
            new = planner.render((current_sha, target))
            if set(planner.parse_existing(new)) != {current_sha, target}:
                raise ValueError("BLOCKED_RECOVERY_MAP")
            def probe():
                return (http_identity(local_https_response(gate)),
                        http_identity(gate.public_https_response()))
            def witness():
                return recovery_witness(old, new, lambda: read_map(MAP)[0],
                                        probe, current_sha)
            if not witness():
                raise ValueError("BLOCKED_RECOVERY_BASELINE")
            print("MAP_MISSING_CURRENT_RECOVERY=QUALIFIED")
        else:
            current_sha = current[0]
            new = planner.plan(old, current_sha, target, gate.candidate_sha)
            def witness():
                return gate.exact_https_sha_ok(gate.public_https_response(), current_sha)
        if sys.argv == [sys.argv[0], "--inspect"]:
            if not witness():
                raise ValueError("BLOCKED_PREVIOUS_LIVE_WITNESS")
            print("MAP_PREFLIGHT=PASS")
            return
        if sys.argv != [sys.argv[0], "--apply"]:
            raise ValueError("BLOCKED_MODE")
        state = STATE.lstat()
        if (not stat.S_ISDIR(state.st_mode) or state.st_uid != 0 or state.st_mode & 0o077):
            raise ValueError("BLOCKED_STATE_DIR")
        for parent in STATE.parents:
            info = parent.lstat()
            if not stat.S_ISDIR(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o022:
                raise ValueError("BLOCKED_STATE_PARENT")
        backup = Path(tempfile.mkdtemp(prefix="previous-", dir=STATE))
        with (backup / "previous.conf").open("x", encoding="ascii") as handle:
            handle.write(old)
            handle.flush()
            os.fsync(handle.fileno())
        bfd = os.open(backup, os.O_DIRECTORY | os.O_CLOEXEC)
        try:
            os.fsync(bfd)
        finally:
            os.close(bfd)
        print("MAP_BACKUP=" + str(backup))
        def unchanged():
            return (gate.live_release() == live and gate.protected_json(gate.APPROVAL) == approval)
        def write(data):
            actual, actual_mode = read_map(MAP)
            if actual not in (old, new) or actual_mode != mode:
                raise ValueError("BLOCKED_MAP_WRITE_DRIFT")
            replace(MAP, data, mode)
        result = transaction(old, new, unchanged,
                             write,
                             lambda: command(NGINX, "-t"),
                             lambda: command("/usr/bin/systemctl", "reload", "nginx"),
                             witness)
        if recovering:
            print("MAP_MISSING_CURRENT_RECOVERY=PASS")
        print("PRODUCTION_SHA_MAP=" + result)
        print("PRODUCTION_ACTIVATION=NOT_ATTEMPTED")
    finally:
        if production_fd is not None:
            os.close(production_fd)
        os.close(fd)

if __name__ == "__main__":
    try:
        main()
    except (OSError, ValueError, RuntimeError, subprocess.SubprocessError) as exc:
        code = str(exc) if isinstance(exc, (ValueError, RuntimeError)) else ""
        if not re.fullmatch(r"BLOCKED_[A-Z0-9_]{1,80}", code):
            code = type(exc).__name__
        print("PRODUCTION_SHA_MAP=BLOCKED:" + code)
        raise SystemExit(2)
