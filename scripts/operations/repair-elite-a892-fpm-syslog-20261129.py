#!/usr/bin/env python3
"""Repair confirmed ENXIO startup failure in the standalone a892 FPM only.

Native FPM syslog avoids reopening systemd's stderr socket. The old config
is retained in a root-only backup. No service start, reload, enable, nginx
change, production restart, mount change or approval.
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
import tempfile

OLD_HELPER = "97cc029d54fd5f4b7b9e956523182976ad9a04f8"
OLD_CONFIG = "8fdaa8d774ff6e1a6300436a73c715b317eade75365dde7cee297a5bf6ffd0c6"
UNIT_SHA = "1758661191d04847dcb538bdcde135c8a0d74eae5f62c3d0100fd45432d3c9ef"
GUARD_BLOB = "ef52e58b3dcbef2a3b0db8ed3a8c58e0bcc8c053"
OLD_LINE = b"error_log = /proc/self/fd/2\n"
NEW_LINES = b"error_log = syslog\nsyslog.ident = kmj-stage-a892-fpm\nsyslog.facility = daemon\n"
BASE = Path("/etc/kmj-stage-a892-fpm")
CONF = BASE / "php-fpm.conf"
UNIT = Path("/etc/systemd/system/kmj-stage-a892-fpm.service")
SERVICE = UNIT.name


def need(ok, reason):
    if not ok:
        raise ValueError(reason)


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def blob(raw):
    return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()


def proposal(raw):
    need(sha(raw)==OLD_CONFIG and raw.count(OLD_LINE)==1,"OLD_CONFIG_PIN")
    return raw.replace(OLD_LINE,NEW_LINES,1)


def protected_read(path, limit=65536):
    for parent in path.parents:
        s=parent.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,"PARENT_SCOPE")
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK|os.O_CLOEXEC)
    with os.fdopen(fd,"rb") as f:
        s=os.fstat(f.fileno())
        need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and
             not s.st_mode&0o022 and 0<s.st_size<=limit,"FILE_METADATA")
        raw=f.read(limit+1)
        fp=lambda x:(x.st_dev,x.st_ino,x.st_size,x.st_mode,x.st_mtime_ns,x.st_ctime_ns)
        need(len(raw)==s.st_size and fp(s)==fp(os.fstat(f.fileno()))==fp(path.lstat()),"FILE_DRIFT")
    return raw


def syncdir(path):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def write_temp(directory,raw,mode):
    fd,name=tempfile.mkstemp(prefix=".kmj-fpm-log-repair-",dir=directory)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(raw)
            f.flush()
            os.fchmod(f.fileno(),mode)
            os.fsync(f.fileno())
        return Path(name)
    except BaseException:
        Path(name).unlink(missing_ok=True)
        raise


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--previous-helper",type=Path,required=True)
    p.add_argument("--apply",action="store_true")
    p.add_argument("--confirm",default="")
    a=p.parse_args()
    need(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    need((a.apply and a.confirm=="OWNER_REPAIR_DEDICATED_FPM_LOGGING") or
         (not a.apply and not a.confirm),"CONFIRMATION")
    os.umask(0o077)
    raw=protected_read(a.previous_helper)
    need(blob(raw)==OLD_HELPER,"PREVIOUS_HELPER_PIN")
    h={"__name__":"pinned_previous_helper","__file__":str(a.previous_helper)}
    exec(compile(raw,str(a.previous_helper),"exec"),h)
    call=h["call"]
    lockpath=Path("/run/kmj-main-platform-staging/deploy.lock")
    h["chain"](lockpath.parent)
    fd=os.open(lockpath,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK|os.O_CLOEXEC)
    with os.fdopen(fd,"rb") as lock:
        s=os.fstat(lock.fileno())
        n=lockpath.lstat()
        need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and
             stat.S_IMODE(s.st_mode)==0o600 and (s.st_dev,s.st_ino)==(n.st_dev,n.st_ino),"LOCK_SCOPE")
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        def state():
            need(call(["systemctl","show","kmj-main-platform-staging-deploy.service","-p","ActiveState","--value"])=="inactive","STAGE_DEPLOY_BUSY")
            need(call(["systemctl","show",SERVICE,"-p","ActiveState","--value"])=="inactive","CANDIDATE_NOT_INACTIVE")
            need(call(["systemctl","show",SERVICE,"-p","MainPID","--value"])=="0","CANDIDATE_PID")
            need(call(["systemctl","show",SERVICE,"-p","FragmentPath","--value"])==str(UNIT),"UNIT_FRAGMENT")
            need(not call(["systemctl","show",SERVICE,"-p","DropInPaths","--value"]),"UNIT_DROPINS")
            need(sha(protected_read(UNIT))==UNIT_SHA,"UNIT_PIN")
            need(blob(protected_read(BASE/"storage-guard.php"))==GUARD_BLOB,"GUARD_PIN")
            need(not os.path.lexists(h["SOCKET"]),"SOCKET_EXISTS")
            return h["snapshot"]()
        before=state()
        old=protected_read(CONF)
        need(old==h["config_bytes"](),"OLD_CONFIG_BYTES")
        new=proposal(old)
        print("OLD_CONFIG_SHA256="+sha(old))
        print("NEW_CONFIG_SHA256="+sha(new))
        print("NATIVE_SYSLOG_IDENTITY=kmj-stage-a892-fpm")
        if not a.apply:
            print("FPM_LOG_REPAIR=DRY_RUN_NO_CHANGES")
            return
        backup=Path(tempfile.mkdtemp(prefix="kmj-stage-fpm-log-backup-",dir="/root"))
        saved=backup/"php-fpm.conf"
        with saved.open("xb") as f:
            f.write(old)
            f.flush()
            os.fsync(f.fileno())
        syncdir(backup)
        syncdir(backup.parent)
        print("CONFIG_BACKUP="+str(backup),flush=True)
        temp=write_temp(BASE,new,0o644)
        replaced=False
        try:
            call(["/usr/sbin/php-fpm8.4","-t","--fpm-config",str(temp)])
            need(state()==before and protected_read(CONF)==old,"PRE_REPLACE_DRIFT")
            os.replace(temp,CONF)
            replaced=True
            syncdir(BASE)
            need(protected_read(CONF)==new,"NEW_CONFIG_READBACK")
            call(["/usr/sbin/php-fpm8.4","-t","--fpm-config",str(CONF)])
            need(state()==before,"POST_REPLACE_DRIFT")
        except BaseException:
            if replaced:
                need(protected_read(CONF)==new and protected_read(saved)==old,"ROLLBACK_DRIFT")
                restore=write_temp(BASE,old,0o644)
                os.replace(restore,CONF)
                syncdir(BASE)
                need(protected_read(CONF)==old,"ROLLBACK_READBACK")
                print("FPM_LOG_REPAIR_ROLLBACK=PASS")
            raise
        finally:
            temp.unlink(missing_ok=True)
        print("FPM_CONFIG_TEST=PASS")
        print("FPM_LOG_REPAIR=PASS")
        print("CANDIDATE_STARTED=NO PRODUCTION_RESTART=NO ROUTE_CHANGED=NO")
        print("SECRET_OUTPUT=NONE")


if __name__=="__main__":
    try:
        main()
    except (OSError,ValueError,subprocess.SubprocessError) as e:
        print("FPM_LOG_REPAIR=BLOCKED_"+(str(e) if isinstance(e,ValueError)
              and re.fullmatch(r"[A-Z_]+",str(e)) else type(e).__name__))
        raise SystemExit(2)
