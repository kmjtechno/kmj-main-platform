#!/usr/bin/env python3
"""Owner-authorized exact staging vhost transaction; never production deployment.

Requires the independently reviewed route proposal, four fresh protected recovery
receipts, actual stage migration/continuity readback and dedicated FPM health.
Legacy symlink and legacy staging approval are not changed. The legacy
pointer-based runner is not invoked. This is a separately authorized route-only
maintenance operation, not a claim that the legacy supervisor gate is green.
"""
import argparse
import collections
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import socket
import signal
import stat
import subprocess
import sys
import tempfile
import time

SHA = "a892b0d5d851129a9d8ed00c1af1390da6ee584f"
PREV = "platform-457481eb652f"
OLD = "c619e1d581cc298dbf6fa616eb1835b22ad42d923e112d18265dc45b5d91fb33"
NEW = "01031d4d5bf8ff6ab11bea193b6a481bb7bc8a609e3a2234e6dc8a4ac0de837d"
WORK = Path("/root/kmj-a892-origin-validation.SNNG5I7E")
TOOLKIT = Path("/root/kmj-a892-backup-receipts.BC3IzOPh")
BACKUP = Path("/root/kmj-a892-stage-verified-backup.YmQjcYDf")
CONF = Path("/etc/nginx/sites-available/staging.kmjtechno.com.conf")
ENABLED = Path("/etc/nginx/sites-enabled/staging.kmjtechno.com.conf")
APP = Path("/home/kmjstage/releases")/SHA/"apps/platform"
APPROVALS = (
    Path("/etc/kmj-codebridge/main-platform-staging-approval.json"),
    Path("/etc/kmj-codebridge/main-platform-production-release.json"),
)
ENV = {"PATH":"/usr/sbin:/usr/bin:/sbin:/bin","LANG":"C","HOME":"/root"}
SEC = ("strict-transport-security","content-security-policy","referrer-policy",
       "x-content-type-options","x-frame-options","x-robots-tag")
ROUTES = ("/","/login","/products")
PINS = {
    WORK/"planner.py":"cb7b665c2b8cc7db67f21ed04df8a9556ed93387",
    WORK/"health.py":"4e6d2eb9e06f85062204cf0c7b5d9545003d8f80",
    TOOLKIT/"release_admission_receipts.py":"413ea041ee8ae2200cffd86d54acbb72afada94b",
    TOOLKIT/"release_receipt_store.py":"e7364995004cbf5a2372b08fb09ba20197f55e9e",
    TOOLKIT/"main_platform_autopublish_gate.py":"2da9259a7823117400ce477dc9c2361298bad31b",
}

def need(ok, reason):
    if not ok:
        raise ValueError(reason)

def digest(data):
    return hashlib.sha256(data).hexdigest()

def read(path, limit=8*1024*1024):
    for parent in path.parents:
        s=parent.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,
             "PARENT_TRUST")
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_CLOEXEC|os.O_NONBLOCK)
    with os.fdopen(fd,"rb") as f:
        s=os.fstat(f.fileno())
        need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1
             and not s.st_mode&0o022 and 0<s.st_size<=limit,"FILE_TRUST")
        raw=f.read(limit+1)
        t=os.fstat(f.fileno())
        need(len(raw)==s.st_size and (s.st_dev,s.st_ino,s.st_mtime_ns,s.st_ctime_ns)==
             (t.st_dev,t.st_ino,t.st_mtime_ns,t.st_ctime_ns),"FILE_DRIFT")
        return raw

def run(argv, timeout=45, env=ENV):
    p=subprocess.run(argv,env=env,cwd="/",capture_output=True,timeout=timeout)
    need(p.returncode==0,"COMMAND_FAILED")
    return p.stdout+p.stderr

def nginx_dump(argv=None):
    # Match the original evidence capture: stderr and stdout are merged by
    # the subprocess, not concatenated after execution.
    p=subprocess.run(argv or ["/usr/sbin/nginx","-T"],env=ENV,cwd="/",
                     stdout=subprocess.PIPE,stderr=subprocess.STDOUT,timeout=45)
    need(p.returncode==0 and len(p.stdout)<=8*1024*1024,"NGINX_TEST")
    return p.stdout

