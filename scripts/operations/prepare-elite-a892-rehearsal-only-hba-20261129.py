#!/usr/bin/env python3
"""Exact a892 rehearsal-only HBA provisioning, distinct from release admission.

Owner reviews this exact source and proposal and confirms only the disposable
role isolation install. Never edit production approval, database ACLs or release
pointers. Every original HBA byte remains unchanged; failure restores the original.
"""
import argparse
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
import time

sys.path.insert(0, str(Path(__file__).resolve().parent))
import elite_rehearsal_hba as h
import release_admission_receipts as ra
import release_receipt_store as store

SHA = "a892b0d5d851129a9d8ed00c1af1390da6ee584f"
PREV = "platform-457481eb652f"
NAME = "kmj_rehearsal_" + SHA[:12]
BASELINE = "1fde1a39e8585bd7ceb8e6f3a3c2e470a0e92cfef5425f182bdd3ea6ae88fdda"
LIVE = Path("/home/kmjprod/current")
APPROVAL = Path("/etc/kmj-codebridge/main-platform-production-release.json")
RECEIPTS = Path("/var/lib/kmj-release-receipts")
CAND = Path("/home/kmjprod/releases/platform-" + SHA[:12])
CONFIG = Path("/etc/kmj-codebridge/release-rehearsal.json")
WORKSPACE = Path("/var/lib/kmj-release-rehearsal") / SHA[:12]
REMOTE = "https://github.com/kmjtechno/kmj-main-platform.git"
ENV = {"PATH":"/usr/bin:/bin","HOME":"/root","LANG":"C","GIT_CONFIG_NOSYSTEM":"1",
       "GIT_CONFIG_GLOBAL":"/dev/null","GIT_TERMINAL_PROMPT":"0","GIT_NO_REPLACE_OBJECTS":"1"}


def need(ok, reason):
    if not ok:
        raise ValueError(reason)


def command(argv):
    p = subprocess.run(argv, cwd="/", env=ENV, capture_output=True,
                       timeout=30, check=False)
    need(p.returncode == 0 and len(p.stdout) < 65536, "COMMAND_FAILED")
    return p.stdout.decode("ascii").strip()


def protected_approval():
    h.trusted_parent(APPROVAL)
    fd = os.open(APPROVAL, os.O_RDONLY | os.O_NOFOLLOW | os.O_CLOEXEC)
    with os.fdopen(fd, "rb") as f:
        s = os.fstat(f.fileno())
        need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and s.st_nlink == 1
             and not s.st_mode & 0o077 and 0 < s.st_size <= 4096, "APPROVAL_METADATA")
        raw = f.read(4097)
        need(len(raw) == s.st_size, "APPROVAL_SIZE")
        return hashlib.sha256(raw).hexdigest()


def guard(approval_pin):
    need(protected_approval() == approval_pin, "PRODUCTION_APPROVAL_DRIFT")
    need(LIVE.is_symlink() and LIVE.resolve(strict=True) == Path("/home/kmjprod/releases") / PREV,
         "LIVE_DRIFT")
    need(CAND.is_dir() and CAND.resolve(strict=True) == CAND
         and command(["/usr/sbin/runuser","-u","kmjprod","--","/usr/bin/git",
                      "-C",str(CAND),"rev-parse","HEAD"]) == SHA, "CANDIDATE_IDENTITY")
    refs = command(["/usr/bin/git","ls-remote","--exit-code",REMOTE,
                    "refs/heads/main","refs/heads/staging-approved"])
    need(set(refs.splitlines()) == {SHA+"\trefs/heads/main", SHA+"\trefs/heads/staging-approved"},
         "SOURCE_DRIFT")
    need(not os.path.lexists(CONFIG) and not os.path.lexists(WORKSPACE), "REHEARSAL_EXISTS")
    need(h.pg("SELECT count(*) FROM pg_roles WHERE rolname='"+NAME+"'") == "0", "ROLE_EXISTS")
    h.databases(NAME, False)
    need(h.pg("SELECT count(*) FROM pg_hba_file_rules WHERE error IS NOT NULL") == "0", "HBA_PARSE")
    for kind in ("backup-witness","disposable-restore"):
        record = store.read_protected(RECEIPTS / (kind+"-"+SHA[:12]+".json"))
        need(ra.receipt_problem(record, SHA, PREV, time.time()) is None
             and record.get("kind") == kind, "RECOVERY_RECEIPT_INVALID")


