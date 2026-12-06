#!/usr/bin/env python3
"""Owner-only staging public media mapping and byte/deny tests.
Keep private storage inaccessible and preserve current candidate and production.
"""
import base64
import fcntl
import hashlib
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
import uuid

PIN="4c86e77800393943abe89300aafd5e03e844be4d"
BASELINE="d83027a404c8304200ee83ecf93e387526c6f89fa3aebb0d0ccd5359074dde6e"
CONFIRM="OWNER_ACTIVATE_EXACT_STAGE_PUBLIC_MEDIA_ONLY"
SHARED=Path("/home/kmjstage/shared/storage-app-b2e69decab3a")
PUBLIC=SHARED/"public"
HOST="staging.kmjtechno.com"
PNG=base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=")
SAFE=re.compile(r"(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(?:png|jpe?g|gif|webp|avif|ico)",re.I)
ENV={"PATH":"/usr/sbin:/usr/bin:/sbin:/bin","LANG":"C"}
ROUTE=r'''
    # KMJ exact stage public media only; no executable or private storage.
    location ^~ /storage/ {
        if ($uri !~* "^/storage/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(?:png|jpe?g|gif|webp|avif|ico)$") { return 404; }
        alias /home/kmjstage/shared/storage-app-b2e69decab3a/public/;
        disable_symlinks on;
        autoindex off;
        add_header X-Content-Type-Options nosniff always;
        add_header X-Robots-Tag "noindex, nofollow" always;
        add_header Cache-Control "no-store" always;
    }
'''

def require(ok,label):
    if not ok: raise ValueError(label)

def run(args,check=True,timeout=60):
    r=subprocess.run([str(x) for x in args],env=ENV,cwd="/",stdin=subprocess.DEVNULL,
                     capture_output=True,timeout=timeout,check=False)
    if check: require(r.returncode==0,"COMMAND_FAILED_"+Path(str(args[0])).name.upper().replace("-","_"))
    return r

def helper(path):
    s=path.lstat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1
            and not s.st_mode&0o022 and 0<s.st_size<131072,"HELPER_METADATA")
    data=path.read_bytes()
    require(hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()==PIN,"HELPER_PIN")
    return runpy.run_path(str(path))

def proposed(old,public_path):
    s=old.decode("ascii")
    require(not re.search(r"(?m)^[ \t]*location[^\n]*\s/storage(?:/|\s|\{)",s),"EXISTING_STORAGE_LOCATION")
    pattern=r"(?m)^([ \t]*)root[ \t]+"+re.escape(str(public_path))+r";[ \t]*$"
    s,n=re.subn(pattern,lambda m:m.group(0)+"\n"+ROUTE,s)
    require(n==1,"EXACT_CANDIDATE_ROOT")
    return s.encode("ascii")

def inventory():
    require(PUBLIC.resolve(strict=True)==PUBLIC and PUBLIC.is_dir(),"PUBLIC_STORAGE_SCOPE")
    dirs=[];files=[]
    for cur,dd,ff in os.walk(PUBLIC,followlinks=False):
        p=Path(cur)
        require(not p.is_symlink() and p.is_dir(),"PUBLIC_STORAGE_DIRECTORY")
        dirs.append(p)
        for name in sorted(dd+ff):
            entry=p/name
            s=entry.lstat()
            require(stat.S_ISDIR(s.st_mode) or (stat.S_ISREG(s.st_mode) and s.st_nlink==1),"PUBLIC_STORAGE_SPECIAL")
            require(entry.resolve(strict=True)==entry,"PUBLIC_STORAGE_LINK")
            if stat.S_ISREG(s.st_mode):
                if name==".gitignore": continue
                require(SAFE.fullmatch(entry.relative_to(PUBLIC).as_posix()),"PUBLIC_STORAGE_MEDIA_POLICY_REVIEW")
                require(0<s.st_size<=8*1024**2,"PUBLIC_MEDIA_SIZE_REVIEW")
                files.append(entry)
        require(len(dirs)+len(files)<=10000,"PUBLIC_STORAGE_COUNT")
    return dirs,files

