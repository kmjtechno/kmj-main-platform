#!/usr/bin/env python3
"""Candidate owner-only five-lineage guard installer. Default read-only plan.
Requires independent review of immutable source, exact pins, and a quiesced
backup timer before explicit apply. Never starts a backup or changes certs.
"""
import argparse
import fcntl
import hashlib
import os
from pathlib import Path
import stat
import subprocess
import sys
import tempfile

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
    return old, raw, a


TIMER = "kmj-v3-dual-local-health.timer"
LOCK = Path("/run/lock/kmj-v3-five-lineage-install.lock")
RECEIPT = UNIT_PATH.with_name(UNIT+".pre-20261215")

def rewrite_unit(old):
    old_pre = ("ExecStartPre=/usr/bin/sha256sum --check --status "+str(OLD.with_suffix(".sha256"))).encode()
    old_run = ("ExecStart=/usr/bin/python3 -I -B "+str(OLD)+" --run-once-local").encode()
    new_pre = old_pre.replace(str(OLD.with_suffix(".sha256")).encode(),str(NEW.with_suffix(".sha256")).encode())
    new_run = old_run.replace(str(OLD).encode(),str(NEW).encode())
    lines = old.splitlines(keepends=True)
    need(sum(x.rstrip(b"\r\n")==old_pre for x in lines)==1 and
         sum(x.rstrip(b"\r\n")==old_run for x in lines)==1,"UNIT_COMMAND_DRIFT")
    need(sum(x.startswith(b"ExecStartPre=") for x in lines)==1 and
         sum(x.startswith(b"ExecStart=") for x in lines)==1,"UNIT_COMMAND_DRIFT")
    return b"".join(x.replace(old_pre,new_pre,1) if x.rstrip(b"\r\n")==old_pre else
                    x.replace(old_run,new_run,1) if x.rstrip(b"\r\n")==old_run else x for x in lines)

def systemctl(*args):
    return subprocess.run(["/usr/bin/systemctl",*args],check=True,timeout=30,
                          capture_output=True,text=True).stdout.strip()

def quiesced():
    need(systemctl("show",TIMER,"-p","ActiveState","--value")=="inactive",
         "OWNER_TIMER_QUIESCENCE_REQUIRED")
    need(unit_state().get("ActiveState") in ("failed","inactive")
         and unit_state().get("MainPID")=="0","BACKUP_SERVICE_NOT_QUIESCENT")
    for unit in (UNIT,TIMER):
        job=systemctl("show",unit,"-p","Job","--value")
        need(job in ("","0","0 /"),"BACKUP_JOB_PRESENT")

def syncdir(path):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try: os.fsync(fd)
    finally: os.close(fd)

def create_only(path, raw, mode=0o600):
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW|os.O_CLOEXEC,mode)
    with os.fdopen(fd,"wb") as f:
        os.fchmod(f.fileno(),mode)
        f.write(raw); f.flush(); os.fsync(f.fileno())
    syncdir(path.parent)

def swap_unit(expected, replacement, mode):
    need(read_trusted(UNIT_PATH,32768)==expected,"UNIT_BYTES_CHANGED")
    fd,name=tempfile.mkstemp(prefix=".kmj-v3-unit-",dir=UNIT_PATH.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            os.fchmod(f.fileno(),mode)
            f.write(replacement); f.flush(); os.fsync(f.fileno())
        need(read_trusted(UNIT_PATH,32768)==expected,"UNIT_BYTES_CHANGED")
        os.replace(name,UNIT_PATH); syncdir(UNIT_PATH.parent)
    finally:
        if os.path.exists(name): os.unlink(name)

def apply(candidate, expected_unit, confirm):
    need(confirm=="OWNER_INSTALL_REVIEWED_FIVE_LINEAGE_GUARD","EXPLICIT_OWNER_CONFIRMATION_REQUIRED")
    need(os.geteuid()==0 and os.uname().nodename.lower()=="kmj-elite","ELITE_ROOT_REQUIRED")
    fd=os.open(LOCK,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_CLOEXEC,0o600)
    try:
        st=os.fstat(fd)
        need(stat.S_ISREG(st.st_mode) and st.st_uid==0 and st.st_nlink==1 and
             stat.S_IMODE(st.st_mode)==0o600,"INSTALL_LOCK_UNTRUSTED")
        fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        quiesced()
        old,raw,state=plan(candidate)
        need(digest(old)==expected_unit,"EXPECTED_UNIT_SHA_MISMATCH")
        mode=stat.S_IMODE(UNIT_PATH.lstat().st_mode)
        new=rewrite_unit(old)
        quiesced()
        need(unit_state()==state and read_trusted(UNIT_PATH,32768)==old,"UNIT_DRIFT_BEFORE_INSTALL")
        need(not os.path.lexists(RECEIPT),"INSTALL_RECOVERY_EVIDENCE_EXISTS")
        create_only(RECEIPT,old)
        create_only(NEW,raw)
        create_only(NEW.with_suffix(".sha256"),(NEW_PIN+"  "+str(NEW)+"\n").encode("ascii"))
        need(digest(read_trusted(NEW,131072))==NEW_PIN,"INSTALLED_PIN_MISMATCH")
        quiesced()
        try:
            swap_unit(old,new,mode)
            systemctl("daemon-reload")
            quiesced()
            need(read_trusted(UNIT_PATH,32768)==new,"NEW_UNIT_BYTES_MISMATCH")
            info=unit_state()
            need(info.get("NeedDaemonReload")=="no" and info.get("FragmentPath")==str(UNIT_PATH)
                 and info.get("DropInPaths")=="","NEW_UNIT_READBACK_FAILED")
            need(str(NEW)+" --run-once-local" in systemctl("show",UNIT,"-p","ExecStart","--value")
                 and str(NEW.with_suffix(".sha256")) in systemctl("show",UNIT,"-p","ExecStartPre","--value"),
                 "NEW_UNIT_COMMAND_READBACK_FAILED")
        except BaseException:
            if read_trusted(UNIT_PATH,32768)==new:
                swap_unit(new,old,mode)
                systemctl("daemon-reload")
                print("INCUMBENT_UNIT_RESTORED=YES")
            raise
        print("FIVE_LINEAGE_INSTALL=PASS")
        print("INCUMBENT_UNIT_BACKUP="+str(RECEIPT))
        print("BACKUP_NOT_STARTED=YES TIMER_RESTART_NOT_PERFORMED")
        print("PRODUCTION_MUTATION=NO")
    finally:
        os.close(fd)

if __name__=="__main__":
    parser=argparse.ArgumentParser()
    parser.add_argument("candidate",type=Path)
    parser.add_argument("--apply",action="store_true")
    parser.add_argument("--expected-unit-sha256")
    parser.add_argument("--confirm")
    args=parser.parse_args()
    try:
        if args.apply:
            apply(args.candidate.absolute(),args.expected_unit_sha256,args.confirm)
        else:
            plan(args.candidate.absolute())
    except Exception as exc:
        import re
        code=str(exc)
        print("BLOCKER="+(code if re.fullmatch("[A-Z0-9_]{3,96}",code) else type(exc).__name__.upper()))
        print("INSTALL_RESULT=BLOCKED_REVIEW_EXISTING_EVIDENCE")
        sys.exit(2)