def proposed(old):
    need(h.sha(old) == BASELINE, "HBA_BASELINE_DRIFT")
    new = h.proposal(old, NAME)
    need(new == h.prefix(NAME) + old and new.endswith(old), "HBA_SCOPE")
    return new


def apply(path, old, new, approval_pin):
    metadata = path.lstat()
    backup = Path(tempfile.mkdtemp(prefix="kmj-a892-rehearsal-hba-", dir="/root"))
    f = backup / "pg_hba.conf.original"
    fd = os.open(f, os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd,"wb") as out:
        out.write(old)
        out.flush()
        os.fsync(out.fileno())
    h.sync_dir(backup)
    h.sync_dir(backup.parent)
    print("HBA_BACKUP="+str(f), flush=True)
    try:
        guard(approval_pin)
        h.atomic_replace(path, old, new, metadata)
        h.reload()
        for attempt in range(10):
            try:
                count = h.verify(NAME)
                break
            except ValueError:
                if attempt == 9:
                    raise
                time.sleep(0.3)
        guard(approval_pin)
        need(h.read_hba(path) == new, "HBA_POST_RELOAD_DRIFT")
        print("REHEARSAL_DATABASE_SCOPE_COUNT="+str(count), flush=True)
    except BaseException:
        current = h.read_hba(path)
        if current == new:
            h.atomic_replace(path, new, old, path.lstat())
            h.reload()
            need(h.read_hba(path) == old, "HBA_ROLLBACK_DRIFT")
            print("HBA_ROLLBACK=ORIGINAL_RESTORED_RELOAD_SIGNAL_SENT", flush=True)
        elif current != old:
            print("HBA_ROLLBACK=BLOCKED_UNEXPECTED_DRIFT", flush=True)
        raise


def main():
    p=argparse.ArgumentParser(description=__doc__)
    mode=p.add_mutually_exclusive_group(required=True)
    mode.add_argument("--plan",action="store_true")
    mode.add_argument("--apply",action="store_true")
    p.add_argument("--proposal-sha256",default="")
    p.add_argument("--confirm",default="")
    a=p.parse_args()
    try:
        need(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite", "HOST_ROOT")
        os.umask(0o077)
        lock=Path("/root/.kmj-stage-hba-install.lock")
        fd=os.open(lock,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_CLOEXEC,0o600)
        with os.fdopen(fd,"r+b") as f:
            s=os.fstat(f.fileno())
            need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1
                 and stat.S_IMODE(s.st_mode)==0o600,"LOCK_METADATA")
            fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB)
            pin=protected_approval()
            guard(pin)
            path=Path(h.pg("SHOW hba_file"))
            h.trusted_parent(path)
            old=h.read_hba(path)
            new=proposed(old)
            print("HBA_BASELINE_SHA256="+h.sha(old))
            print("HBA_PROPOSAL_SHA256="+h.sha(new))
            print("EXISTING_HBA_BYTES_PRESERVED=YES")
            if a.apply:
                need(a.confirm=="OWNER_APPROVES_A892_REHEARSAL_ONLY_HBA"
                     and a.proposal_sha256==h.sha(new),"OWNER_PROPOSAL_PIN")
                apply(path,old,new,pin)
                print("REHEARSAL_HBA=PASS_PRE_ROLE_LIVE_ISOLATION")
            else:
                print("REHEARSAL_HBA=PLAN_ONLY")
        return 0
    except (OSError,ValueError,subprocess.SubprocessError) as exc:
        reason=str(exc)
        print("REHEARSAL_HBA=BLOCKED_"+(reason if re.fullmatch("[A-Z_]+",reason) else type(exc).__name__))
        return 2
    finally:
        print("PRODUCTION_APPROVAL_MUTATION=NONE PRODUCTION_ACTIVATION=NOT_ATTEMPTED")


if __name__=="__main__":
    raise SystemExit(main())
