#!/usr/bin/env python3
"""Apply one reviewed additive migration to the exact isolated staging database.
Verify existing staging recovery proof first; run transaction-scoped synthetic smoke.
No production access, receipt minting, route or pointer change.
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
CONFIRM="OWNER_APPLY_REVIEWED_STAGE_CONSENT_MIGRATION_ONLY"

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


BACKUP=Path("/root/kmj-stage-44cc-recovery-fu0t3958")
MIGRATION="2026_11_29_180000_create_ai_model_device_consents"
MIGRATION_FILE=APP/"database/migrations"/(MIGRATION+".php")
MIGRATION_BLOB="23f369f9c4a6e00da10741eaf1a1eea6b8d4b20d"

def trusted_file(p,limit):
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    with os.fdopen(fd,"rb") as f:
        a=os.fstat(f.fileno())
        require(stat.S_ISREG(a.st_mode) and a.st_uid==0 and a.st_nlink==1
                and not a.st_mode&0o077 and 0<a.st_size<=limit,"BACKUP_FILE_SCOPE")
        value=hashlib.file_digest(f,"sha256").hexdigest()
        b=os.fstat(f.fileno())
        c=p.lstat()
        stamp=lambda s:(s.st_dev,s.st_ino,s.st_size,s.st_mtime_ns,s.st_ctime_ns)
        require(stamp(a)==stamp(b)==stamp(c),"BACKUP_FILE_DRIFT")
        return value

def backup():
    st=BACKUP.lstat()
    require(stat.S_ISDIR(st.st_mode) and st.st_uid==0 and not st.st_mode&0o077,"BACKUP_DIR_SCOPE")
    p=BACKUP/"witness.json"
    pin=trusted_file(p,4096)
    raw=p.read_bytes()
    require(hashlib.sha256(raw).hexdigest()==pin,"WITNESS_DRIFT")
    w=json.loads(raw)
    require(w.get("stageSha")==H and w.get("stageOnly") is True
            and w.get("postgresRestore")=="pass" and w.get("uploadsByteRestore")=="pass"
            and w.get("productionBackup")=="not_attested","STAGE_RECOVERY_WITNESS")
    require(trusted_file(BACKUP/"stage-database.dump",8*1024**3)==w.get("databaseSha256")
            and trusted_file(BACKUP/"stage-storage.tar.gz",8*1024**3)==w.get("storageSha256"),"RECOVERY_BYTES")
    print("STAGE_BACKUP_RESTORE_WITNESS=PASS",flush=True)

PHP=r'''
try {
    chdir($argv[1]);
    require "vendor/autoload.php";
    $app=require "bootstrap/app.php";
    $kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $connection=Illuminate\Support\Facades\DB::connection();
    $cfg=$connection->getConfig();
    $identity=$connection->selectOne("SELECT current_database() AS db, current_user AS role");
    if (!$app->environment("staging")
        || config("app.url")!=="https://staging.kmjtechno.com"
        || config("mail.default")!=="log"
        || ($cfg["driver"]??null)!=="pgsql"
        || ($cfg["database"]??null)!==$argv[2]
        || ($cfg["username"]??null)!==$argv[3]
        || ($cfg["host"]??null)!==$argv[4]
        || (string)($cfg["port"]??"")!=="5432"
        || !empty($cfg["url"]) || !empty($cfg["read"]) || !empty($cfg["write"])
        || $identity->db!==$argv[2] || $identity->role!==$argv[3]) {
        throw new RuntimeException("EXACT_STAGE_RUNTIME_SCOPE");
    }
    $migration=$argv[5];
    $file="database/migrations/".$migration.".php";
    $schema=$connection->getSchemaBuilder();
    $count=$connection->table("migrations")->where("migration",$migration)->count();
    if ($argv[6]==="apply") {
        if ($count===0 && !$schema->hasTable("ai_model_device_consents")) {
            if (!$schema->hasTable("kslp_activations")) {
                throw new RuntimeException("MISSING_REQUIRED_PARENT_TABLE");
            }
            if ($kernel->call("migrate",["--path"=>[$file],"--force"=>true,"--no-interaction"=>true])!==0) {
                throw new RuntimeException("REVIEW_MIGRATION_FAILURE");
            }
            echo "STAGE_CONSENT_MIGRATION=APPLIED\n";
        } elseif ($count===1 && $schema->hasTable("ai_model_device_consents")) {
            echo "STAGE_CONSENT_MIGRATION=ALREADY_APPLIED\n";
        } else {
            throw new RuntimeException("PARTIAL_SCHEMA_REVIEW_REQUIRED");
        }
    }
    if ($connection->table("migrations")->where("migration",$migration)->count()!==1
        || !$schema->hasColumns("ai_model_device_consents",["id","tenant_id","activation_id","device_id","project_id","source_scope_sha256","approved_by","expires_at","revoked_at","created_at","updated_at"])) {
        throw new RuntimeException("MIGRATION_READBACK_FAILED");
    }
    echo "STAGE_CONSENT_SCHEMA_READBACK=PASS\n";
    if ($argv[6]==="smoke") {
        $before=$connection->table("users")->where("email","like","staging-smoke-%@invalid.kmj")->count();
        $status=$kernel->call("staging:smoke-authenticated-surfaces",["--no-interaction"=>true]);
        $output=$kernel->output();
        $after=$connection->table("users")->where("email","like","staging-smoke-%@invalid.kmj")->count();
        if ($after!==$before) throw new RuntimeException("SYNTHETIC_USER_ROLLBACK_FAILED");
        echo "SYNTHETIC_USER_ROLLBACK=PASS\n";
        if ($status!==0 || !str_contains($output,"Authenticated staging surfaces PASS:")) {
            if (preg_match("/SQLSTATE\[([A-Z0-9]{5})\]/",$output,$m)) echo "SMOKE_SQLSTATE=".$m[1]."\n";
            echo "SYNTHETIC_AUTHENTICATED_SURFACES=BLOCKED\n";
            exit(2);
        }
        echo "SYNTHETIC_AUTHENTICATED_SURFACES=PASS\n";
    }
} catch(Throwable $e) {
    echo "STAGE_ERROR_CLASS=".get_class($e)."\n";
    if (preg_match("/SQLSTATE\[([A-Z0-9]{5})\]/",$e->getMessage(),$m)) echo "SQLSTATE=".$m[1]."\n";
    exit(2);
}
'''

def task(db,role,host,mode):
    args=["systemd-run","--quiet","--wait","--pipe","--collect","--uid=kmjstage","--gid=kmjstage",
          "-p","IPAddressDeny=any","-p","IPAddressAllow=localhost",
          "-p","PrivateTmp=yes","-p","NoNewPrivileges=yes","-p","ProtectSystem=full",
          "-p","InaccessiblePaths=-/home/kmjprod -/etc/kmj-codebridge -/etc/kmj-mail-engine -/var/backups",
          "/usr/bin/env","-i","PATH=/usr/bin:/bin","LANG=C","APP_ENV=staging","APP_DEBUG=0","MAIL_MAILER=log",
          "/usr/bin/php8.4","-d","display_errors=0","-d","log_errors=0","-r",PHP,APP,db,role,host,MIGRATION,mode]
    p=run(args,timeout=180,check=False)
    for line in p.stdout.decode(errors="replace").splitlines():
        if re.fullmatch(r"(?:STAGE_CONSENT_MIGRATION|STAGE_CONSENT_SCHEMA_READBACK|SYNTHETIC_USER_ROLLBACK|SYNTHETIC_AUTHENTICATED_SURFACES|SMOKE_SQLSTATE|SQLSTATE)=[A-Z0-9_]+",line) or re.fullmatch(r"STAGE_ERROR_CLASS=[A-Za-z_\\][A-Za-z0-9_\\]*",line):
            print(line,flush=True)
    require(p.returncode==0,"STAGING_"+mode.upper()+"_BLOCKED")
    return p.stdout

def main():
    require(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    require(sys.argv[1:]==["--confirm",CONFIRM],"OWNER_CONFIRMATION")
    os.umask(0o077)
    initial=guard()
    backup()
    s=MIGRATION_FILE.lstat()
    require(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and 0<s.st_size<65536,"MIGRATION_FILE_SCOPE")
    raw=MIGRATION_FILE.read_bytes()
    require(hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()==MIGRATION_BLOB,"MIGRATION_SOURCE_PIN")
    p=types.SimpleNamespace(**helper("plan-elite-legacy-stage-hba-20261128.py","0d80534470728745a98c2f532c847c18859f49b5"))
    i=helper("install-elite-legacy-stage-hba-20261128.py","1ecf29415b927e55e0d0bca2cb74b68a2e5d5db0")
    db,role,host,password=p.identity(p.read_regular(APP/".env",(0,),1048576))
    total=i["live_proof"](p,db,role,host,password,p.catalog(db,role),i["listener_evidence"](p)[-1])
    print("STAGE_DATABASE_ISOLATION=PASS DENIALS="+str(total),flush=True)
    require(guard()==initial,"PRE_MIGRATION_SEAL_DRIFT")
    output=task(db,role,host,"apply")
    require(b"STAGE_CONSENT_SCHEMA_READBACK=PASS" in output,"MIGRATION_READBACK")
    require(guard()==initial,"POST_MIGRATION_SEAL_DRIFT")
    print("STAGE_MIGRATION_SCOPE=ADDITIVE_STAGE_ONLY",flush=True)
    output=task(db,role,host,"smoke")
    require(b"SYNTHETIC_AUTHENTICATED_SURFACES=PASS" in output,"SYNTHETIC_SMOKE")
    require(guard()==initial,"POST_SMOKE_SEAL_DRIFT")
    print("OWNER_LIVE_BROWSER_QA=NOT_ATTESTED",flush=True)
    print("STAGE_CONSENT_AND_SYNTHETIC_SMOKE=PASS",flush=True)
    print("PRODUCTION_MUTATIONS=NONE PROTECTED_ADMISSION=UNCHANGED STAGING_POINTER=UNCHANGED",flush=True)

if __name__=="__main__":
    try: main()
    except (Exception,KeyboardInterrupt) as e:
        m=str(e)
        print("STAGE_CONSENT_AND_SYNTHETIC_SMOKE=BLOCKED_"+(m if re.fullmatch(r"[A-Z0-9_]+",m) else type(e).__name__),flush=True)
        sys.exit(2)
