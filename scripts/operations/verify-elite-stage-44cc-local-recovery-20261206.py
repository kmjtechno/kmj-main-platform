#!/usr/bin/env python3
"""Exact candidate staging-only backup and actual disposable PG/uploads restore.
No production access, SQL migration, approval/receipt minting, route or pointer change.
"""
import hashlib
import json
import os
from pathlib import Path
import pwd
import re
import runpy
import shutil
import socket
import stat
import subprocess
import sys
import tarfile
import tempfile
import types

H="44cc72666d152a53fc3f52f21c007ca73986312e"
R=Path("/home/kmjstage/releases")/H
APP=R/"apps/platform"
SHARED=Path("/home/kmjstage/shared/storage-app-b2e69decab3a")
ART=Path("/home/kmjstage/shared/product-artwork")
LIVE=Path("/home/kmjprod/current")
LIVE_EXPECTED=Path("/home/kmjprod/releases/platform-f2d4fe2be90e")
SITE=Path("/home/kmjstage/htdocs/staging.kmjtechno.com")
STAGE_EXPECTED=Path("/home/kmjstage/releases/b2e69decab3acd861e94e11992cd8a4cff4f2b94/apps/platform")
SEAL=Path("/etc/kmj-codebridge/main-platform-staging-seal-"+H+".sha256")
PG=Path("/usr/lib/postgresql/16/bin")
ENV={"PATH":"/usr/sbin:/usr/bin:/sbin:/bin","LANG":"C"}
ROOT=Path("/root")
CONFIRM="OWNER_VERIFY_EXACT_STAGE_LOCAL_RECOVERY_ONLY"

def require(ok,label):
    if not ok: raise ValueError(label)

def run(args,env=None,timeout=60,check=True,stdout=subprocess.PIPE):
    p=subprocess.run([str(x) for x in args],cwd="/",env=ENV if env is None else env,
        stdin=subprocess.DEVNULL,stdout=stdout,stderr=subprocess.PIPE,timeout=timeout,check=False)
    if check: require(p.returncode==0,"COMMAND_FAILED_"+Path(str(args[0])).name.upper().replace("-","_"))
    return p

def sha(path):
    with path.open("rb") as f: return hashlib.file_digest(f,"sha256").hexdigest()

def helper(name,pin):
    path=R/"scripts/operations"/name
    st=path.lstat()
    require(stat.S_ISREG(st.st_mode) and st.st_uid==0 and st.st_nlink==1 and not st.st_mode&0o022
            and 0<st.st_size<=262144,"HELPER_METADATA")
    data=path.read_bytes()
    require(hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()==pin,"HELPER_PIN")
    return runpy.run_path(str(path))

def guard():
    require(LIVE.is_symlink() and LIVE.resolve(strict=True)==LIVE_EXPECTED,"LIVE_POINTER_DRIFT")
    require(SITE.is_symlink() and SITE.resolve(strict=True)==STAGE_EXPECTED,"STAGE_POINTER_DRIFT")
    require(os.path.samefile(APP/"storage/app",SHARED),"SHARED_STORAGE_DRIFT")
    for svc in ("kmj-stage-44cc-fpm.service","kmj-stage-a892-fpm.service","nginx.service"):
        require(run(["systemctl","is-active",svc]).stdout.strip()==b"active","SERVICE_NOT_ACTIVE")
    st=SEAL.lstat()
    require(stat.S_ISREG(st.st_mode) and st.st_uid==0 and st.st_nlink==1 and not st.st_mode&0o022,"SEAL_METADATA")
    s=SEAL.read_text().strip()
    require(re.fullmatch(r"[0-9a-f]{64}",s) is not None,"SEAL_FORMAT")
    p=helper("prepare-elite-root-staging-candidate-20261119.py","c12529c8ddc361237310763df6edc985952ea695")
    require(p["seal_sha"](APP)==s,"CANDIDATE_SEAL")
    return s

def collect_tree(root, label, allow_art_link=False):
    require(root.resolve(strict=True)==root and root.is_dir(),"STORAGE_ROOT")
    entries={}
    total=0
    for cur,dirs,files in os.walk(root,followlinks=False):
        dirs.sort();files.sort()
        for name in list(dirs)+files:
            p=Path(cur)/name
            rel=p.relative_to(root).as_posix()
            st=p.lstat()
            require(len(rel)<=1024 and not any(ord(c)<32 for c in rel),"STORAGE_NAME")
            key=label+"/"+rel
            if stat.S_ISLNK(st.st_mode):
                if name in dirs: dirs.remove(name)
                require(allow_art_link and rel=="private/product-artwork"
                        and os.readlink(p)==str(ART),"STORAGE_LINK_SCOPE")
                entries[key]=("link",str(ART),0)
            elif stat.S_ISDIR(st.st_mode): entries[key]=("dir","",0)
            elif stat.S_ISREG(st.st_mode):
                require(st.st_nlink==1 and 0<=st.st_size<=4*1024**3,"STORAGE_FILE_SCOPE")
                fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
                with os.fdopen(fd,"rb") as f:
                    a=os.fstat(f.fileno())
                    require((a.st_dev,a.st_ino,a.st_size,a.st_mtime_ns)==(st.st_dev,st.st_ino,st.st_size,st.st_mtime_ns),"STORAGE_FILE_DRIFT")
                    digest=hashlib.file_digest(f,"sha256").hexdigest()
                    b=os.fstat(f.fileno())
                    require((a.st_size,a.st_mtime_ns,a.st_ctime_ns)==(b.st_size,b.st_mtime_ns,b.st_ctime_ns),"STORAGE_FILE_DRIFT")
                total+=st.st_size
                entries[key]=("file",digest,st.st_size)
            else: raise ValueError("STORAGE_SPECIAL_NODE")
            require(len(entries)<=100000 and total<=8*1024**3,"STORAGE_LIMIT")
    return entries

