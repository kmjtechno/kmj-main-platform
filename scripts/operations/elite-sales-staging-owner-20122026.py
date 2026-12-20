#!/usr/bin/env python3
"""Interactive owner tool for one KMJ-elite staging release only.

Adapted from kmj-codebridge at 5991424666cf67001ea75b8cb40fce1b53ae157c
scripts/production/owner_main_platform_staging_approval_e1f9287d.py.
No default approval, no switches, no releases or production DB access.
The stage preparation mode can bind existing stage storage over a disposable
scaffold, dump the existing stage DB and run one exact additive migration there.
Owner attestations are read ONLY from the interactive terminal after checks.
"""
import fcntl
import importlib.util
from pathlib import Path
import subprocess
import tempfile
import hashlib
import json
import os
import re
import socket
import stat
import sys
import time

APPROVED = "54eb663e241ebf209dd354015be7720c8b5b5d39"
SHORT = APPROVED[:12]
EXPECTED_STAGE = "3b0736e621a483ae1d1627bc0ed2357246e3cfdb"
LIVE_RELEASE = "platform-3b0736e621a4"
RUNNER_SHA = "27f4c1734b15f886f761f60e37b6db9ddc5922737159a1c6089ad081b3b96477"
UNIT_SHA = "21e8566433cfbb7c86864844df68295fb1dd420b87ec21aa541a35a1656c9919"

RUNNER = "/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh"
UNIT = "/etc/systemd/system/kmj-main-platform-staging-deploy.service"
APPROVAL = "/etc/kmj-codebridge/main-platform-staging-approval.json"
SEAL = "/etc/kmj-codebridge/main-platform-staging-seal-" + APPROVED + ".sha256"
STAGE_LINK = "/home/kmjstage/htdocs/staging.kmjtechno.com"
STAGE_RELEASES = "/home/kmjstage/releases"
PROD_LINK = "/home/kmjprod/current"
WITNESS = "/var/backups/kmj-platform/pre-deploy-" + SHORT + ".json"
ARCHIVE = "/var/backups/kmj-platform/pre-deploy-" + SHORT + ".tar.gz"
BACKUP_DIR = "/root"

FLAGS = ("--attest-backup", "--attest-rollback", "--attest-storage", "--attest-zero-cost")
SHA40 = re.compile(r"[a-f0-9]{40}\Z")
SHA64 = re.compile(r"[a-f0-9]{64}\Z")


class Blocked(Exception):
    pass


def require(ok, code):
    if not ok:
        raise Blocked(code)


def parse_args(argv):
    """Returns (apply, attested). Any unknown/partial combination is blocked."""
    known = {"--apply", *FLAGS}
    seen = set(argv)
    require(len(argv) == len(seen) and seen <= known, "UNKNOWN_OR_DUPLICATE_ARGUMENT")
    flags = seen & set(FLAGS)
    if "--apply" in seen:
        require(flags == set(FLAGS), "APPLY_REQUIRES_ALL_FOUR_ATTEST_FLAGS")
        return True, True
    require(not flags, "ATTEST_FLAGS_REQUIRE_APPLY")
    return False, False


def build_approval(expected_current, attested):
    require(SHA40.match(expected_current) is not None and expected_current != APPROVED, "EXPECTED_CURRENT_INVALID")
    flag = bool(attested)
    return {
        "schema": "kmj.main-platform.staging-approval.v1",
        "approvedSha": APPROVED,
        "expectedCurrentSha": expected_current,
        "expectedProductionRelease": LIVE_RELEASE,
        "runnerSha256": RUNNER_SHA,
        "unitSha256": UNIT_SHA,
        "backupVerified": flag,
        "rollbackVerified": flag,
        "storageVerified": flag,
        "zeroAdditionalCostVerified": flag,
    }


def render(record):
    return (json.dumps(record, indent=2, sort_keys=True) + "\n").encode("ascii")


