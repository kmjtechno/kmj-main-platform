#!/usr/bin/env python3
"""Owner-run preflight for a single reviewed sales release. No approval, switch or live migration.

Run as root on KMJ-elite with Python -I -B and the literal OWNER_STAGE_PREPARE.
Only already reviewed, pinned helpers may touch either candidate. The root staging
helper secures staging parent ACLs and seals a new non-serving staging tree.
A previous backup must never be replaced. Resumption revalidates it and repeats
the disposable rehearsal. A partial result requires inspection.
"""
import fcntl
import hashlib
import os
from pathlib import Path
import re
import socket
import stat
import subprocess
import sys
import tempfile

SHA = "54eb663e241ebf209dd354015be7720c8b5b5d39"
OLD_STAGE = "3b0736e621a483ae1d1627bc0ed2357246e3cfdb"
LIVE = "platform-3b0736e621a4"
SHORT = SHA[:12]
PROD = Path("/home/kmjprod/current")
STAGE = Path("/home/kmjstage/htdocs/staging.kmjtechno.com")
CANDIDATE = Path("/home/kmjstage/releases") / SHA
SEAL = Path("/etc/kmj-codebridge") / ("main-platform-staging-seal-" + SHA + ".sha256")
ARCHIVE = Path("/var/backups/kmj-platform") / ("pre-deploy-" + SHORT + ".tar.gz")
WITNESS = ARCHIVE.with_suffix("").with_suffix(".json")
STAGE_RUNNER = Path("/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh")
RUNNER_SHA256 = "27f4c1734b15f886f761f60e37b6db9ddc5922737159a1c6089ad081b3b96477"
REPO = "https://github.com/kmjtechno/kmj-main-platform.git"
SOURCE = "https://raw.githubusercontent.com/kmjtechno/kmj-main-platform/" + SHA + "/scripts/operations/"
BUILD = "stage-fast-main-candidate-no-activation.sh"
BACKUP = "prepare-main-platform-local-recovery-exact.sh"
PREPARE = "prepare-elite-root-staging-candidate-20261119.py"
REHEARSE = "elite-preapproval-disposable-rehearsal.py"
TEST = "rehearse-app-http-db-rollback-20261029.py"
PINS = {
    BUILD: "ebdb77fa56e8e48c32e21d7d1c53a28c56666dd0cc7c002d200706478e1e9a24",
    BACKUP: "03b5a744005e9c2bbe27052f355a122002bda3ad2d9ba7c67b52a37f1574d006",
    PREPARE: "a69a370786afa9f94b5b1860d0640c8b1cf12110863512470d4612b1c98eb83f",
    REHEARSE: "c000b971267de4f08c79ba1d654e6039e2ab92e87e21065abf8ea87d44efd726",
    TEST: "839aecb416d917b8d6576634920a159129638481f1ef96b81cb1353ce4821dc9",
}
ENV = {"PATH": "/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin", "HOME": "/root",
       "LANG": "C.UTF-8", "GIT_TERMINAL_PROMPT": "0", "GIT_CONFIG_GLOBAL": "/dev/null",
       "GIT_CONFIG_NOSYSTEM": "1", "PYTHONNOUSERSITE": "1"}
PYTHON = ["/usr/bin/python3", "-I", "-B"]
SHELL = ["/bin/bash", "-p"]


class Stop(Exception):
    pass


def need(condition, code):
    if not condition:
        raise Stop(code)


def report(line):
    print(line, flush=True)


def pinned_file(path, digest):
    need(path.resolve(strict=True) == path, "PATH_ALIAS")
    for parent in path.parents:
        meta = parent.lstat()
        need(meta.st_uid == 0 and not meta.st_mode & 0o022, "PARENT_NOT_PROTECTED")
    meta = path.lstat()
    need(stat.S_ISREG(meta.st_mode) and meta.st_uid == 0 and meta.st_nlink == 1
         and not meta.st_mode & 0o022 and 0 < meta.st_size < 100000, "UNSAFE_HELPER")
    need(hashlib.sha256(path.read_bytes()).hexdigest() == digest, "HELPER_PIN_" + path.name)


def refs_match(lines):
    return sorted(lines.splitlines()) == [SHA + "\trefs/heads/main", SHA + "\trefs/heads/staging-approved"]


def guard():
    need(PROD.is_symlink() and PROD.resolve(strict=True) == Path("/home/kmjprod/releases") / LIVE,
         "LIVE_POINTER_DRIFT")
    need(STAGE.is_symlink() and STAGE.resolve(strict=True) ==
         Path("/home/kmjstage/releases") / OLD_STAGE / "apps/platform", "STAGING_POINTER_DRIFT")
    pinned_file(STAGE_RUNNER, RUNNER_SHA256)
    refs = subprocess.run(["/usr/bin/git", "ls-remote", "--exit-code", REPO,
                           "refs/heads/main", "refs/heads/staging-approved"],
                          env=ENV, cwd="/", capture_output=True, timeout=60, text=True)
    need(refs.returncode == 0 and refs_match(refs.stdout), "SOURCE_REFS_CHANGED")


def pair(first, second, code):
    a, b = os.path.lexists(first), os.path.lexists(second)
    need(a == b and not first.is_symlink() and not second.is_symlink(), code)
    return a


def fetch(folder):
    for name, digest in PINS.items():
        path = folder / name
        rc = subprocess.run(["/usr/bin/curl", "-q", "--fail", "--silent", "--proto", "=https",
                             "--max-filesize", "100000", "--retry", "2", "--max-time", "90",
                             "--output", str(path), SOURCE + name], cwd="/", env=ENV, timeout=320)
        need(rc.returncode == 0, "DOWNLOAD_" + name)
        pinned_file(path, digest)
    report("HELPER_PINS=PASS")


