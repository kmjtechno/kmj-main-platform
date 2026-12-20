#!/usr/bin/env python3
"""Owner-reviewed five-lineage upgrade planner. Read-only; no install or start."""
import hashlib
import os
from pathlib import Path
import stat
import subprocess
import sys

OLD = Path("/usr/local/libexec/kmj-v3-dual-local-health-onepass-20261126.py")
OLD_PIN = "c772dd3efb0303523530558b8b233fe2fd62e7fb9d105c3f3533a21be768e0f7"
NEW_PIN = "2bcc3a6509771869958b4ad7c706e4542fc9540ff619e4d1fc8a09a843eca62c"
UNIT = "kmj-v3-dual-local-health.service"
UNIT_PATH = Path("/etc/systemd/system") / UNIT
NEW = OLD.with_name("kmj-v3-dual-local-health-onepass-20261215.py")

def need(ok, reason):
    if not ok:
        raise ValueError(reason)

def read_trusted(path, limit):
    for p in path.parents:
        m = p.lstat()
        need(stat.S_ISDIR(m.st_mode) and m.st_uid == 0 and not m.st_mode & 0o022,
             "UNTRUSTED_PARENT")
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC)
    with os.fdopen(fd, "rb") as f:
        a = os.fstat(f.fileno())
        need(stat.S_ISREG(a.st_mode) and a.st_uid == 0 and a.st_nlink == 1
             and not a.st_mode & 0o022 and 0 < a.st_size <= limit, "UNTRUSTED_FILE")
        raw = f.read(limit + 1)
        b = os.fstat(f.fileno())
        c = path.lstat()
        ident = lambda x: (x.st_dev,x.st_ino,x.st_mode,x.st_uid,x.st_nlink,x.st_size,x.st_mtime_ns,x.st_ctime_ns)
        need(len(raw) == a.st_size and ident(a) == ident(b) == ident(c), "FILE_CHANGED")
        return raw

def digest(raw):
    return hashlib.sha256(raw).hexdigest()

def unit_state():
    props = ("LoadState","ActiveState","MainPID","FragmentPath","DropInPaths","NeedDaemonReload")
    result = subprocess.run(["/usr/bin/systemctl","show","--no-pager",UNIT,
                             *["-p"+p for p in props]],capture_output=True,text=True,
                            check=True,timeout=15)
    return dict(line.split("=",1) for line in result.stdout.splitlines() if "=" in line)

def plan(candidate):
    need(os.geteuid() == 0 and os.uname().nodename.lower() == "kmj-elite","ELITE_ROOT_REQUIRED")
    need(digest(read_trusted(OLD,131072)) == OLD_PIN,"INCUMBENT_PIN_MISMATCH")
    pin = read_trusted(OLD.with_suffix(".sha256"),4096).decode("ascii")
    need(pin == OLD_PIN+"  "+str(OLD)+"\n","INCUMBENT_SIDECAR_MISMATCH")
    a = unit_state()
    need(a.get("LoadState") == "loaded" and a.get("ActiveState") in ("failed","inactive")
         and a.get("MainPID") == "0" and a.get("FragmentPath") == str(UNIT_PATH)
         and a.get("DropInPaths") == "" and a.get("NeedDaemonReload") == "no","UNIT_NOT_QUIESCENT")
    old = read_trusted(UNIT_PATH,32768)
    lines = old.decode("utf-8").splitlines()
    old_pre = "ExecStartPre=/usr/bin/sha256sum --check --status "+str(OLD.with_suffix(".sha256"))
    old_run = "ExecStart=/usr/bin/python3 -I -B "+str(OLD)+" --run-once-local"
    need([x for x in lines if x.startswith("ExecStartPre=")] == [old_pre]
         and [x for x in lines if x.startswith("ExecStart=")] == [old_run],"UNIT_COMMAND_DRIFT")
    need(not os.path.lexists(NEW) and not os.path.lexists(NEW.with_suffix(".sha256")),
         "CANDIDATE_PATH_ALREADY_PRESENT")
    raw = read_trusted(candidate,131072)
    need(digest(raw) == NEW_PIN,"CANDIDATE_PIN_MISMATCH")
    # Compile only the exact reviewed candidate bytes, never mutable file paths.
    ns = {"__name__":"kmj_five_lineage_preflight","__file__":str(candidate)}
    exec(compile(raw,str(candidate),"exec"),ns)
    need(ns["selftest"]() == 0,"SELFTEST_FAILED")
    # Same local-only source admission used by the current recurring service.
    # No remote SFTP operation, snapshot creation or unit start.
    ns["runtime_sources"](local_only=True)
    need(unit_state() == a and read_trusted(UNIT_PATH,32768) == old,
         "UNIT_DRIFT_AFTER_PREFLIGHT")
    print("INCUMBENT_AND_CANDIDATE_PIN=PASS")
    print("INCUMBENT_UNIT_SHA256="+digest(old))
    print("LOCAL_ONLY_CANDIDATE_PREFLIGHT=PASS")
    print("INSTALLATION=NOT_PERFORMED")
    print("BACKUP_AND_PRODUCTION_MUTATION=NO")

if __name__ == "__main__":
    try:
        need(len(sys.argv)==2,"PLAN_CANDIDATE_PATH_REQUIRED")
        plan(Path(sys.argv[1]).absolute())
    except Exception as exc:
        code=str(exc)
        import re
        print("BLOCKER="+(code if re.fullmatch("[A-Z0-9_]{3,96}",code) else type(exc).__name__.upper()))
        print("INSTALLATION=NOT_PERFORMED")
        sys.exit(2)