def sections(raw):
    parts=re.split(rb"(?m)^# configuration file ([^\r\n]+):\r?\n",raw)
    need(len(parts)>=3 and len(parts)%2==1,"NGINX_DUMP")
    out={}
    for i in range(1,len(parts),2):
        need(parts[i] not in out,"NGINX_DUPLICATE")
        out[parts[i]]=parts[i+1]
    return out

def compare(old,new):
    a,b=sections(old),sections(new)
    need(a.keys()==b.keys(),"NGINX_FILES_DRIFT")
    changes={k for k in a if a[k]!=b[k]}
    need(len(changes)==1 and changes<={
        str(CONF).encode(),str(ENABLED).encode()},"NGINX_SCOPE")
    return b

def header_map(raw):
    blocks=re.split(rb"\r?\n\r?\n",raw.strip())
    blocks=[x for x in blocks if re.match(rb"HTTP/\S+ \d{3}(?:\s|$)",x)]
    need(bool(blocks),"TLS_HEADERS")
    lines=blocks[-1].splitlines()
    status=int(lines[0].split()[1])
    h=collections.defaultdict(list)
    for line in lines[1:]:
        name,sep,value=line.partition(b":")
        if sep:
            h[name.decode("ascii").lower()].append(value.strip().decode("ascii","strict"))
    return status,h

def fetch(host,path):
    p=subprocess.run(["/usr/bin/curl","--proto","=https","--silent","--show-error",
                      "--connect-timeout","8","--max-time","20","--max-redirs","0",
                      "--dump-header","-","--output","/dev/null",
                      "https://"+host+path],env=ENV,cwd="/",capture_output=True,timeout=25)
    need(p.returncode==0 and 0<len(p.stdout)<=65536,"TLS_REQUEST_FAILED")
    return header_map(p.stdout)

def security(h):
    for name in SEC:
        need(bool(h.get(name)),"SECURITY_HEADER_MISSING")
    need(set(x.lower() for x in h["x-content-type-options"])=={"nosniff"},"NOSNIFF")
    need(len(h["content-security-policy"])==len(h["strict-transport-security"])==
         len(h["x-frame-options"])==len(h["referrer-policy"])==1,"SECURITY_CONFLICT")
    return {name:sorted(set(h[name])) for name in SEC}

def validate_new(status,h,baseline):
    need(status==200,"STAGE_HTTP")
    need(h.get("x-kmj-deploy-sha")==[SHA],"DEPLOY_HEADER")
    need(any(re.search(r"(?:^|,)\s*no-store(?:\s*,|$)",v,re.I)
             for v in h.get("cache-control",[])),"NO_STORE")
    need(security(h)==baseline,"SECURITY_HEADER_DRIFT")
    need(not any("public" in {v.strip() for v in x.lower().split(",")} for x in h.get("cache-control",[])),
         "PUBLIC_CACHE")
    need(not any(x.lower()=="hit" for x in h.get("cf-cache-status",[])),"CACHE_HIT")

def pg(db,sql):
    env=dict(ENV,PGHOST="/var/run/postgresql",PGPORT="5432",PGUSER="postgres",
             PGOPTIONS="-c default_transaction_read_only=on")
    return run(["/usr/sbin/runuser","-u","postgres","--","/usr/bin/psql","-X","-w",
                "-Atq","-v","ON_ERROR_STOP=1","-d",db,"-c",sql],env=env).decode().strip()