def inventory():
    a=collect_tree(SHARED,"storage-app",True)
    b=collect_tree(ART,"product-artwork")
    require(a.get("storage-app/private/product-artwork")==("link",str(ART),0),"ARTWORK_LINK")
    return a|b

def storage_restore(work):
    before=inventory()
    archive=work/"stage-storage.tar.gz"
    with tarfile.open(archive,"x:gz",dereference=False) as t:
        for name in sorted(before):
            label,rel=name.split("/",1)
            p=(SHARED if label=="storage-app" else ART)/rel
            t.add(p,arcname=name,recursive=False)
    require(inventory()==before,"STORAGE_CHANGED_DURING_BACKUP")
    restore=work/"upload-restore"
    restore.mkdir(mode=0o700)
    seen=set()
    files=0
    with tarfile.open(archive,"r:gz") as t:
        for member in t:
            name=member.name.rstrip("/")
            require(name in before and name not in seen,"ARCHIVE_MEMBER_SCOPE")
            seen.add(name)
            kind,value,size=before[name]
            p=restore/name
            if kind=="link":
                # Validate the canonical link metadata; never create an absolute
                # symlink in the disposable restore tree. Artwork bytes are separate.
                require(member.issym() and member.linkname==value,"ARCHIVE_LINK_SCOPE")
            elif kind=="dir":
                require(member.isdir(),"ARCHIVE_DIR_SCOPE")
                p.mkdir(mode=0o700,parents=True,exist_ok=True)
            else:
                require(member.isfile() and not member.issparse() and member.size==size,"ARCHIVE_FILE_SCOPE")
                p.parent.mkdir(mode=0o700,parents=True,exist_ok=True)
                f=t.extractfile(member)
                require(f is not None,"ARCHIVE_FILE")
                with f,p.open("xb") as out: shutil.copyfileobj(f,out,1024*1024)
                require(p.stat().st_size==size and sha(p)==value,"UPLOAD_RESTORE_BYTES")
                files+=1
    require(seen==set(before),"ARCHIVE_INCOMPLETE")
    shutil.rmtree(restore)
    print("STAGE_UPLOADS_DISPOSABLE_RESTORE=PASS FILES="+str(files),flush=True)
    return archive

