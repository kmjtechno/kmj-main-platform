#!/usr/bin/env python3
"""KMJ-elite: one-pass READ-ONLY release-blocker audit, no secrets or mutation.

This is diagnostic evidence, NOT backup, restore, approval or release authority.
Run as root on the exact KMJ-elite host. No arguments, shell, SSH, network,
file modifications, service starts, symlink changes or privileged delegation.
"""
from __future__ import annotations

import hashlib
import json
import os
from pathlib import Path
import re
import socket
import stat
import subprocess
import sys

PROD_LINK = Path("/home/kmjprod/current")
STAGE_LINK = Path("/home/kmjstage/htdocs/staging.kmjtechno.com")
PROD_APPROVAL = Path("/etc/kmj-codebridge/main-platform-production-release.json")
STAGE_APPROVAL = Path("/etc/kmj-codebridge/main-platform-staging-approval.json")
RUNNER = Path("/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh")
UNIT_FILE = Path("/etc/systemd/system/kmj-main-platform-staging-deploy.service")
OFFSITE_UNIT = "kmj-elite-offsite-backup.service"
OFFSITE_TIMER_UNIT = "kmj-elite-offsite-backup.timer"
STAGE_UNIT = "kmj-main-platform-staging-deploy.service"
PROD_UNIT = "kmj-main-platform-production-release.service"
SHA = re.compile(r"[0-9a-f]{40}\Z")
DIGEST = re.compile(r"[0-9a-f]{64}\Z")
RELEASE = re.compile(r"platform-[0-9a-f]{12}\Z")
INVOCATION = re.compile(r"[0-9a-fA-F]{32}\Z")
PROD_KEYS = frozenset({"approvedSha", "expectedCurrentRelease", "backupVerified", "rollbackVerified"})
STAGE_KEYS = frozenset({"schema", "approvedSha", "expectedCurrentSha",
                       "expectedProductionRelease", "runnerSha256", "unitSha256",
                       "backupVerified", "rollbackVerified", "storageVerified",
                       "zeroAdditionalCostVerified"})
ENV = {"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LANG": "C", "LC_ALL": "C"}


def classify_pointer(raw: str | None, kind: str) -> str:
    """Return only a bounded release ID; no raw target path is printed."""
    if raw is None:
        return "MISSING_OR_NOT_LINK"
    patterns = (
        (r"/home/kmjprod/releases/(platform-[0-9a-f]{12})\Z",
         r"releases/(platform-[0-9a-f]{12})\Z")
        if kind == "production" else
        (r"/home/kmjstage/releases/([0-9a-f]{40})/apps/platform\Z",
         r"\.\./releases/([0-9a-f]{40})/apps/platform\Z")
    )
    for pattern in patterns:
        found = re.fullmatch(pattern, raw)
        if found:
            return found.group(1)
    return "NONCANONICAL_LINK"


def pointer(path: Path, kind: str) -> str:
    try:
        if not stat.S_ISLNK(os.lstat(path).st_mode):
            return "NOT_SYMLINK"
        value = os.readlink(path)
        if not isinstance(value, str) or len(value) > 240:
            return "NONCANONICAL_LINK"
        return classify_pointer(value, kind)
    except OSError:
        return "MISSING_OR_NOT_LINK"


def unique_pairs(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError("DUPLICATE_KEY")
        result[key] = value
    return result


def reject_constant(_):
    raise ValueError("NONFINITE_JSON")


def protected_bytes(path: Path, limit: int = 16384) -> bytes | None:
    """Open only one root-protected regular inode; never follow symbolic links."""
    if not path.is_absolute() or ".." in path.parts:
        return None
    parent = path.parent
    while True:
        try:
            p = os.lstat(parent)
        except OSError:
            return None
        if (not stat.S_ISDIR(p.st_mode) or p.st_uid != 0
                or (p.st_mode & 0o022)):
            return None
        if parent == Path("/"):
            break
        parent = parent.parent
    try:
        fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC | os.O_NONBLOCK)
    except OSError:
        return None
    try:
        before = os.fstat(fd)
        if (not stat.S_ISREG(before.st_mode) or before.st_uid != 0
                or before.st_nlink != 1 or before.st_size < 1
                or before.st_size > limit or (before.st_mode & 0o022)):
            return None
        data = os.read(fd, limit + 1)
        after = os.fstat(fd)
        current = os.lstat(path)
        stamp = lambda st: (st.st_dev, st.st_ino, st.st_mode, st.st_uid,
                            st.st_nlink, st.st_size, st.st_mtime_ns, st.st_ctime_ns)
        if len(data) != before.st_size or stamp(before) != stamp(after) or stamp(after) != stamp(current):
            return None
        return data
    except OSError:
        return None
    finally:
        os.close(fd)