def verify_data():
    need(pg("postgres","SELECT datallowconn || ':' || datconnlimit FROM pg_database WHERE datname='kmj_stage_2026'")=="true:-1","STAGE_DB_POLICY")
    names=pg("kmj_stage_2026",'SELECT migration FROM migrations ORDER BY migration COLLATE "C"')
    prior=read(BACKUP/"migrations.disposable",65536).decode().strip()
    need(names==prior and len(names.splitlines())==70,"STAGE_MIGRATIONS")
    for table in ("users","organizations","products"):
        actual=pg("kmj_stage_2026","SELECT count(*) || ':' || coalesce(md5(string_agg(id::text, ',' ORDER BY id::text)), '') FROM "+table)
        need(actual==read(BACKUP/(table+".before"),256).decode().strip(),"CORE_DATA_DRIFT")

def verify_receipts():
    sys.path.insert(0,str(TOOLKIT))
    import release_admission_receipts as ra
    import release_receipt_store as store
    for kind in ("backup-witness","disposable-restore","rollback-rehearsal","migration-storage"):
        record=store.read_protected(Path("/var/lib/kmj-release-receipts")/(kind+"-"+SHA[:12]+".json"))
        need(record.get("kind")==kind and ra.receipt_problem(record,SHA,PREV,time.time()) is None,
             "RECOVERY_RECEIPT_INVALID")

def approvals():
    return tuple(digest(read(p,65536)) for p in APPROVALS)

def sync_dir(path):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try: os.fsync(fd)
    finally: os.close(fd)