def can_access(p,flag):
    return run(["runuser","-u","www-data","--","test",flag,p],check=False).returncode==0

def grant(p,flag,acl,backup):
    if can_access(p,flag): return
    # Exact path only, never recursively grant access or touch private storage.
    s=p.lstat()
    require(stat.S_ISDIR(s.st_mode) if flag=="-x" else stat.S_ISREG(s.st_mode),"ACL_SCOPE")
    require(p.resolve(strict=True)==p and not s.st_mode&0o002,"ACL_PATH_SCOPE")
    prior=run(["getfacl","-p","--",p]).stdout
    f=backup/("acl-"+str(len(acl)))
    f.write_bytes(prior)
    acl.append((p,f))
    run(["setfacl","-m","u:www-data:"+("--x" if flag=="-x" else "r--"),"--",p])
    require(can_access(p,flag),"ACL_ACCESS_BLOCKED")

def http(work,path,origin,statuses,expected=None):
    h=work/"media-headers";b=work/"media-body"
    args=["curl","--proto","=https","--noproxy","*","--silent","--show-error",
          "--connect-timeout","8","--max-time","25","--max-filesize","8388608",
          "--header","Cache-Control: no-cache","--dump-header",h,"--output",b,"--write-out","%{http_code}"]
    if origin:args+=["--resolve",HOST+":443:127.0.0.1"]
    p=run(args+["https://"+HOST+path],timeout=30)
    code=int(p.stdout.strip())
    require(code in statuses,"MEDIA_HTTP_STATUS")
    if expected is not None:
        require(hashlib.sha256(b.read_bytes()).hexdigest()==expected,"MEDIA_BYTES")
    return code