def protected_json(path: Path) -> dict | None:
    raw = protected_bytes(path, 4096)
    if raw is None:
        return None
    try:
        item = json.loads(raw, object_pairs_hook=unique_pairs,
                          parse_constant=reject_constant)
    except (ValueError, UnicodeError):
        return None
    return item if isinstance(item, dict) else None


def approval_status(record: dict | None, kind: str, prod_release: str) -> str:
    if record is None:
        return "MISSING_OR_UNTRUSTED"
    if kind == "production":
        if (frozenset(record) != PROD_KEYS
                or not isinstance(record.get("approvedSha"), str)
                or not SHA.fullmatch(record["approvedSha"])
                or not isinstance(record.get("expectedCurrentRelease"), str)
                or not RELEASE.fullmatch(record["expectedCurrentRelease"])
                or type(record.get("backupVerified")) is not bool
                or type(record.get("rollbackVerified")) is not bool):
            return "SCHEMA_INVALID"
        if record["expectedCurrentRelease"] != prod_release:
            return "STALE_CURRENT"
        return ("PASS" if record["backupVerified"] and record["rollbackVerified"]
                else "BACKUP_OR_ROLLBACK_FLAGS_FALSE")
    if (frozenset(record) != STAGE_KEYS
            or record.get("schema") != "kmj.main-platform.staging-approval.v1"
            or not all(isinstance(record.get(key), str) and SHA.fullmatch(record[key])
                       for key in ("approvedSha", "expectedCurrentSha"))
            or record["approvedSha"] == record["expectedCurrentSha"]
            or not isinstance(record.get("expectedProductionRelease"), str)
            or not RELEASE.fullmatch(record["expectedProductionRelease"])
            or not all(isinstance(record.get(key), str) and DIGEST.fullmatch(record[key])
                       for key in ("runnerSha256", "unitSha256"))
            or not all(type(record.get(key)) is bool for key in
                       ("backupVerified", "rollbackVerified", "storageVerified",
                        "zeroAdditionalCostVerified"))):
        return "SCHEMA_INVALID"
    if record["expectedProductionRelease"] != prod_release:
        return "STALE_PRODUCTION"
    return ("PASS" if all(record[k] for k in
            ("backupVerified", "rollbackVerified", "storageVerified",
             "zeroAdditionalCostVerified")) else "OWNER_FLAGS_FALSE")


def approved_target_relation(record: dict | None, live: str) -> str:
    """Advisory only: a 12-char release name cannot authenticate 40-char SHA.

    Distinguish an apparently ALREADY-LIVE approval for an earlier cutover
    from a newly approved, not-yet-live candidate. Never rewrite the protected
    expected-current predecessor or turn a stale manifest into release PASS.
    """
    if (record is None or approval_status(record, "production", live)
            in ("MISSING_OR_UNTRUSTED", "SCHEMA_INVALID")):
        return "APPROVAL_MISSING_OR_UNTRUSTED"
    if not isinstance(live, str) or not RELEASE.fullmatch(live):
        return "LIVE_POINTER_UNVERIFIED"
    if live == "platform-" + record["approvedSha"][:12]:
        return "APPROVED_SHA_PREFIX_ALREADY_LIVE_HINT_ONLY"
    return "APPROVED_SHA_PREFIX_DIFFERS_HINT_ONLY"