def step(folder, label, name, args, proofs):
    report("STEP=" + label)
    pinned_file(folder / name, PINS[name])
    if name == REHEARSE:
        pinned_file(folder / TEST, PINS[TEST])
    command = PYTHON if name.endswith(".py") else SHELL
    # Do not forward logs, environment values or database content to the terminal.
    result = subprocess.run([*command, str(folder / name), *args], cwd="/", env=ENV,
                            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
                            text=True, errors="replace")
    lines = set(result.stdout.splitlines())
    if result.returncode:
        for line in sorted(lines):
            if re.fullmatch(r"(?:STAGE_ROOT_PREPARE|KMJ_LOCAL_RECOVERY|KMJ_FAST_STAGE|PREAPPROVAL_REHEARSAL|STAGING_ENV_POLICY_[A-Z_]+)=BLOCKED(?:[ _][A-Z0-9_]+)?", line):
                report(line)
        raise Stop(label)
    for proof in proofs:
        need(proof in lines, "MISSING_" + proof.split("=")[0])
        report(proof)


def prepare(folder, confirmation):
    need(confirmation == "OWNER_STAGE_PREPARE", "OWNER_STAGE_PREPARE_REQUIRED")
    guard()
    sealed = pair(CANDIDATE, SEAL, "PARTIAL_STAGE_REVIEW")
    backed = pair(ARCHIVE, WITNESS, "PARTIAL_BACKUP_REVIEW")
    fetch(folder)
    scope = [SHA, OLD_STAGE, LIVE]
    if not sealed:
        step(folder, "PREFLIGHT", PREPARE, ["--inspect", *scope],
             ["STAGE_PREPARE=INSPECT_PASS_NO_CHANGES"])
    guard()
    step(folder, "ISOLATED_BUILD", BUILD, [SHA], ["KMJ_CANDIDATE_SHA=" + SHA, "KMJ_PRODUCTION=UNCHANGED"])
    guard()
    if not sealed:
        step(folder, "SEAL_STAGING", PREPARE, ["--prepare", *scope, confirmation],
             ["STAGING_FINAL_PATH_HTML=PASS", "STAGING_CANDIDATE=ROOT_OWNED_SEALED_PASS",
              "STAGE_ROOT_PREPARE=PASS"])
    else:
        report("EXISTING_SEAL=RECHECK_IN_REHEARSAL")
    guard()
    if not backed:
        step(folder, "RECOVERY", BACKUP, [SHA, LIVE],
             ["LOCAL_STORAGE_SCRATCH_RESTORE=PASS_PRIVATE_ONLY", "LOCAL_BACKUP_INTEGRITY=PASS",
              "LOCAL_CRITICAL_ROWCOUNT_PARITY=PASS_COUNTS_ONLY", "LOCAL_DISPOSABLE_POSTGRES_RESTORE=PASS",
              "LOCAL_SCHEMA_VERIFICATION=PASS", "LOCAL_BACKUP_WITNESS=PASS"])
    else:
        report("EXISTING_BACKUP=RECHECK_IN_REHEARSAL_NO_OVERWRITE")
    guard()
    step(folder, "REHEARSAL", REHEARSE,
         ["--run-prestage", "--candidate-sha", SHA, "--expected-stage", OLD_STAGE, "--expected-release", LIVE],
         ["PREAPPROVAL_PG18_BACKUP_RESTORE=PASS", "NEW_MIGRATIONS=1",
          "SCHEMA_CHANGE_ADDITIVE_ONLY=PASS", "CODE_ROLLBACK_ON_MIGRATED_SCHEMA=PASS",
          "SCHEMA_ROLLBACK_RESTORES_BASELINE_EXACTLY=PASS", "SCHEMA_REAPPLY_MATCHES_FORWARD_EXACTLY=PASS",
          "APP_HTTP_DB_ROLLBACK_REHEARSAL=PASS", "PREAPPROVAL_REHEARSAL=PASS"])
    guard()
    report("CANDIDATE=" + SHA)
    report("PRESTAGE_LOCAL_REHEARSAL=PASS")
    report("STORAGE_CONTINUITY_AND_OWNER_QA=SEPARATE_REVIEW")
    report("OFFSITE_RESTORE=NOT_ATTESTED")
    report("APPROVAL_WRITE=NONE STAGING_SWITCH=NONE PRODUCTION_SWITCH=NONE")


def main(argv):
    need(argv == ["OWNER_STAGE_PREPARE"], "OWNER_STAGE_PREPARE_REQUIRED")
    need(os.geteuid() == 0 and socket.gethostname().split(".")[0] == "KMJ-elite", "WRONG_HOST")
    need(sys.flags.isolated and sys.version_info >= (3, 11), "REQUIRE_PYTHON311_ISOLATED")
    os.umask(0o077)
    os.chdir("/")
    need(all((Path("/usr/lib/postgresql/18/bin") / f).is_file()
             for f in ("pg_restore", "pg_ctl", "psql", "initdb", "createdb")), "PG18_REQUIRED")
    lock = os.open("/root", os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        with tempfile.TemporaryDirectory(dir="/root", prefix="kmj-prestage-") as tmp:
            prepare(Path(tmp), argv[0])
    finally:
        os.close(lock)


if __name__ == "__main__":
    try:
        main(sys.argv[1:])
    except (OSError, Stop, subprocess.SubprocessError) as exc:
        report("KMJ_PRESTAGE=BLOCKED_" + (str(exc) if isinstance(exc, Stop) else type(exc).__name__))
        sys.exit(2)
