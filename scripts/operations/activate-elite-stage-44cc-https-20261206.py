#!/usr/bin/env python3
"""Owner-only exact staging HTTPS route switch, verified bytes and automatic rollback.

No SQL, production release, approval or staging pointer mutation. The existing
a892 FPM stays running. Only the three pinned Nginx route directives change.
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
OLD="a892b0d5d851129a9d8ed00c1af1390da6ee584f"
R=Path("/home/kmjstage/releases")/H
APP=R/"apps/platform"
PUBLIC=APP/"public"
SITE=Path("/home/kmjstage/htdocs/staging.kmjtechno.com")
STAGE_BASE=Path("/home/kmjstage/releases/b2e69decab3acd861e94e11992cd8a4cff4f2b94/apps/platform")
LIVE=Path("/home/kmjprod/current")
LIVE_BASE=Path("/home/kmjprod/releases/platform-f2d4fe2be90e")
ENABLED=Path("/etc/nginx/sites-enabled/staging.kmjtechno.com.conf")
AVAILABLE=Path("/etc/nginx/sites-available/staging.kmjtechno.com.conf")
SEAL=Path("/etc/kmj-codebridge/main-platform-staging-seal-"+H+".sha256")
RUNNER=Path("/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh")
HELPER=R/"scripts/operations/prepare-elite-root-staging-candidate-20261119.py"
UNIT="kmj-stage-44cc-fpm.service"
SOCK=Path("/run/kmj-stage-44cc-fpm/fpm.sock")
OLD_UNIT="kmj-stage-a892-fpm.service"
OLD_SOCK="/run/kmj-stage-a892-fpm/fpm.sock"
HOST="staging.kmjtechno.com"
BASELINE="01031d4d5bf8ff6ab11bea193b6a481bb7bc8a609e3a2234e6dc8a4ac0de837d"
ENV={"PATH":"/usr/sbin:/usr/bin:/sbin:/bin","LANG":"C"}
CONFIRM="OWNER_ACTIVATE_EXACT_44CC_STAGING_HTTPS_ONLY"

def require(ok,label):
    if not ok: raise ValueError(label)

def digest(data):
    return hashlib.sha256(data).hexdigest()

def run(args,timeout=60,check=True):
    p=subprocess.run([str(x) for x in args],cwd="/",env=ENV,
                     capture_output=True,timeout=timeout,check=False)
    if check: require(p.returncode==0,"COMMAND_FAILED_"+Path(str(args[0])).name.upper().replace("-","_"))
    return p

def chain(path):
    for p in (path,*path.parents):
        s=p.lstat()
        require(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,"UNTRUSTED_DIRECTORY")

def read_root(path,limit=65536):
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    with os.fdopen(fd,"rb") as f:
        a=os.fstat(f.fileno())
        require(stat.S_ISREG(a.st_mode) and a.st_uid==0 and a.st_nlink==1 and not a.st_mode&0o022 and 0<a.st_size<=limit,"ROOT_FILE_METADATA")
        data=f.read(limit+1)
        b=os.fstat(f.fileno()); c=path.lstat()
        stamp=lambda s:(s.st_dev,s.st_ino,s.st_uid,s.st_gid,s.st_mode,s.st_size,s.st_mtime_ns,s.st_ctime_ns)
        require(len(data)==a.st_size and stamp(a)==stamp(b)==stamp(c),"ROOT_FILE_DRIFT")
        return data,a

def config():
    chain(ENABLED.parent);chain(AVAILABLE.parent)
    if ENABLED.is_symlink():
        require(ENABLED.resolve(strict=True)==AVAILABLE,"VHOST_LINK_SCOPE")
        path=AVAILABLE
    else:
        path=ENABLED
    raw,st=read_root(path)
    require(not os.listxattr(path,follow_symlinks=False),"VHOST_XATTR")
    return path,raw,st

def proposed(raw):
    s=raw.decode("ascii")
    require("\0" not in s and "\r" not in s,"VHOST_FORMAT")
    require(len(re.findall(r"(?m)^[ \t]*server_name[ \t]+staging\.kmjtechno\.com[ \t]*;[ \t]*$",s))==2,"HOST_SCOPE")
    require(not re.search(r"(?im)^[ \t]*add_header[ \t]+X-KMJ-Deploy-SHA\b",s),"SYNTHETIC_DEPLOY_HEADER")
    old_public="/home/kmjstage/releases/"+OLD+"/apps/platform/public"
    for directive,before,after in (
        ("root",old_public,str(PUBLIC)),
        ("fastcgi_param SCRIPT_FILENAME",old_public+"/index.php",str(PUBLIC/"index.php")),
        ("fastcgi_pass","unix:"+OLD_SOCK,"unix:"+str(SOCK)),
    ):
        pattern=r"(?m)^([ \t]*)"+re.escape(directive)+r"[ \t]+"+re.escape(before)+r";[ \t]*$"
        s,n=re.subn(pattern,lambda m:m.group(1)+directive+" "+after+";",s)
        require(n==1,"ROUTE_BASELINE_MISMATCH")
    require(OLD not in s and OLD_SOCK not in s,"OLD_ROUTE_REFERENCE")
    return s.encode("ascii")

def guard():
    require(SITE.is_symlink() and SITE.resolve(strict=True)==STAGE_BASE,"STAGE_POINTER_DRIFT")
    require(LIVE.is_symlink() and LIVE.resolve(strict=True)==LIVE_BASE,"PRODUCTION_POINTER_DRIFT")
    for service in (UNIT,OLD_UNIT,"php8.4-fpm.service","nginx.service"):
        require(run(["systemctl","is-active",service]).stdout.strip()==b"active","SERVICE_NOT_ACTIVE")
    require(SOCK.is_socket(),"CANDIDATE_SOCKET_MISSING")
    require(run(["git","-c","safe.directory="+str(R),"-C",R,"rev-parse","HEAD"]).stdout.strip()==H.encode(),"SOURCE_SHA")
    require(not run(["git","-c","safe.directory="+str(R),"-C",R,"status","--porcelain","--untracked-files=no"]).stdout.strip(),"TRACKED_DRIFT")

def seal():
    raw,_=read_root(HELPER,262144)
    require(hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()=="c12529c8ddc361237310763df6edc985952ea695","HELPER_PIN")
    raw,_=read_root(RUNNER)
    require(digest(raw)=="27f4c1734b15f886f761f60e37b6db9ddc5922737159a1c6089ad081b3b96477","RUNNER_PIN")
    raw,_=read_root(SEAL,65)
    require(re.fullmatch(rb"[a-f0-9]{64}\n?",raw) is not None,"SEAL_FORMAT")
    require(runpy.run_path(str(HELPER))["seal_sha"](APP)==raw.decode().strip(),"CANDIDATE_SEAL")
    return raw

def probe(work,uri,origin,expected,statuses,asset_hash=None):
    hdr=work/"headers";body=work/"body"
    args=["curl","--proto","=https","--noproxy","*","--silent","--show-error",
          "--connect-timeout","10","--max-time","35","--max-filesize","8388608",
          "--header","Cache-Control: no-cache","--dump-header",hdr,"--output",body,
          "--write-out","%{http_code}"]
    if origin: args+=["--resolve",HOST+":443:127.0.0.1"]
    p=run(args+["https://"+HOST+uri],timeout=40)
    status=int(p.stdout.strip())
    require(status in statuses,"HTTPS_STATUS")
    # No -L: only the canonical TLS origin is accepted.
    blocks=re.split(rb"\r?\n\r?\n",hdr.read_bytes().strip())
    final=blocks[-1].splitlines()
    require(final and final[0].startswith(b"HTTP/"),"HTTPS_HEADERS")
    headers={}
    for l in final[1:]:
        k,_,v=l.partition(b":")
        headers.setdefault(k.lower(),[]).append(v.strip())
    if expected is not None:
        require(headers.get(b"x-kmj-deploy-sha")==[expected.encode()],"HTTPS_RELEASE_IDENTITY")
    if uri in ("/","/products","/login") and status==200:
        require(b"<html" in body.read_bytes().lower(),"HTTPS_HTML")
    if asset_hash is not None:
        require(digest(body.read_bytes())==asset_hash,"ASSET_BYTES_MISMATCH")
    print(("ORIGIN" if origin else "PUBLIC")+"_HTTPS="+uri+" HTTP="+str(status),flush=True)

def asset():
    manifest=json.loads((PUBLIC/"build/manifest.json").read_text())
    candidates=sorted({v.get("file","") for v in manifest.values() if isinstance(v,dict)})
    for name in candidates:
        if re.fullmatch(r"assets/[A-Za-z0-9_.-]+\.(?:js|css)",name):
            p=PUBLIC/"build"/name
            require(p.resolve(strict=True)==p and p.is_file() and 0<p.stat().st_size<=8388608,"ASSET_FILE")
            require(run(["runuser","-u","www-data","--","test","-r",p],check=False).returncode==0,"PUBLIC_ASSET_NOT_READABLE")
            return "/build/"+name,digest(p.read_bytes())
    raise ValueError("ASSET_NOT_FOUND")

def replace(path,expected,payload):
    current,st=read_root(path)
    require(current==expected,"VHOST_CONTENT_DRIFT")
    fd,name=tempfile.mkstemp(prefix=".kmj-stage-44cc-",dir=path.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            os.fchown(f.fileno(),st.st_uid,st.st_gid)
            os.fchmod(f.fileno(),stat.S_IMODE(st.st_mode))
            f.write(payload);f.flush();os.fsync(f.fileno())
        again,cur=read_root(path)
        require(again==expected and (cur.st_dev,cur.st_ino,cur.st_mtime_ns,cur.st_ctime_ns)==(st.st_dev,st.st_ino,st.st_mtime_ns,st.st_ctime_ns),"VHOST_INODE_DRIFT")
        os.replace(name,path)
        d=os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY)
        try: os.fsync(d)
        finally: os.close(d)
    finally:
        if os.path.lexists(name): os.unlink(name)

def main():
    require(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    require(sys.argv[1:]==["--confirm",CONFIRM],"OWNER_CONFIRMATION")
    os.umask(0o077)
    lockdir=Path("/run/kmj-main-platform-staging")
    lockdir.mkdir(mode=0o755,exist_ok=True);chain(lockdir)
    lock=os.open(lockdir/"deploy.lock",os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_NONBLOCK,0o600)
    try:
        s=os.fstat(lock)
        require(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and stat.S_IMODE(s.st_mode)==0o600,"LOCK_METADATA")
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        guard()
        original_seal=seal()
        path,old,_=config()
        require(digest(old)==BASELINE,"VHOST_BASELINE_PIN")
        new=proposed(old)
        require(run(["runuser","-u","www-data","--","test","-r",APP/".env"],check=False).returncode!=0,"WEB_USER_ENV_READABLE")
        asset_uri,asset_sha=asset()
        run(["nginx","-t"])
        backup=Path(tempfile.mkdtemp(prefix="kmj-stage-44cc-route-",dir="/root"))
        (backup/"nginx-original.conf").write_bytes(old)
        (backup/"nginx-proposed.conf").write_bytes(new)
        print("STAGE_ROUTE_BASELINE_SHA256="+digest(old),flush=True)
        print("STAGE_ROUTE_PROPOSAL_SHA256="+digest(new),flush=True)
        print("ROUTE_BACKUP="+str(backup),flush=True)
        probe(backup,"/",True,OLD,{200})
        was_enabled=run(["systemctl","is-enabled",UNIT],check=False).stdout.strip()==b"enabled"
        try:
            replace(path,old,new)
            require(config()[1]==new,"VHOST_READBACK")
            run(["nginx","-t"])
            run(["systemctl","reload","nginx.service"])
            for _ in range(5):
                try:
                    probe(backup,"/",True,H,{200})
                    break
                except ValueError:
                    if _==4: raise
                    time.sleep(1)
            for uri,expected,statuses in (("/products",H,{200}),("/login",H,{200}),("/up",None,{200}),("/register",None,{403})):
                probe(backup,uri,True,expected,statuses)
            probe(backup,asset_uri,True,None,{200},asset_sha)
            probe(backup,"/",False,H,{200})
            probe(backup,"/products",False,H,{200})
            probe(backup,"/login",False,H,{200})
            probe(backup,asset_uri,False,None,{200},asset_sha)
            guard()
            require(seal()==original_seal,"SEAL_DRIFT")
            require(config()[1]==new,"ROUTE_DRIFT")
            run(["systemctl","enable",UNIT])
            require(run(["systemctl","is-enabled",UNIT]).stdout.strip()==b"enabled","BOOT_ENABLE")
            guard()
            print("STAGE_ASSET_BYTE_READBACK=PASS",flush=True)
            print("STAGE_FPM_BOOT_ENABLE=PASS",flush=True)
            print("STAGING_HTTPS_EXACT_SHA=PASS",flush=True)
            print("STAGE_ROUTE_ACTIVATION=PASS",flush=True)
            print("STAGING_POINTER=UNCHANGED PRODUCTION_POINTER=UNCHANGED DATABASE_MIGRATIONS=NONE",flush=True)
        except BaseException:
            if config()[1]==new:
                replace(path,new,old)
                run(["nginx","-t"])
                run(["systemctl","reload","nginx.service"])
                for _ in range(5):
                    try:
                        probe(backup,"/",True,OLD,{200})
                        break
                    except ValueError:
                        if _==4: raise
                        time.sleep(1)
                print("STAGE_ROUTE_ROLLBACK=PASS",flush=True)
            elif config()[1]!=old:
                print("STAGE_ROUTE_ROLLBACK=BLOCKED_EXTERNAL_DRIFT",flush=True)
                raise
            if not was_enabled:
                run(["systemctl","disable",UNIT],check=False)
            raise
        finally:
            for n in ("headers","body"):
                (backup/n).unlink(missing_ok=True)
    finally: os.close(lock)

if __name__=="__main__":
    try: main()
    except (Exception,KeyboardInterrupt) as e:
        msg=str(e)
        print("STAGE_ROUTE_ACTIVATION=BLOCKED_"+(msg if re.fullmatch(r"[A-Z0-9_]+",msg) else type(e).__name__),flush=True)
        sys.exit(2)
