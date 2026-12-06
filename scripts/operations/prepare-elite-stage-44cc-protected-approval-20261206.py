#!/usr/bin/env python3
"""Owner-only exact staging approval. No production approval, pointer or service mutation.
The explicit owner confirmation attests the already performed staging backup,
rollback, storage and zero-additional-cost checks, not production readiness.
"""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import socket
import stat
import subprocess
import sys
import tempfile
import time

H="44cc72666d152a53fc3f52f21c007ca73986312e"
OLD="b2e69decab3acd861e94e11992cd8a4cff4f2b94"
LIVE="platform-f2d4fe2be90e"
APP=Path("/home/kmjstage/releases")/H/"apps/platform"
APPROVAL=Path("/etc/kmj-codebridge/main-platform-staging-approval.json")
RECEIPTS=Path("/var/lib/kmj-release-receipts")
VHOST=Path("/etc/nginx/sites-enabled/staging.kmjtechno.com.conf")
PROPOSAL=APP.parent.parent/"scripts/operations/build-staging-approval-proposal-20261031.py"
CONFIRM="OWNER_ATTEST_STAGE_BACKUP_ROLLBACK_STORAGE_ZERO_ADDITIONAL_COST"
ENV={"PATH":"/usr/sbin:/usr/bin:/sbin:/bin","LANG":"C"}

def require(ok,label):
    if not ok: raise ValueError(label)

def protected(path,limit=262144,private=False):
    for p in path.parents:
        s=p.lstat()
        require(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,"PARENT_SCOPE")
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    with os.fdopen(fd,"rb") as f:
        s=os.fstat(f.fileno())
        require(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&(0o077 if private else 0o022) and 0<s.st_size<=limit,"ROOT_FILE_SCOPE")
        raw=f.read(limit+1)
        t=os.fstat(f.fileno());u=path.lstat()
        stamp=lambda v:(v.st_dev,v.st_ino,v.st_size,v.st_mtime_ns,v.st_ctime_ns)
        require(len(raw)==s.st_size and stamp(s)==stamp(t)==stamp(u),"ROOT_FILE_DRIFT")
        return raw

def module(path,pin):
    raw=protected(path)
    require(hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()==pin,"SOURCE_PIN")
    return runpy.run_path(str(path))

def receipt(kind):
    p=RECEIPTS/(kind+"-"+H[:12]+".json")
    r=json.loads(protected(p,4096,True))
    now=int(time.time())
    require(r.get("schema")=="kmj.release.evidence-receipt.v1" and r.get("kind")==kind
        and r.get("host")=="kmj-elite" and r.get("approvedSha")==H
        and r.get("expectedCurrentRelease")==LIVE and r.get("result")=="pass"
        and isinstance(r.get("capturedAt"),int) and not isinstance(r["capturedAt"],bool)
        and -60<=now-r["capturedAt"]<=14400
        and re.fullmatch(r"[a-f0-9]{64}",str(r.get("artifactSha256"))),"RECEIPT_"+kind.upper().replace("-","_"))
    print(kind.upper().replace("-","_")+"_RECEIPT=PASS",flush=True)

def probe():
    p=subprocess.run(["/usr/bin/curl","--proto","=https","--noproxy","*","--silent","--show-error","--connect-timeout","8","--max-time","25","--dump-header","-","--output","/dev/null","--write-out","KMJ_STATUS=%{http_code}","https://staging.kmjtechno.com/"],cwd="/",env=ENV,capture_output=True,timeout=30,check=False)
    require(p.returncode==0 and p.stdout.endswith(b"KMJ_STATUS=200"),"PUBLIC_HTTPS_STATUS")
    headers=p.stdout.split(b"KMJ_STATUS=")[0].strip().splitlines()
    matches=[x.split(b":",1)[1].strip() for x in headers if x.lower().startswith(b"x-kmj-deploy-sha:")]
    require(matches==[H.encode()],"PUBLIC_HTTPS_SHA")
    print("STAGING_EXACT_PUBLIC_SHA=PASS",flush=True)