def installed_digest_state(path: Path, approved: dict | None, key: str) -> str:
    blob = protected_bytes(path, 131072 if path == RUNNER else 16384)
    if blob is None:
        return "MISSING_OR_UNTRUSTED"
    if not isinstance(approved, dict) or not isinstance(approved.get(key), str):
        return "UNVERIFIABLE_APPROVAL"
    return ("PASS" if hashlib.sha256(blob).hexdigest() == approved[key]
            else "DIGEST_MISMATCH")


def historical_staging_pin_state(path: Path, record: dict | None, key: str,
                                 current_production: str) -> str:
    """Advisory comparison only; a stale approval never authorizes deployment."""
    if (not isinstance(record, dict)
            or approval_status(record, "staging", current_production) != "STALE_PRODUCTION"
            or approval_status(record, "staging", record.get("expectedProductionRelease", "")) != "PASS"):
        return "NOT_APPLICABLE"
    state = installed_digest_state(path, record, key)
    return {
        "PASS": "MATCH_HISTORICAL_PIN_ONLY",
        "DIGEST_MISMATCH": "DIFFERS_FROM_HISTORICAL_PIN",
        "MISSING_OR_UNTRUSTED": "MISSING_OR_UNTRUSTED",
    }.get(state, "UNVERIFIED")


def property(unit: str, key: str) -> str | None:
    if unit == OFFSITE_TIMER_UNIT:
        # Only timer readiness metadata, never a caller-selected unit/key.
        allowed = {"LoadState", "ActiveState", "UnitFileState"}
    elif unit in {OFFSITE_UNIT, STAGE_UNIT, PROD_UNIT}:
        allowed = {
            "LoadState", "ActiveState", "Result", "ExecMainStatus", "InvocationID",
            "NeedDaemonReload", "FragmentPath", "DropInPaths", "ExecStart",
        }
    else:
        return None
    if key not in allowed:
        return None
    try:
        output = subprocess.run(
            ["/usr/bin/systemctl", "show", unit, f"--property={key}",
             "--value", "--no-pager"],
            capture_output=True, timeout=8, check=False, env=ENV)
        if output.returncode != 0 or len(output.stdout) > 4096:
            return None
        return output.stdout.decode("utf-8", "strict").strip()
    except (OSError, UnicodeError, subprocess.TimeoutExpired):
        return None


def classify_ssh_failure(raw: str) -> str:
    if re.search(r"Permission denied \(publickey", raw, re.I):
        return "PUBLICKEY_AUTH_DENIED"
    if re.search(r"Load key|invalid format|incorrect passphrase", raw, re.I):
        return "LOCAL_KEY_FAILURE"
    if re.search(r"Host key verification failed|REMOTE HOST IDENTIFICATION HAS CHANGED", raw, re.I):
        return "HOSTKEY_MISMATCH"
    if re.search(r"timed out|No route to host|Connection refused|Network is unreachable", raw, re.I):
        return "NETWORK_OR_REMOTE"
    return "UNCLASSIFIED"


# A matching path string is only a hint, never an attestation that ssh
# actually offered that identity or that Google accepted it.
PINNED_SFTP_CONFIG = b"/etc/kmj-codebridge/offsite-sftp.conf"
EXECSTART_PATH = re.compile(r"(?:^|\s)path=(/[A-Za-z0-9._/@+-]{1,240})(?=[\s;]|$)")


def offsite_unit_source_hint() -> str:
    """Inspect the effective unit executable without printing raw argv/paths."""
    effective = property(OFFSITE_UNIT, "ExecStart")
    if not effective or effective.count("path=") != 1 or len(effective) > 4096:
        return "EXECSTART_NOT_PROVEN"
    matches = EXECSTART_PATH.findall(effective)
    if len(matches) != 1 or ".." in Path(matches[0]).parts:
        return "EXECSTART_NOT_PROVEN"
    content = protected_bytes(Path(matches[0]), 1 << 20)
    if content is None:
        return "EXECUTABLE_NOT_ATTESTED"
    return ("CONFIG_PATH_REFERENCED_ONLY"
            if PINNED_SFTP_CONFIG in content else
            "PINNED_CONFIG_NOT_REFERENCED")