def check_witness(witness_bytes, archive_sha256):
    """Pure: the root-only witness must bind this exact SHA, the live release and the archive digest."""
    try:
        record = json.loads(witness_bytes.decode("utf-8"), object_pairs_hook=_unique)
    except (ValueError, UnicodeError, Blocked):
        raise Blocked("WITNESS_UNREADABLE") from None
    require(isinstance(record, dict) and set(record) == {"approvedSha", "currentRelease", "backupSha256"}, "WITNESS_KEYS")
    require(record["approvedSha"] == APPROVED, "WITNESS_SHA_MISMATCH")
    require(record["currentRelease"] == LIVE_RELEASE, "WITNESS_RELEASE_MISMATCH")
    require(isinstance(record["backupSha256"], str) and SHA64.match(record["backupSha256"]) is not None, "WITNESS_DIGEST_FORMAT")
    require(record["backupSha256"] == archive_sha256, "WITNESS_ARCHIVE_DIGEST_MISMATCH")


def _unique(pairs):
    out = {}
    for key, value in pairs:
        require(key not in out, "DUPLICATE_KEY")
        out[key] = value
    return out


def root_regular(path, maximum, private=False):
    """Open without following links; root-owned single-link regular file, not group/other writable."""
    try:
        fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK)
    except OSError:
        raise Blocked("FILE_MISSING_OR_LINK:" + os.path.basename(path)) from None
    try:
        st = os.fstat(fd)
        mask = 0o077 if private else 0o022
        require(
            stat.S_ISREG(st.st_mode) and st.st_uid == 0 and st.st_nlink == 1
            and not st.st_mode & mask and 0 < st.st_size <= maximum,
            "FILE_UNSAFE:" + os.path.basename(path),
        )
        h = hashlib.sha256()
        chunks = []
        with os.fdopen(os.dup(fd), "rb") as src:
            while True:
                data = src.read(1024 * 1024)
                if not data:
                    break
                h.update(data)
                if len(chunks) < 8:
                    chunks.append(data)
        return h.hexdigest(), b"".join(chunks) if st.st_size <= 1024 * 1024 else b""
    finally:
        os.close(fd)


def root_dir(path):
    path = os.fspath(path)
    try:
        st = os.lstat(path)
    except OSError:
        raise Blocked("DIR_MISSING:" + path) from None
    require(stat.S_ISDIR(st.st_mode) and st.st_uid == 0 and not st.st_mode & 0o022, "DIR_UNSAFE:" + path)


def inspect_host():
    require(getattr(os, "geteuid", lambda: 1)() == 0, "NOT_ROOT")
    require(socket.gethostname().split(".")[0].lower() == "kmj-elite", "WRONG_HOST")
    # Live production must still be exactly the pinned predecessor.
    require(os.path.realpath(PROD_LINK) == "/home/kmjprod/releases/" + LIVE_RELEASE, "LIVE_RELEASE_MISMATCH")
    # Current staging pointer is the expected-current of the approval.
    require(os.path.islink(STAGE_LINK), "STAGING_POINTER_MISSING")
    target = os.path.realpath(STAGE_LINK)
    m = re.fullmatch(re.escape(STAGE_RELEASES) + r"/([a-f0-9]{40})/apps/platform", target)
    require(m is not None, "STAGING_POINTER_UNEXPECTED")
    expected_current = m.group(1)
    require(expected_current == EXPECTED_STAGE, "STAGING_PREDECESSOR_MISMATCH")
    require(expected_current != APPROVED, "STAGING_ALREADY_AT_APPROVED_SHA")
    # Candidate must be the sealed, root-owned tree and a seal digest must exist.
    candidate = STAGE_RELEASES + "/" + APPROVED + "/apps/platform"
    require(not os.path.islink(STAGE_RELEASES + "/" + APPROVED), "CANDIDATE_LINK")
    root_dir(STAGE_RELEASES + "/" + APPROVED)
    root_dir(candidate)
    _digest, seal = root_regular(SEAL, 256)
    require(SHA64.match(seal.decode("ascii", "replace").strip()) is not None, "SEAL_FORMAT")
    # Installed runner and unit must be exactly the pinned bytes; no unit drop-ins.
    require(root_regular(RUNNER, 1024 * 1024)[0] == RUNNER_SHA, "RUNNER_DIGEST_MISMATCH")
    require(root_regular(UNIT, 65536)[0] == UNIT_SHA, "UNIT_DIGEST_MISMATCH")
    require(not os.path.lexists(UNIT + ".d"), "UNIT_DROPIN_PRESENT")
    # Local pre-deploy backup witness for this exact SHA.
    archive_sha, _ = root_regular(ARCHIVE, 20 * 1024 ** 3, private=True)
    _d, witness = root_regular(WITNESS, 4096, private=True)
    check_witness(witness, archive_sha)
    root_dir(os.path.dirname(APPROVAL))
    return expected_current