def db_restore(work,plan,installer):
    raw=plan.read_regular(APP/".env",(0,),1048576)
    db,role,host,password=plan.identity(raw)
    names=plan.catalog(db,role)
    listeners=installer["listener_evidence"](plan)
    total=installer["live_proof"](plan,db,role,host,password,names,listeners[-1])
    print("STAGE_DATABASE_ISOLATION=PASS DENIALS="+str(total),flush=True)
    dump=work/"stage-database.dump"
    # Only the exact stage role and database; no production password or dump.
    env=ENV|{"PGPASSWORD":password,"PGCONNECT_TIMEOUT":"5","PGOPTIONS":"-c statement_timeout=300000"}
    with dump.open("xb") as f:
        run(["runuser","-u","kmjstage","--",PG/"pg_dump","--format=custom","--no-owner","--no-acl",
             "--host="+host,"--port=5432","--username="+role,"--dbname="+db],env=env,timeout=600,stdout=f)
        f.flush();os.fsync(f.fileno())
    require(dump.stat().st_size>0,"DUMP_EMPTY")
    run([PG/"pg_restore","--list",dump],timeout=60)
    print("STAGE_DATABASE_DUMP=PASS",flush=True)
    # Private Unix-socket-only temporary PostgreSQL cluster. Never send a restore
    # command to the incumbent cluster; a root-owned parent confines the scratch.
    pguser=pwd.getpwnam("postgres")
    scratch=Path(tempfile.mkdtemp(prefix="kmj-stage-restore-",dir="/var/tmp"))
    os.chown(scratch,0,pguser.pw_gid);os.chmod(scratch,0o750)
    child=scratch/"worker";child.mkdir(mode=0o700);os.chown(child,pguser.pw_uid,pguser.pw_gid)
    sock=child/"socket";sock.mkdir(mode=0o700);os.chown(sock,pguser.pw_uid,pguser.pw_gid)
    local=child/"stage.dump";shutil.copyfile(dump,local);os.chown(local,pguser.pw_uid,pguser.pw_gid);os.chmod(local,0o400)
    data=child/"pgdata";port="55481"
    def pg(*args,**kw): return run(["runuser","-u","postgres","--",*args],**kw)
    started=False
    try:
        pg(PG/"initdb","-D",data,"--no-locale","--encoding=UTF8","-U","kmj_stage_restore",
           "--auth-local=trust","--auth-host=reject","--no-instructions",timeout=120)
        pg(PG/"pg_ctl","-D",data,"-l",child/"server.log",
           "-o","-c listen_addresses='' -c unix_socket_directories='"+str(sock)+"' -c unix_socket_permissions=0700 -c port="+port,
           "-w","start",timeout=120)
        started=True
        require((sock/(".s.PGSQL."+port)).is_socket(),"RESTORE_PRIVATE_SOCKET")
        common=["-h",str(sock),"-p",port,"-U","kmj_stage_restore"]
        pg(PG/"createdb",*common,"kmj_stage_recovered")
        pg(PG/"pg_restore","--exit-on-error","--no-owner","--no-acl",*common,
           "-d","kmj_stage_recovered",local,timeout=600)
        result=pg(PG/"psql","-X","-At","-v","ON_ERROR_STOP=1",*common,
                  "-d","kmj_stage_recovered","-c",
                  "SELECT (to_regclass('public.users') IS NOT NULL AND to_regclass('public.migrations') IS NOT NULL)::int, (SELECT count(*) FROM pg_tables WHERE schemaname='public');").stdout.strip().decode()
        match=re.fullmatch(r"1\|([1-9][0-9]*)",result)
        require(match is not None,"RESTORE_SCHEMA")
        print("STAGE_DISPOSABLE_POSTGRES_RESTORE=PASS TABLES="+match.group(1),flush=True)
    finally:
        if started:
            stop=pg(PG/"pg_ctl","-D",data,"-m","fast","-w","stop",timeout=120,check=False)
            require(stop.returncode==0,"RESTORE_SHUTDOWN_BLOCKED")
        shutil.rmtree(scratch)
    return dump

def main():
    require(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    require(sys.argv[1:]==["--confirm",CONFIRM],"OWNER_CONFIRMATION")
    os.umask(0o077)
    initial=guard()
    require(shutil.disk_usage("/var/tmp").free>=4*1024**3,"INSUFFICIENT_SCRATCH")
    p=types.SimpleNamespace(**helper("plan-elite-legacy-stage-hba-20261128.py","0d80534470728745a98c2f532c847c18859f49b5"))
    i=helper("install-elite-legacy-stage-hba-20261128.py","1ecf29415b927e55e0d0bca2cb74b68a2e5d5db0")
    work=Path(tempfile.mkdtemp(prefix="kmj-stage-44cc-recovery-",dir=ROOT))
    print("STAGE_BACKUP_PATH="+str(work),flush=True)
    dump=db_restore(work,p,i)
    archive=storage_restore(work)
    require(guard()==initial,"POST_RESTORE_SEAL_DRIFT")
    proof={"stageSha":H,"stageOnly":True,"databaseSha256":sha(dump),"storageSha256":sha(archive),
           "postgresRestore":"pass","uploadsByteRestore":"pass","publicStorageMapping":"not_verified",
           "productionBackup":"not_attested"}
    (work/"witness.json").write_text(json.dumps(proof,sort_keys=True)+"\n")
    print("STAGE_LOCAL_RECOVERY=PASS",flush=True)
    # Status only; do not migrate or create a synthetic owner.
    q=run(["runuser","-u","kmjstage","--","env","-i","PATH=/usr/bin:/bin","APP_ENV=staging",
           "APP_DEBUG=0","MAIL_MAILER=log","php8.4",APP/"artisan","migrate:status","--no-ansi"],check=False)
    require(q.returncode==0,"STAGE_MIGRATION_STATUS")
    pending=[]
    for line in q.stdout.decode(errors="replace").splitlines():
        if re.search(r"\bPending\s*$",line,re.I):
            m=re.search(r"\b[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-z0-9_]+\b",line)
            require(m is not None,"PENDING_MIGRATION_FORMAT")
            pending.append(m.group(0))
    print("PENDING_MIGRATIONS="+str(len(pending)),flush=True)
    for name in pending: print("PENDING_MIGRATION="+name,flush=True)
    print("DATABASE_MIGRATIONS=NONE PRODUCTION_MUTATIONS=NONE STAGING_POINTER=UNCHANGED",flush=True)

if __name__=="__main__":
    try: main()
    except (Exception,KeyboardInterrupt) as e:
        message=str(e)
        print("STAGE_LOCAL_RECOVERY=BLOCKED_"+(message if re.fullmatch(r"[A-Z0-9_]+",message) else type(e).__name__),flush=True)
        sys.exit(2)