def offsite_timer_state() -> str:
    """Classify fixed offsite schedule only; never infer remote backup proof.

    A one-shot backup service can exit 0 while its recurring timer is disabled.
    Fail closed on missing/ambiguous state and never start/enable anything.
    """
    if property(OFFSITE_TIMER_UNIT, "LoadState") != "loaded":
        return "TIMER_MISSING_OR_UNVERIFIED"
    active = property(OFFSITE_TIMER_UNIT, "ActiveState")
    if active == "inactive":
        return "TIMER_INACTIVE"
    if active != "active":
        return "TIMER_ACTIVE_NOT_PROVEN"
    if property(OFFSITE_TIMER_UNIT, "UnitFileState") != "enabled":
        return "TIMER_ENABLE_NOT_PROVEN"
    return "SCHEDULE_ACTIVE_NOT_REMOTE_VERIFIED"


def offsite_status() -> tuple[str, str]:
    if property(OFFSITE_UNIT, "ExecMainStatus") != "255" or property(OFFSITE_UNIT, "Result") != "exit-code":
        return "NOT_EXIT_255", "NOT_APPLICABLE"
    invocation = property(OFFSITE_UNIT, "InvocationID")
    if not invocation or not INVOCATION.fullmatch(invocation):
        return "EXIT_255", "JOURNAL_UNAVAILABLE"
    try:
        proc = subprocess.run(
            ["/usr/bin/journalctl", "--no-pager", "--output=cat", "--lines=200",
             "_SYSTEMD_INVOCATION_ID=" + invocation],
            capture_output=True, timeout=12, check=False, env=ENV)
        if proc.returncode or len(proc.stdout) > 65536:
            return "EXIT_255", "JOURNAL_UNAVAILABLE"
        return "EXIT_255", classify_ssh_failure(proc.stdout.decode("utf-8", "replace"))
    except (OSError, subprocess.TimeoutExpired):
        return "EXIT_255", "JOURNAL_UNAVAILABLE"


# Advisory ONLY. Exact candidate may be a separate bind mount even if the
# releases parent is on the same st_dev; the root materializer MUST recheck it.
QUARANTINE_PARENT = Path("/var/lib")
QUARANTINE_DIR = QUARANTINE_PARENT / "kmj-main-platform-rollback-quarantine"
RELEASES_PARENT = Path("/home/kmjprod/releases")


def _fixed_dir(path: Path):
    """lstat every fixed component, rejecting symlinks (read-only snapshot)."""
    if not path.is_absolute() or ".." in path.parts:
        return None
    current = Path("/")
    try:
        record = os.lstat(current)
        if not stat.S_ISDIR(record.st_mode):
            return None
        for part in path.parts[1:]:
            current = current / part
            record = os.lstat(current)
            if not stat.S_ISDIR(record.st_mode):
                return None
        return record
    except OSError:
        return None


def quarantine_root_readonly_hints() -> tuple[str, str]:
    """No mount/FS or ownership claim for the actual candidate release."""
    for root_path in (Path("/"), Path("/var"), QUARANTINE_PARENT):
        info = _fixed_dir(root_path)
        if (info is None or info.st_uid != 0
                or (info.st_mode & 0o022)):
            return "ROOT_PARENT_UNTRUSTED", "UNVERIFIED"
    q_parent = _fixed_dir(QUARANTINE_PARENT)
    try:
        q = os.lstat(QUARANTINE_DIR)
    except FileNotFoundError:
        q = None
    except OSError:
        return "QUARANTINE_UNVERIFIED", "UNVERIFIED"
    if q is None:
        q_state = "PRIVATE_DIRECTORY_NOT_INSTALLED"
    elif (not stat.S_ISDIR(q.st_mode) or q.st_uid != 0
          or stat.S_IMODE(q.st_mode) != 0o700
          or q.st_dev != q_parent.st_dev):
        return "QUARANTINE_UNTRUSTED", "UNVERIFIED"
    else:
        q_state = "EXISTING_PRIVATE_0700"
    releases = _fixed_dir(RELEASES_PARENT)
    if releases is None:
        return q_state, "RELEASES_PARENT_UNVERIFIED"
    if releases.st_dev != q_parent.st_dev:
        return q_state, "DIFFERENT_FILESYSTEM_PARENT"
    return q_state, "SAME_FILESYSTEM_PARENT_HINT_ONLY"