def replace(expected,payload):
    need(read(CONF)==expected,"ROUTE_CONTENT_DRIFT")
    s=CONF.lstat()
    need(not os.listxattr(CONF,follow_symlinks=False),"CONFIG_XATTR")
    fd,tmp=tempfile.mkstemp(prefix=".kmj-stage-route-",dir=CONF.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(payload)
            f.flush()
            os.fchown(f.fileno(),s.st_uid,s.st_gid)
            os.fchmod(f.fileno(),stat.S_IMODE(s.st_mode))
            os.fsync(f.fileno())
        t=CONF.lstat()
        need((s.st_dev,s.st_ino,s.st_ctime_ns)==(t.st_dev,t.st_ino,t.st_ctime_ns)
             and read(CONF)==expected,"ROUTE_INODE_DRIFT")
        os.replace(tmp,CONF)
        sync_dir(CONF.parent)
    finally:
        if os.path.lexists(tmp): os.unlink(tmp)

def production():
    status,h=fetch("kmjtechno.com","/")
    need(status==200,"PRODUCTION_HTTP")
    return h.get("x-kmj-deploy-sha",[])

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    mode=parser.add_mutually_exclusive_group(required=True)
    mode.add_argument("--plan",action="store_true")
    mode.add_argument("--apply",action="store_true")
    parser.add_argument("--proposal-sha256",default="")
    parser.add_argument("--confirm",default="")
    a=parser.parse_args()
    need(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    os.umask(0o077)
    for path,pin in PINS.items():
        raw=read(path)
        need(hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()==pin,"SOURCE_PIN")
    planner=runpy.run_path(str(WORK/"planner.py"))
    health=runpy.run_path(str(WORK/"health.py"))
    lock=os.open("/run/kmj-main-platform-staging/deploy.lock",os.O_RDONLY|os.O_NOFOLLOW)
    with os.fdopen(lock,"rb") as f:
        s=os.fstat(f.fileno())
        need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1
             and stat.S_IMODE(s.st_mode)==0o600,"LOCK_TRUST")
        fcntl.flock(f,fcntl.LOCK_EX|fcntl.LOCK_NB)
        planner["main"]()
        old=read(CONF); new=planner["proposal"](old)
        need(digest(old)==OLD and digest(new)==NEW and
             read(WORK/"original.conf")==old and read(WORK/"proposed.conf")==new,"ROUTE_PINS")
        verify_receipts()
        verify_data()
        ap=approvals()
        health["public_http"]()
        baseline={}
        for path in ROUTES:
            status,h=fetch("staging.kmjtechno.com",path)
            need(status==200,"BASELINE_HTTP")
            baseline[path]=(security(h),h.get("x-kmj-deploy-sha",[]))
        need(fetch("staging.kmjtechno.com","/register")[0]==403,"REGISTER_DENIAL")
        prod=production()
        live=nginx_dump()
        # New config is tested in a private mount namespace, no live write.
        proposed=nginx_dump(["/usr/bin/unshare","--mount","--propagation","private",
                      "/bin/bash","-Eeuo","pipefail","-c",
                      'mount --bind "$1" "$2"; /usr/sbin/nginx -T',
                      "--",str(WORK/"proposed.conf"),str(CONF)])
        expected=compare(live,proposed)
        need(sections(live)==sections(read(WORK/"nginx-effective.live")) and
             expected==sections(read(WORK/"nginx-effective.private")),"EFFECTIVE_CONFIG_DRIFT")
        print("ROUTE_ONLY_PREFLIGHT=PASS",flush=True)
        if a.plan:
            print("STAGING_ROUTE=PLAN_ONLY")
            return
        need(a.confirm=="OWNER_APPROVES_A892_ROUTE_ONLY_STAGING" and a.proposal_sha256==NEW,
             "OWNER_ROUTE_APPROVAL")
        planner["check_pointers"]()
        need(approvals()==ap and read(CONF)==old,"APPROVAL_OR_ROUTE_DRIFT")
        backup=Path(tempfile.mkdtemp(prefix="kmj-a892-route-rollback-",dir="/root"))
        (backup/"original.conf").write_bytes(old)
        (backup/"proposed.conf").write_bytes(new)
        for file in (backup/"original.conf",backup/"proposed.conf"):
            with file.open("rb") as handle: os.fsync(handle.fileno())
        sync_dir(backup); sync_dir(backup.parent)
        print("ROUTE_ROLLBACK_DIRECTORY="+str(backup),flush=True)
        def interrupted(signum,frame):
            raise RuntimeError("OWNER_INTERRUPTED")
        signal.signal(signal.SIGINT,interrupted)
        signal.signal(signal.SIGTERM,interrupted)
        try:
            replace(old,new)
            need(sections(nginx_dump())==expected,"INSTALLED_EFFECTIVE_CONFIG")
            run(["/usr/bin/systemctl","reload","nginx"])
            for attempt in range(6):
                try:
                    for path in ROUTES:
                        status,h=fetch("staging.kmjtechno.com",path)
                        validate_new(status,h,baseline[path][0])
                    need(fetch("staging.kmjtechno.com","/register")[0]==403,"REGISTER_DENIAL")
                    break
                except (ValueError,subprocess.SubprocessError):
                    if attempt==5: raise
                    time.sleep(2)
            need(production()==prod,"PRODUCTION_HEADER_DRIFT")
            planner["check_pointers"]()
            need(approvals()==ap and read(CONF)==new,"POST_ACTIVATION_DRIFT")
            for path in ROUTES: print("STAGE_HTTPS="+path+" PASS")
            print("STAGING_ROUTE=LIVE_PASS")
        except BaseException:
            current=read(CONF)
            if current==new:
                replace(new,old)
                run(["/usr/sbin/nginx","-t"])
                run(["/usr/bin/systemctl","reload","nginx"])
                for path in ROUTES:
                    status,h=fetch("staging.kmjtechno.com",path)
                    need(status==200 and security(h)==baseline[path][0]
                         and h.get("x-kmj-deploy-sha",[])==baseline[path][1],"ROLLBACK_TLS")
                need(production()==prod,"ROLLBACK_PRODUCTION")
                print("STAGING_ROUTE_ROLLBACK=PASS")
            elif current!=old:
                print("STAGING_ROUTE_ROLLBACK=BLOCKED_UNEXPECTED_DRIFT")
            raise

if __name__=="__main__":
    try:
        main()
    except (OSError,ValueError,RuntimeError,subprocess.SubprocessError) as exc:
        label=str(exc)
        print("ROUTE_ONLY=BLOCKED_"+(label if re.fullmatch("[A-Z_]+",label) else type(exc).__name__))
        raise SystemExit(2)
    finally:
        print("PRODUCTION_ACTIVATION=NOT_ATTEMPTED")
