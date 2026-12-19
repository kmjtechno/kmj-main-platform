#!/usr/bin/env python3
"""Fixed complete manifest-capacity migration from the pinned first repair.

Default mode only checks source, incumbent and target paths. Apply requires
the owner to stop the specific backup timer, not production services.
Original bundle, guard, rollback unit and all backup data are retained.
No fresh backup, restore, release admission or production activation here.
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

OLD=Path("/usr/local/libexec/kmj-v3-dual-local-health-manifest-20261215.py")
OLD_PIN="5c72a8d2c0762b14258fe5a483893bef6a06a1470a630c6da4719f7f79e40a30"
NEW=OLD.with_name("kmj-v3-dual-local-health-manifest-complete-20261215.py")
ORIGINAL=OLD.with_name("kmj-v3-dual-local-health-onepass-20261215.py")
ORIGINAL_UNIT_PIN="335042633a6792653c3ffee705a0b14b686f16be291f5c0275e9418b9e75627e"
UNIT="kmj-v3-dual-local-health.service"
UNIT_PATH=Path("/etc/systemd/system")/UNIT
TIMER="kmj-v3-dual-local-health.timer"
LOCK=Path("/run/lock/kmj-v3-five-lineage-install.lock")
RECEIPT=UNIT_PATH.with_name(UNIT+".pre-manifest-complete-20261215")
BASE=Path("/usr/local/libexec/kmj-v3-owner-sources-certbot-manifest-20261215")
OLD_RUNTIME=Path("/usr/local/libexec/kmj-offsite-dual-local-v3-certbot-manifest-20261215")
NEW_BASE=Path("/usr/local/libexec/kmj-v3-owner-sources-certbot-manifest-complete-20261215")
NEW_RUNTIME=Path("/usr/local/libexec/kmj-offsite-dual-local-v3-certbot-manifest-complete-20261215")
STAGE=Path("/var/backups/kmj-v3-private-stage")
PUB="KMJ_OFFSITE_V3_LOCAL_DAILY_PUBLISHER_REVIEW_20261115.py"
PINS={
    "KMJ_OFFSITE_V3_DUAL_ARTIFACT_POLICY_REVIEW_20261115.py":"2d3fdc5456c3ee7a75fdb133fdab5e7713e036ed659cc7008c5ec2a8df0139c7",
    "KMJ_OFFSITE_V3_LOCAL_CIPHER_PUBLISHER_REVIEW_20261115.py":"22c85a6a5e239055b69697d47c733e7afe07c9c5cd74cf70478d3577dc3ebc3f",
    PUB:"d005e15767fee9834761f5ba1a7581484ea675fa4bb99b1641da0cb79c23b0dd",
    "KMJ_OFFSITE_V3_DAILY_SOURCE_BUILDER_REVIEW_20261115.py":"ef310b88c2a2295c2fd7126f7e560372a164771c1baba872e5396755041a20fc",
    "KMJ_OFFSITE_V3_TRANSFER_BOUND_TRANSACTION_REVIEW_20261115.py":"cebc9366412ef689e4887d0ebac958989842c55fade1feff607f754c1bd209ea",
    "KMJ_OFFSITE_V3_PINNED_V2_ADMISSION_REVIEW_20261115.py":"a476833c2185f2271693ee5f957fc1434a782284a9c0050001ca3b2fd44594ed",
}

CAP=16777216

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


def replace_once(raw,old,new):
    need(raw.count(old)==1,"EXACT_SOURCE_ANCHOR_DRIFT")
    return raw.replace(old,new,1)

def expected_sources(original,guard):
    # The installed publisher has two distinct independent readers.
    need(b"80<=mstat.st_size<=16777216" in original and
         b"os.read(mf,16777217)" in original,"FIRST_VALIDATOR_NOT_REPAIRED")
    old=b'        if not 80<=st.st_size<=65536:\n            raise Deny("SNAPSHOT_MANIFEST_SIZE_UNEXPECTED")\n        raw=os.read(f,65537)'
    new=b'        if not 80<=st.st_size<=16777216:\n            raise Deny("SNAPSHOT_MANIFEST_SIZE_UNEXPECTED")\n        raw=os.read(f,16777217)'
    pub=replace_once(original,old,new)
    # Deny any remaining old reader or old capacity in this exact publisher.
    import ast
    tree=ast.parse(pub)
    for node in ast.walk(tree):
        if isinstance(node,ast.FunctionDef) and node.name in ("snapshot_manifest","pgdump_and_manifest"):
            need(not any(isinstance(x,ast.Constant) and type(x.value) is int and
                         x.value in (64000,64001,65536,65537) for x in ast.walk(node)),
                 "LEGACY_MANIFEST_LIMIT_REMAINS")
    updated=replace_once(guard,str(BASE).encode(),str(NEW_BASE).encode())
    updated=replace_once(updated,str(OLD_RUNTIME).encode(),str(NEW_RUNTIME).encode())
    updated=replace_once(updated,PINS[PUB].encode(),digest(pub).encode())
    need(b"if len(fresh)>16777216" in updated and
         b"os.read(mf,16777217)" in updated,"GUARD_CAPACITY_DRIFT")
    compile(pub,PUB,"exec")
    compile(updated,str(NEW),"exec")
    return pub,updated

def verify_existing_stage(pub):
    # Read only a fixed root-private unpublished stage. The candidate's actual
    # full verify_snapshot, not a synthetic manifest size test, must pass.
    import re
    import types
    st=STAGE.lstat()
    need(stat.S_ISDIR(st.st_mode) and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o700,
         "STAGE_ROOT_UNTRUSTED")
    names=sorted(p.name for p in STAGE.iterdir()
                 if re.fullmatch(r"stage-20261215T06[0-9]{4}Z",p.name))
    need(bool(names),"NO_RECENT_FAILED_STAGE")
    path=STAGE/names[-1]
    mod=types.ModuleType("kmj_reviewed_manifest_fixture")
    mod.__file__=str(BASE/PUB)
    exec(compile(pub,mod.__file__,"exec"),mod.__dict__)
    fd=mod.private_dir_fd(path,0)
    try:
        # No publish or write operation. Existing snapshot must be complete
        # as built, with exact manifest coverage and digest verification.
        result=mod.verify_snapshot(fd,0,{0})
        need(isinstance(result,tuple) and len(result)==2,"SNAPSHOT_VERIFY_CONTRACT_DRIFT")
        print("PHYSICAL_EXISTING_STAGE_FULL_VALIDATION=PASS")
    finally:
        os.close(fd)

def incumbent_unit(original):
    need(digest(original)==ORIGINAL_UNIT_PIN,"ORIGINAL_UNIT_PIN_DRIFT")
    for suffix in (".sha256",".py"):
        # exact original unit bytes already pinned; reproduce first installation
        old=str(ORIGINAL.with_suffix(suffix)).encode()
        new=str(OLD.with_suffix(suffix)).encode()
        original=replace_once(original,old,new)
    return original

def plan():
    need(os.geteuid()==0 and os.uname().nodename.lower()=="kmj-elite","ELITE_ROOT_REQUIRED")
    a=unit_state()
    need(a.get("LoadState")=="loaded" and a.get("ActiveState") in ("failed","inactive")
        and a.get("MainPID")=="0" and a.get("FragmentPath")==str(UNIT_PATH)
        and a.get("DropInPaths")=="" and a.get("NeedDaemonReload")=="no","UNIT_NOT_QUIESCENT")
    for path in (NEW,NEW.with_suffix(".sha256"),NEW_BASE,NEW_RUNTIME,RECEIPT):
        need(not os.path.lexists(path),"CREATE_ONLY_TARGET_EXISTS")
    original=read_trusted(UNIT_PATH.with_name(UNIT+".pre-manifest-20261215"),32768)
    old=read_trusted(UNIT_PATH,32768)
    need(old==incumbent_unit(original),"CURRENT_UNIT_DRIFT")
    new=rewrite_unit(old)
    old_guard=read_trusted(OLD,131072)
    need(digest(old_guard)==OLD_PIN,"INCUMBENT_GUARD_DRIFT")
    need(read_trusted(OLD.with_suffix(".sha256"),4096)==(OLD_PIN+"  "+str(OLD)+"\n").encode(),"INCUMBENT_SIDECAR_DRIFT")
    originals={}
    for name,pin in PINS.items():
        raw=read_trusted(BASE/name,131072)
        need(digest(raw)==pin and read_trusted(OLD_RUNTIME/name,131072)==raw,"INCUMBENT_BUNDLE_DRIFT")
        originals[name]=raw
    pub,guard=expected_sources(originals[PUB],old_guard)
    sources={**originals,PUB:pub}
    verify_existing_stage(pub)
    print("CANDIDATE_PUBLISHER_SHA256="+digest(pub))
    print("CANDIDATE_GUARD_SHA256="+digest(guard))
    need(unit_state()==a and read_trusted(UNIT_PATH,32768)==old,"UNIT_DRIFT")
    print("EXACT_CAPACITY_CANDIDATE_PLAN=PASS")
    print("CURRENT_UNIT_SHA256="+digest(old))
    print("CANDIDATE_SOURCE_PINS=PASS")
    return old,new,guard,sources

def create_bundle(path,sources):
    os.mkdir(path,0o700)
    syncdir(path.parent)
    for name,raw in sources.items():
        create_only(path/name,raw)
        need(read_trusted(path/name,131072)==raw,"INSTALLED_BUNDLE_PIN_DRIFT")
    syncdir(path)

def apply(confirm,publisher_pin,guard_pin):
    need(confirm=="OWNER_INSTALL_REVIEWED_COMPLETE_MANIFEST_CAPACITY","EXPLICIT_OWNER_CONFIRMATION_REQUIRED")
    need(os.geteuid()==0 and os.uname().nodename.lower()=="kmj-elite","ELITE_ROOT_REQUIRED")
    fd=os.open(LOCK,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_CLOEXEC,0o600)
    try:
        st=os.fstat(fd)
        need(stat.S_ISREG(st.st_mode) and st.st_uid==0 and st.st_nlink==1 and stat.S_IMODE(st.st_mode)==0o600,"LOCK_UNTRUSTED")
        fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        quiesced()
        old,new,guard,sources=plan()
        need(digest(sources[PUB])==publisher_pin and digest(guard)==guard_pin,"PHYSICAL_CANDIDATE_PIN_MISMATCH")
        mode=stat.S_IMODE(UNIT_PATH.lstat().st_mode)
        create_only(RECEIPT,old)
        create_bundle(NEW_BASE,sources)
        create_bundle(NEW_RUNTIME,sources)
        create_only(NEW,guard)
        create_only(NEW.with_suffix(".sha256"),(guard_pin+"  "+str(NEW)+"\n").encode())
        need(read_trusted(NEW,131072)==guard,"INSTALLED_GUARD_DRIFT")
        ns={"__name__":"kmj_manifest_preflight","__file__":str(NEW)}
        exec(compile(guard,str(NEW),"exec"),ns)
        need(ns["selftest"]()==0,"CANDIDATE_SELFTEST_FAILED")
        ns["runtime_sources"](local_only=True)
        print("CANDIDATE_LOCAL_ONLY_PREFLIGHT=PASS")
        quiesced()
        need(read_trusted(UNIT_PATH,32768)==old,"UNIT_DRIFT_BEFORE_SWITCH")
        try:
            swap_unit(old,new,mode)
            systemctl("daemon-reload")
            quiesced()
            need(read_trusted(UNIT_PATH,32768)==new,"NEW_UNIT_BYTES_MISMATCH")
            info=unit_state()
            need(info.get("NeedDaemonReload")=="no" and info.get("FragmentPath")==str(UNIT_PATH)
                and info.get("DropInPaths")=="","NEW_UNIT_READBACK_FAILED")
            need(str(NEW)+" --run-once-local" in systemctl("show",UNIT,"-p","ExecStart","--value")
                and str(NEW.with_suffix(".sha256")) in systemctl("show",UNIT,"-p","ExecStartPre","--value"),"NEW_UNIT_COMMAND_READBACK_FAILED")
        except BaseException:
            if read_trusted(UNIT_PATH,32768)==new:
                swap_unit(new,old,mode)
                systemctl("daemon-reload")
                print("INCUMBENT_UNIT_RESTORED=YES")
            raise
        print("COMPLETE_MANIFEST_CAPACITY_INSTALL=PASS")
        print("INCUMBENT_UNIT_BACKUP="+str(RECEIPT))
        print("BACKUP_NOT_STARTED=YES TIMER_RESTART_NOT_PERFORMED")
    finally:
        os.close(fd)

if __name__=="__main__":
    parser=argparse.ArgumentParser()
    parser.add_argument("--apply",action="store_true")
    parser.add_argument("--confirm")
    parser.add_argument("--publisher-sha256")
    parser.add_argument("--guard-sha256")
    args=parser.parse_args()
    try:
        if args.apply:apply(args.confirm,args.publisher_sha256,args.guard_sha256)
        else:
            plan()
            print("INSTALLATION=NOT_PERFORMED")
    except Exception as exc:
        import re
        code=str(exc)
        print("BLOCKER="+(code if re.fullmatch("[A-Z0-9_]{3,96}",code) else type(exc).__name__.upper()))
        print("INSTALL_RESULT=BLOCKED_REVIEW_EXISTING_EVIDENCE")
        sys.exit(2)
    finally:
        print("PRODUCTION_RELEASE_MUTATION=NO")