def write_approval(content):
    existing = None
    if os.path.lexists(APPROVAL):
        _d, existing = root_regular(APPROVAL, 4096)
        if existing == content:
            return "ALREADY_PRESENT_IDENTICAL"
        stamp = str(int(time.time()))
        backup = BACKUP_DIR + "/mp-staging-approval-backup-" + stamp + ".json"
        fd = os.open(backup, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
        with os.fdopen(fd, "wb") as out:
            out.write(existing)
            out.flush()
            os.fsync(out.fileno())
    tmp = APPROVAL + ".tmp-" + str(os.getpid())
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    try:
        with os.fdopen(fd, "wb") as out:
            out.write(content)
            out.flush()
            os.fsync(out.fileno())
        os.chmod(tmp, 0o600)
        os.replace(tmp, APPROVAL)
    except BaseException:
        try:
            os.unlink(tmp)
        except OSError:
            pass
        raise
    dfd = os.open(os.path.dirname(APPROVAL), os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(dfd)
    finally:
        os.close(dfd)
    return "REPLACED_PREVIOUS_BACKED_UP" if existing is not None else "WRITTEN"



BASE = Path(STAGE_RELEASES)
APP = BASE / APPROVED / "apps/platform"
OLD = BASE / EXPECTED_STAGE / "apps/platform"
MIG = APP / "database/migrations/2026_12_20_161500_create_sales_enquiries_table.php"
MIG_HASH = "b9f8348f6409bdb440e027c0afe2488f46379532d70ac50a4d4cdccbfcb59e14"
PREVIOUS_APPROVAL_HASH = "3c946c67d70c345b3aa6bcf0b430adf64c99c9b5c1e377c82d56a2e71d04212a"
CHECKER_HASH = "c000b971267de4f08c79ba1d654e6039e2ab92e87e21065abf8ea87d44efd726"
CHECKER = ("https://raw.githubusercontent.com/kmjtechno/kmj-main-platform/" + APPROVED
           + "/scripts/operations/elite-preapproval-disposable-rehearsal.py")
CLEAN = {"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LANG": "C.UTF-8", "HOME": "/root",
         "GIT_TERMINAL_PROMPT": "0", "GIT_CONFIG_NOSYSTEM": "1", "GIT_CONFIG_GLOBAL": "/dev/null"}
AS_STAGE = ["/usr/sbin/runuser", "-u", "kmjstage", "--", "/usr/bin/env", "-i",
            "PATH=/usr/bin:/bin", "LANG=C.UTF-8", "HOME=/home/kmjstage"]


def verifier(folder):
    path = folder / "sealcheck.py"
    subprocess.run(["/usr/bin/curl", "-q", "-fsS", "--proto", "=https", "--retry", "2",
                    "--max-time", "80", "--max-filesize", "40000", "-o", str(path), CHECKER],
                   check=True, timeout=270, env=CLEAN, cwd="/")
    require(root_regular(path, 40000, True)[0] == CHECKER_HASH, "SEAL_HELPER_HASH")
    spec = importlib.util.spec_from_file_location("prestage_checks", path)
    checker = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(checker)
    return checker


def guard(checker, initial_digest):
    require(inspect_host() == EXPECTED_STAGE, "BASELINE")
    require(root_regular(APPROVAL, 4096)[0] == initial_digest, "APPROVAL_CHANGED")
    checker.prestage_scope(APPROVED, LIVE_RELEASE, EXPECTED_STAGE)
    checker.trusted_directory(APP / "storage")
    checker.trusted_directory(OLD / "storage")
    require(root_regular(MIG, 16000)[0] == MIG_HASH, "MIGRATION_PIN")
    for p in (APP, OLD):
        require(not os.path.lexists(p/"bootstrap/cache/config.php"), "CACHED_DB_SCOPE")
    # Do not disclose any environment values.
    previous = root_regular(OLD / ".env", 1024 * 1024)[1]
    current = root_regular(APP / ".env", 1024 * 1024)[1]
    def db_fields(payload):
        fields = {}
        for line in payload.splitlines():
            if line.startswith(b"DB_"):
                key, sep, value = line.partition(b"=")
                require(sep and key not in fields, "DB_CONFIGURATION")
                fields[key] = value
        return fields
    require(db_fields(current) == db_fields(previous) and b'DB_DATABASE' in db_fields(current),
            "STAGE_DATABASE_MISMATCH")
    require(b"APP_ENV=staging" in current.splitlines() and
            b"APP_URL=https://staging.kmjtechno.com" in current.splitlines(), "CANDIDATE_ENV")
    return root_regular(SEAL, 256)[0]


def require_real(path):
    require(path.resolve(strict=True) == path and path.is_dir() and not path.is_symlink(),
            "STORAGE_DIRECTORY")


def scaffold(dest):
    # Inspect only the unused destination and refuse to cover untracked contents.
    expected = {".gitignore", "public/.gitignore", "private/.gitignore"}
    for item in dest.iterdir():
        s = item.lstat()
        if stat.S_ISDIR(s.st_mode):
            require(item.name in ("public", "private"), "DEST_CONTENT")
            for child in item.iterdir():
                require(child.relative_to(dest).as_posix() in expected, "DEST_CONTENT")
                marker(child)
        else:
            require(item.name == ".gitignore", "DEST_CONTENT")
            marker(item)


def marker(path):
    s = path.lstat()
    require(stat.S_ISREG(s.st_mode) and s.st_nlink == 1 and s.st_size <= 2048, "SCAFFOLD_TYPE")


def storage_pair():
    prior, dest = OLD / "storage/app", APP / "storage/app"
    shared = Path("/home/kmjstage/shared")
    src = prior.resolve(strict=True)
    require(src == prior or (src.parent == shared and
            re.fullmatch(r"storage-app(?:-[a-f0-9]{12})?", src.name)), "UNKNOWN_STAGE_STORAGE")
    require_real(src)
    require_real(dest)
    live_data = Path(PROD_LINK) / "apps/platform/storage/app"
    require(not src.samefile(live_data) and not dest.samefile(live_data), "PRODUCTION_STORAGE_ALIAS")
    for name in ["private", "public"]:
        require_real(src / name)
    art = src / "private/product-artwork"
    if art.is_symlink():
        require(os.readlink(art) == "/home/kmjstage/shared/product-artwork" and
                art.resolve(strict=True) == Path("/home/kmjstage/shared/product-artwork"), "ARTWORK_PATH")
    return src, dest


def storage(attach=False):
    src, dest = storage_pair()
    if not src.samefile(dest):
        require(attach, "STORAGE_NOT_ATTACHED")
        require(not os.path.ismount(dest) and not has_mount(dest), "EXISTING_MOUNT")
        scaffold(dest)
        # Only bind over the new disposable application scaffold, never replace
        # files on the previous release. No fstab, service or web-server edits.
        subprocess.run(["/usr/bin/mount", "--bind", "--", str(src), str(dest)], env=CLEAN,
                       cwd="/", timeout=20, check=True, capture_output=True)
        print("CANDIDATE_STAGE_BIND=CREATED_RUNTIME_ONLY")
    src2, dest2 = storage_pair()
    require(src2 == src and dest2 == dest and src.samefile(dest), "STORAGE_DRIFT")
    for name in ["private", "public", "private/product-artwork"]:
        a, b = src/name, dest/name
        if name == "private/product-artwork" and not os.path.lexists(a):
            continue
        if a.is_symlink():
            require(name == "private/product-artwork" and
                    a.resolve(strict=True) == Path("/home/kmjstage/shared/product-artwork"), "ARTWORK_PATH")
        require(a.is_dir() and a.samefile(b), "STAGE_UPLOADS_MISMATCH")
        for option in ["-r", "-x"]:
            subprocess.run(AS_STAGE + ["/usr/bin/test", option, str(b)], env=CLEAN,
                           check=True, cwd="/", timeout=10, capture_output=True)
    print("STAGING_UPLOADS_SAME_DIRECTORY=PASS")


def has_mount(dest):
    with open("/proc/self/mountinfo", encoding="utf-8", errors="replace") as f:
        return any(len(p) >= 5 and (p[4] == str(dest) or p[4].startswith(str(dest)+"/"))
                   for p in (line.split() for line in f))


def php(mode, output=subprocess.PIPE):
    require(mode in ("inspect", "apply", "backup", "smoke"), "MODE")
    result = subprocess.run(AS_STAGE + ["KMJ_STAGE_ACTION=" + mode, "/usr/bin/php8.4",
                            "-d", "display_errors=0", "-r", PHP], cwd=APP, env=CLEAN,
                            stdin=subprocess.DEVNULL, stdout=output, stderr=subprocess.PIPE, timeout=420)
    if result.returncode:
        label = result.stderr.decode("ascii", "ignore").strip()
        raise Blocked(label if re.fullmatch("STAGE_FAILURE_[A-Z_]{1,24}", label) else "PHP_" + mode.upper())
    return result.stdout


def stage_backup(folder):
    path = folder / "staging.pgdump"
    with path.open("xb") as stream:
        php("backup", stream)
        stream.flush()
        os.fsync(stream.fileno())
    # pg_restore inherits the kernel file offset, not BufferedReader.tell().
    # Inspect the signature without advancing that offset.
    with path.open("rb", buffering=0) as stream:
        require(os.pread(stream.fileno(), 5, 0) == b"PGDMP", "DUMP_FORMAT")
        require(os.lseek(stream.fileno(), 0, os.SEEK_CUR) == 0, "RESTORE_INPUT_OFFSET")
        result = subprocess.run(AS_STAGE + ["/usr/lib/postgresql/18/bin/pg_restore", "--list"],
                                stdin=stream, env=CLEAN, cwd="/", stdout=subprocess.DEVNULL,
                                stderr=subprocess.PIPE, timeout=120)
        if result.returncode:
            # Only bounded categories may be printed, never raw database errors.
            reason = "EXIT"
            for pattern, label in ((b"unsupported version", "VERSION"), (b"permission denied", "ACCESS"),
                                   (b"valid archive", "FORMAT"), (b"end of file", "EOF"),
                                   (b"no such file", "MISSING")):
                if pattern in result.stderr.lower():
                    reason = label
                    break
            raise Blocked("PG18_LIST_" + reason + "_" + str(result.returncode))
    with path.open("rb") as stream:
        digest = hashlib.file_digest(stream, "sha256").hexdigest()
    (folder / "SHA256SUMS").write_text(digest + "  staging.pgdump\n")
    print("STAGING_DUMP_PGDMP_LIST=PASS")
    print("STAGING_BACKUP_DIRECTORY=" + str(folder))


def verify_stage_dump():
    # An interrupted earlier attempt can leave a partial file without SHA256SUMS.
    # Never consume or remove such a file. Require one unambiguous completed backup.
    completed = []
    for folder in Path(BACKUP_DIR).glob("kmj-stage-backup-" + SHORT + "-*"):
        root_dir(folder)
        require(not folder.stat().st_mode & 0o077, "STAGE_BACKUP_PERMISSIONS")
        sums = folder / "SHA256SUMS"
        if os.path.lexists(sums):
            completed.append(folder)
    require(len(completed) == 1, "STAGE_BACKUP_MISSING_OR_AMBIGUOUS")
    folder = completed[0]
    listing = root_regular(folder / "SHA256SUMS", 256, True)[1]
    digest = root_regular(folder / "staging.pgdump", 20 * 1024 ** 3, True)[0]
    require(listing == (digest + "  staging.pgdump\n").encode("ascii"), "STAGE_BACKUP_DIGEST")
    print("STAGING_BACKUP_DIGEST=PASS")
    return digest


def owner_choice():
    # The short answer is only valid for a fresh, verified, single-target review.
    # It is never a CLI argument, environment variable or saved response.
    require(sys.stdin.isatty() and sys.stdout.isatty(), "OWNER_TERMINAL_REQUIRED")
    print("\nKMJ-elite | STAGING ONLY | CodeBridge handoff")
    print("Current staging: " + EXPECTED_STAGE)
    print("Target staging:  " + APPROVED)
    print("Production stays on " + LIVE_RELEASE)
    print("By typing APPROVE, you attest all four items for this exact staging release:")
    print("  1. Local backup and isolated restore verified")
    print("  2. Isolated code and database rollback rehearsal passed")
    print("  3. Staging upload continuity verified")
    print("  4. No additional cost authorized or required")
    print("This authorizes the protected staging switch through CodeBridge only.")
    print("No production, offsite recovery or authenticated owner QA is certified.")
    choice = input("Type APPROVE to confirm all four, or Enter to cancel: ").strip()
    if not choice:
        return False
    if choice == "APPROVE":
        return True
    words = choice.split()
    require(words[:2] == ["APPROVE", SHORT], "OWNER_SCOPE")
    apply, attested = parse_args(words[2:])
    require(apply and attested, "OWNER_ATTESTATIONS_REQUIRED")
    return attested


def gate(checker, initial):
    seal_digest = guard(checker, initial)
    subprocess.run(AS_STAGE + ["/usr/bin/php8.4", "-l"], input=("<?php\n"+PHP).encode(), cwd=APP,
                   env=CLEAN, capture_output=True, timeout=20, check=True)
    state = php("inspect")
    require(state in (b"PENDING", b"PRESENT"), "SCHEMA_HISTORY")
    print("EXACT_SHA_SEAL_UNIT_AND_BACKUP=PASS")
    print("STAGING_SALES_MIGRATION=" + state.decode())
    print("TARGET=" + APPROVED)
    if state == b"PENDING":
        print("Stage only. Back up staging, bind uploads and apply the sales migration.")
        require(input("Type PREPARE STAGE to proceed or Enter to stop: ") == "PREPARE STAGE",
                "CANCELLED_NO_CHANGE")
        print("STEP=SEAL_RECHECK", flush=True)
        require(guard(checker, initial) == seal_digest, "SEAL_DRIFT")
        storage_pair()
        folder = Path(tempfile.mkdtemp(prefix="kmj-stage-backup-" + SHORT + "-", dir="/root"))
        print("STEP=STAGING_BACKUP_AND_PG18_LIST", flush=True)
        stage_backup(folder)
        storage(attach=True)
        require(guard(checker, initial) == seal_digest, "SEAL_DRIFT")
        print("STEP=SALES_MIGRATION", flush=True)
        require(php("apply") == b"APPLIED", "MIGRATION")
    else:
        print("STAGING_RESUME=NO_MIGRATION_NO_NEW_BACKUP_NO_REMOUNT")
        storage()
    dump_hash = verify_stage_dump()
    require(php("inspect") == b"PRESENT", "SCHEMA_READBACK")
    print("SALES_SCHEMA_READBACK=PASS")
    require(php("smoke") == b"FORM_OK", "SALES_FORM_SMOKE")
    print("STAGING_CANDIDATE_CONTACT_SALES_GET=PASS_NO_SUBMISSION")
    storage()
    require(guard(checker, initial) == seal_digest, "SEAL_DRIFT")
    archive_hash = root_regular(WITNESS, 4096, True)[0]
    attested = owner_choice()
    if not attested:
        print("STAGING_APPROVAL=NOT_WRITTEN")
        return
    require(verify_stage_dump() == dump_hash, "STAGE_BACKUP_CHANGED")
    storage()
    require(php("inspect") == b"PRESENT", "SCHEMA_DRIFT")
    require(guard(checker, initial) == seal_digest, "SEAL_DRIFT")
    require(root_regular(WITNESS, 4096, True)[0] == archive_hash, "RECOVERY_WITNESS_CHANGED")
    require(root_regular(APPROVAL, 4096)[0] == initial, "APPROVAL_CHANGED")
    content = render(build_approval(EXPECTED_STAGE, attested))
    result = write_approval(content)
    require(root_regular(APPROVAL, 4096, True)[1] == content, "APPROVAL_READBACK")
    print("STAGING_APPROVAL=" + result)
    print("CODEBRIDGE_NEXT=VERIFY_STAGING_APPROVAL_AND_DEPLOY " + APPROVED)
    print("STAGING_SWITCH=NONE PRODUCTION=UNCHANGED")


def main(argv):
    require(not argv and sys.flags.isolated and sys.version_info >= (3, 11), "ISOLATED_PYTHON_REQUIRED")
    require(os.geteuid() == 0 and socket.gethostname().split(".")[0] == "KMJ-elite", "ELITE_ONLY")
    require(sys.stdin.isatty() and sys.stdout.isatty(), "OWNER_TERMINAL_REQUIRED")
    os.chdir("/")
    os.umask(0o077)
    root_dir("/root")
    lock = os.open("/root", os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        initial, raw = root_regular(APPROVAL, 4096)
        if initial != PREVIOUS_APPROVAL_HASH:
            require(raw == render(build_approval(EXPECTED_STAGE, True)), "ANOTHER_APPROVAL_PRESENT")
            print("STAGING_APPROVAL=ALREADY_PRESENT_CHECK_CODEBRIDGE")
            return
        with tempfile.TemporaryDirectory(dir="/root", prefix="kmj-sales-review-") as tmp:
            gate(verifier(Path(tmp)), initial)
    finally:
        os.close(lock)


PHP = r"""declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
$phase = 'BOOT';
try {
    if (posix_geteuid() === 0 || posix_getpwuid(posix_geteuid())['name'] !== 'kmjstage') {
        throw new RuntimeException();
    }
    $mode = getenv('KMJ_STAGE_ACTION');
    require getcwd().'/vendor/autoload.php';
    $app = require getcwd().'/bootstrap/app.php';
    $cli = $app->make(ConsoleKernel::class);
    $cli->bootstrap();
    $phase = 'SCOPE';
    $d = config('database.connections.pgsql');
    if (!$app->environment('staging') || config('app.url') !== 'https://staging.kmjtechno.com'
        || config('app.debug') || !in_array(config('mail.default'), ['array','log'], true)
        || config('database.default') !== 'pgsql' || $d['driver'] !== 'pgsql'
        || !empty($d['url']) || !empty($d['read']) || !empty($d['write'])
        || !in_array($d['host'], ['127.0.0.1','localhost','/var/run/postgresql'], true)
        || (string)$d['port'] !== '5432'
        || !preg_match('/^kmj_stage_[a-z0-9_]{2,64}$/D', $d['database'])
        || !preg_match('/^kmjstage(?:_[a-z0-9_]{1,64})?$/D', $d['username'])) {
        throw new RuntimeException();
    }
    $phase = 'IDENTITY';
    $db = $app->make('db')->connection('pgsql');
    $identity = $db->selectOne("select current_database() as name, current_user as role_name, current_schema() as scope,
        (not rolsuper and not rolcreaterole and not rolcreatedb and not rolreplication and not rolbypassrls)::int as limited
        from pg_roles where rolname=current_user");
    if (!$identity || $identity->name !== $d['database'] || $identity->role_name !== $d['username']
        || $identity->scope !== 'public' || (int)$identity->limited !== 1) {
        throw new RuntimeException();
    }
    $phase = 'HISTORY';
    $migration = '2026_12_20_161500_create_sales_enquiries_table';
    $schema = $db->getSchemaBuilder();
    $state = function () use ($db, $schema, $migration) {
        $n = $db->table('migrations')->where('migration', $migration)->count();
        $exists = $schema->hasTable('sales_enquiries');
        if ($n === 0 && !$exists) return 'PENDING';
        if ($n !== 1 || !$exists) throw new RuntimeException();
        $cols = $schema->getColumnListing('sales_enquiries');
        if ($cols !== ['id','product','intent','source','timeline','brief','stage','follow_up','draft','revision','created_at','updated_at']) {
            throw new RuntimeException();
        }
        if (!$schema->hasIndex('sales_enquiries', ['stage','follow_up'])
            || !$schema->hasIndex('sales_enquiries', ['id'], 'primary')) {
            throw new RuntimeException();
        }
        return 'PRESENT';
    };
    $before = $state();
    if ($mode === 'inspect') { echo $before; exit(0); }
    if ($mode === 'backup' && $before === 'PENDING') {
        $phase = 'DUMP';
        $p = proc_open(['/usr/bin/pg_dump','--format=custom','--no-owner','--no-acl','--no-password',
            '--host='.$d['host'],'--port=5432','--username='.$d['username'],'--dbname='.$d['database']],
            [0=>['file','/dev/null','r'],1=>STDOUT,2=>['file','/dev/null','w']],$pipes,'/',
            ['PATH'=>'/usr/bin:/bin','PGPASSWORD'=>(string)$d['password'],'PGCONNECT_TIMEOUT'=>'8']);
        if (!is_resource($p) || proc_close($p) !== 0) throw new RuntimeException();
        exit(0);
    }
    if ($mode === 'apply' && $before === 'PENDING') {
        $phase = 'ONE_MIGRATION';
        $db->transaction(function () use ($cli, $db, $state, $migration) {
            $db->statement("SET LOCAL lock_timeout='5s'");
            $db->statement("SET LOCAL statement_timeout='30s'");
            $db->statement('LOCK TABLE public.migrations IN SHARE ROW EXCLUSIVE MODE');
            if ($state() !== 'PENDING' || $cli->call('migrate', [
                '--database'=>'pgsql','--path'=>['database/migrations/'.$migration.'.php'],
                '--force'=>true, '--no-interaction'=>true,
            ]) !== 0 || $state() !== 'PRESENT') {
                throw new RuntimeException();
            }
        });
        echo 'APPLIED';
        exit(0);
    }
    if ($mode !== 'smoke' || $before !== 'PRESENT') throw new RuntimeException();
    $phase = 'FORM_GET';
    config(['session.driver'=>'array', 'cache.default'=>'array']);
    $request = Request::create('https://staging.kmjtechno.com/contact-sales','GET',[],[],[],['HTTPS'=>'on','HTTP_ACCEPT'=>'text/html']);
    $response = $app->make(HttpKernel::class)->handle($request);
    if ($response->getStatusCode() !== 200) throw new RuntimeException();
    $page = (string)$response->getContent();
    foreach (['Project enquiries','name="_token"','name="reference"','name="product"','name="consent"','name="email"'] as $item) {
        if (!str_contains($page, $item)) throw new RuntimeException();
    }
    echo 'FORM_OK';
} catch (Throwable $e) {
    fwrite(STDERR,"STAGE_FAILURE_".$phase);
    exit(2);
}
"""

if __name__ == "__main__":
    try:
        main(sys.argv[1:])
    except (OSError, ValueError, Blocked, EOFError, KeyboardInterrupt, subprocess.SubprocessError) as exc:
        reason = str(exc) if isinstance(exc, Blocked) else type(exc).__name__
        if isinstance(exc, (subprocess.CalledProcessError, subprocess.TimeoutExpired)):
            # Never include command arguments, subprocess output, or host paths.
            label = "SUBPROCESS"
            if isinstance(exc.cmd, (list, tuple)):
                for token, name in (("ls-remote", "REMOTE_REFS"), ("/usr/bin/git", "GIT"),
                                    ("/usr/bin/test", "STAGE_ACCESS"), ("/usr/bin/mount", "BIND"),
                                    ("/usr/lib/postgresql/18/bin/pg_restore", "PG18_LIST"),
                                    ("/usr/bin/curl", "CHECKER_FETCH"), ("/usr/bin/php8.4", "STAGE_PHP"),
                                    ("/usr/bin/python3", "SEAL_CHECK")):
                    if token in exc.cmd:
                        label = name
                        break
            reason = label + ("_TIMEOUT" if isinstance(exc, subprocess.TimeoutExpired)
                              else "_EXIT_" + str(exc.returncode))
        if isinstance(exc, ValueError) and re.fullmatch(r"[A-Z_]{3,65}", str(exc)):
            reason = str(exc)
        print("STAGING_REVIEW=BLOCKED_" + reason)
        print("NO_SWITCH_REQUESTED")
        sys.exit(2)