def report() -> dict[str, str]:
    result = {}
    prod = pointer(PROD_LINK, "production")
    stage = pointer(STAGE_LINK, "staging")
    pa = protected_json(PROD_APPROVAL)
    sa = protected_json(STAGE_APPROVAL)
    result["PRODUCTION_RELEASE"] = prod
    result["PRODUCTION_APPROVAL"] = approval_status(pa, "production", prod)
    result["PRODUCTION_TARGET_RELATION"] = approved_target_relation(pa, prod)
    result["STAGING_POINTER"] = stage
    result["STAGING_APPROVAL"] = approval_status(sa, "staging", prod)
    # Never credit a checksum from an invalid/missing owner approval.
    trusted = sa if result["STAGING_APPROVAL"] == "PASS" else None
    result["STAGING_RUNNER"] = installed_digest_state(RUNNER, trusted, "runnerSha256")
    result["STAGING_UNIT_FILE"] = installed_digest_state(UNIT_FILE, trusted, "unitSha256")
    # Preserve the fail-closed approval verdict above. Historical pin equality
    # is only a repair hint, not a trusted current runner/unit attestation.
    result["STAGING_RUNNER_HISTORICAL_PIN"] = historical_staging_pin_state(
        RUNNER, sa, "runnerSha256", prod)
    result["STAGING_UNIT_HISTORICAL_PIN"] = historical_staging_pin_state(
        UNIT_FILE, sa, "unitSha256", prod)
    result["STAGING_UNIT_LOAD"] = property(STAGE_UNIT, "LoadState") or "UNKNOWN"
    result["STAGING_UNIT_RELOAD"] = property(STAGE_UNIT, "NeedDaemonReload") or "UNKNOWN"
    result["STAGING_UNIT_ACTIVE"] = property(STAGE_UNIT, "ActiveState") or "UNKNOWN"
    if result["STAGING_APPROVAL"] == "PASS" and stage != sa["expectedCurrentSha"]:
        result["STAGING_POINTER_MATCH"] = "NO"
    elif result["STAGING_APPROVAL"] == "PASS":
        result["STAGING_POINTER_MATCH"] = "YES"
    else:
        result["STAGING_POINTER_MATCH"] = "UNVERIFIABLE_APPROVAL"
    result["OFFSITE_EXIT"], result["OFFSITE_FAILURE_CLASS"] = offsite_status()
    result["OFFSITE_TIMER_SCHEDULE"] = offsite_timer_state()
    result["OFFSITE_EXEC_SOURCE_HINT"] = offsite_unit_source_hint()
    result["OFFSITE_EFFECTIVE_SSH_IDENTITY"] = "NOT_PROVEN"
    result["REMOTE_AUTHORIZATION"] = "NOT_PROVEN"
    (result["ROOT_QUARANTINE_DIRECTORY"],
     result["ROOT_QUARANTINE_FS_HINT"]) = quarantine_root_readonly_hints()
    result["BACKUP_RESTORE"] = "NOT_ATTESTED_BY_READONLY_AUDIT"
    result["PRODUCTION_MUTATION"] = "NONE"
    result["AUDIT_MODE"] = "READ_ONLY"
    return result


def main(argv: list[str]) -> int:
    if (len(argv) != 1 or os.geteuid() != 0
            or socket.gethostname().split(".")[0].lower() != "kmj-elite"):
        print("ONEPASS_AUDIT=BLOCKED_ROOT_HOST_OR_ARGS")
        return 2
    data = report()
    for key, value in data.items():
        # Only source-selected enum values, canonical release IDs and property
        # values validated against a fixed vocabulary may leave this boundary.
        if key.startswith("STAGING_UNIT_") and key in {
            "STAGING_UNIT_LOAD", "STAGING_UNIT_RELOAD", "STAGING_UNIT_ACTIVE"
        } and value not in {
            "loaded", "not-found", "unknown", "no", "yes", "inactive",
            "active", "failed", "activating", "deactivating", "UNKNOWN",
        }:
            value = "UNKNOWN"
        print(f"{key}={value}")
    print("ONEPASS_AUDIT=READ_ONLY_COMPLETE")
    return 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv))