def main():
    require(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    require(len(sys.argv)==4 and sys.argv[2:]==["--confirm",CONFIRM],"OWNER_CONFIRMATION")
    os.umask(0o077)
    r=helper(Path(sys.argv[1]))
    lockdir=Path("/run/kmj-main-platform-staging")
    r["chain"](lockdir)
    fd=os.open(lockdir/"deploy.lock",os.O_RDWR|os.O_NOFOLLOW|os.O_NONBLOCK)
    try:
        st=os.fstat(fd)
        require(stat.S_ISREG(st.st_mode) and st.st_uid==0 and st.st_nlink==1 and stat.S_IMODE(st.st_mode)==0o600,"LOCK_METADATA")
        fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        r["guard"]()
        original_seal=r["seal"]()
        require(os.path.samefile(r["APP"]/"storage/app",SHARED),"SHARED_STORAGE_IDENTITY")
        require(not (r["PUBLIC"]/"storage").exists() and not (r["PUBLIC"]/"storage").is_symlink(),"PUBLIC_STORAGE_LINK_FORBIDDEN")
        path,old,_=r["config"]()
        require(hashlib.sha256(old).hexdigest()==BASELINE,"VHOST_BASELINE_PIN")
        new=proposed(old,r["PUBLIC"])
        dirs,files=inventory()
        backup=Path(tempfile.mkdtemp(prefix="kmj-stage-44cc-media-",dir="/root"))
        (backup/"nginx-original.conf").write_bytes(old)
        (backup/"nginx-proposed.conf").write_bytes(new)
        acl=[]
        token=uuid.uuid4().hex
        canary=PUBLIC/("kmj-media-probe-"+token+".png")
        missing="/storage/kmj-media-missing-"+token+".png"
        created=False
        try:
            # Existing root-owned ancestry already permits nginx to traverse
            # /home/kmjstage; add permissions solely to the shared public branch.
            for p in (SHARED.parent,SHARED,*dirs):
                grant(p,"-x",acl,backup)
            for p in files: grant(p,"-r",acl,backup)
            stageuid=int(run(["id","-u","kmjstage"]).stdout)
            stagegid=int(run(["id","-g","kmjstage"]).stdout)
            cfd=os.open(canary,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
            created=True
            with os.fdopen(cfd,"wb") as f:
                f.write(PNG);f.flush()
                os.fchown(f.fileno(),stageuid,stagegid)
                os.fchmod(f.fileno(),0o644);os.fsync(f.fileno())
            require(can_access(canary,"-r"),"CANARY_NOT_READABLE")
            r["run"](["nginx","-t"])
            r["replace"](path,old,new)
            require(r["config"]()[1]==new,"ROUTE_READBACK")
            r["run"](["nginx","-t"])
            r["run"](["systemctl","reload","nginx.service"])
            media="/storage/"+canary.name
            want=hashlib.sha256(PNG).hexdigest()
            for attempt in range(5):
                try:
                    http(backup,media,True,{200},want);break
                except ValueError:
                    if attempt==4:raise
                    time.sleep(1)
            http(backup,media,False,{200},want)
            print("STAGE_PUBLIC_MEDIA_CANARY=PASS_ORIGIN_AND_PUBLIC_BYTES",flush=True)
            for bad in ("/storage/.gitignore","/storage/.env","/storage/test.php","/storage/private/product-artwork/test.svg",missing):
                http(backup,bad,True,{403,404})
                http(backup,bad,False,{403,404})
            print("STAGE_MEDIA_NEGATIVE_PROBES=PASS",flush=True)
            for file in files:
                uri="/storage/"+file.relative_to(PUBLIC).as_posix()
                with file.open("rb") as f: expected=hashlib.file_digest(f,"sha256").hexdigest()
                http(backup,uri,True,{200},expected)
                http(backup,uri,False,{200},expected)
            print("EXISTING_PUBLIC_MEDIA_BYTE_READBACK=PASS FILES="+str(len(files)),flush=True)
            # Application identity must still be genuine and exact.
            r["probe"](backup,"/",True,r["H"],{200})
            r["probe"](backup,"/",False,r["H"],{200})
            r["guard"]()
            require(r["seal"]()==original_seal,"SEAL_DRIFT")
            require(r["config"]()[1]==new,"ROUTE_DRIFT")
            print("STAGE_STORAGE_ROUTE_SHA256="+hashlib.sha256(new).hexdigest(),flush=True)
            print("STAGE_STORAGE_ROUTE_BACKUP="+str(backup),flush=True)
            print("STAGE_PUBLIC_STORAGE_MAPPING=PASS",flush=True)
        except BaseException:
            current=r["config"]()[1]
            if current==new:
                r["replace"](path,new,old)
                r["run"](["nginx","-t"])
                r["run"](["systemctl","reload","nginx.service"])
                r["probe"](backup,"/",True,r["H"],{200})
            elif current!=old:
                print("MEDIA_ROLLBACK=BLOCKED_EXTERNAL_ROUTE_DRIFT",flush=True)
                raise
            for _,f in reversed(acl):
                run(["setfacl","--restore="+str(f)])
            print("MEDIA_ROUTE_ACL_ROLLBACK=PASS",flush=True)
            raise
        finally:
            if created:canary.unlink(missing_ok=True)
            for name in ("headers","body","media-headers","media-body"):
                (backup/name).unlink(missing_ok=True)
        print("CANARY_REMOVED=YES PRODUCTION_POINTER=UNCHANGED STAGING_POINTER=UNCHANGED",flush=True)
    finally:os.close(fd)

if __name__=="__main__":
    try:main()
    except (Exception,KeyboardInterrupt) as e:
        s=str(e)
        print("STAGE_PUBLIC_STORAGE_MAPPING=BLOCKED_"+(s if re.fullmatch(r"[A-Z0-9_]+",s) else type(e).__name__),flush=True)
        sys.exit(2)