def main():
    require(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    require(len(sys.argv)==4 and sys.argv[2:]==["--confirm",CONFIRM],"OWNER_ATTESTATION")
    os.umask(0o077)
    m=module(Path(sys.argv[1]),"1bb4a0e58ffee1b509ad1867333995e1251877a3")
    p=module(PROPOSAL,"7e6953ea21c7e9c8d7b5edbc3007f75a03e7576b")
    lockdir=Path("/run/kmj-main-platform-staging")
    # Same lock path as the guarded runner. Never change the unit or bypass it.
    lockdir.mkdir(mode=0o700,exist_ok=True)
    s=lockdir.lstat()
    require(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,"LOCK_DIR")
    fd=os.open(lockdir/"deploy.lock",os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_NONBLOCK,0o600)
    try:
        s=os.fstat(fd)
        require(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600,"LOCK_SCOPE")
        fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        initial=m["guard"]()
        m["backup"]()
        for k in ("staging-origin","public-qa","rollback-rehearsal"):receipt(k)
        route=VHOST.resolve(strict=True)
        require(route in (VHOST,Path("/etc/nginx/sites-available/staging.kmjtechno.com.conf")),"VHOST_SCOPE")
        require(hashlib.sha256(protected(route)).hexdigest()=="e5b3d60626017088a5198a37e1e866f0e03622f20e01e8f0dd290352493d38dd","MEDIA_ROUTE_PIN")
        require(os.path.samefile(APP/"storage/app","/home/kmjstage/shared/storage-app-b2e69decab3a"),"STORAGE_SCOPE")
        require((APP/"storage/app/private/product-artwork").resolve(strict=True)==Path("/home/kmjstage/shared/product-artwork"),"ARTWORK_SCOPE")
        probe()
        proposal=p["proposal"](H,OLD,LIVE,inspect_elite=True)
        require(proposal["runnerSha256"]=="27f4c1734b15f886f761f60e37b6db9ddc5922737159a1c6089ad081b3b96477"
                and proposal["unitSha256"]=="21e8566433cfbb7c86864844df68295fb1dd420b87ec21aa541a35a1656c9919","RUNNER_UNIT_PIN")
        require(m["guard"]()==initial,"SEAL_DRIFT")
        # These are explicit owner attestations of the completed stage-only
        # evidence. No production approval or admission is created.
        for k in ("backupVerified","rollbackVerified","storageVerified","zeroAdditionalCostVerified"):
            require(proposal[k] is False,"PROPOSAL_SCHEMA")
            proposal[k]=True
        old=protected(APPROVAL,4096)
        archive=Path(tempfile.mkdtemp(prefix="kmj-stage-approval-44cc-",dir="/root"))
        (archive/"previous-approval.json").write_bytes(old)
        data=(json.dumps(proposal,sort_keys=True,indent=2)+"\n").encode()
        tmpfd,tmp=tempfile.mkstemp(prefix=".kmj-stage-approval-",dir=APPROVAL.parent)
        try:
            with os.fdopen(tmpfd,"wb") as f:
                os.fchmod(f.fileno(),0o600)
                f.write(data);f.flush();os.fsync(f.fileno())
            require(protected(APPROVAL,4096)==old,"APPROVAL_DRIFT")
            os.replace(tmp,APPROVAL)
            d=os.open(APPROVAL.parent,os.O_RDONLY|os.O_DIRECTORY)
            try:os.fsync(d)
            finally:os.close(d)
        finally:
            if os.path.lexists(tmp):os.unlink(tmp)
        require(protected(APPROVAL,4096,True)==data,"APPROVAL_READBACK")
        print("STAGING_APPROVAL_BACKUP="+str(archive),flush=True)
        print("STAGING_PROTECTED_APPROVAL=READY",flush=True)
        print("STAGING_POINTER=UNCHANGED PRODUCTION_APPROVAL=UNCHANGED PRODUCTION_POINTER=UNCHANGED",flush=True)
    finally:os.close(fd)

if __name__=="__main__":
    try:main()
    except (Exception,KeyboardInterrupt) as e:
        s=str(e)
        print("STAGING_PROTECTED_APPROVAL=BLOCKED_"+(s if re.fullmatch(r"[A-Z0-9_]+",s) else type(e).__name__),flush=True)
        sys.exit(2)
