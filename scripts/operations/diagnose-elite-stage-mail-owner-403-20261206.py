#!/usr/bin/env python3
"""Read-only exact staging owner mail-policy and UI evidence diagnostic.
No credentials, email addresses, user IDs, sessions, DB writes or approval mutation.
"""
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
import types

H="44cc72666d152a53fc3f52f21c007ca73986312e"
R=Path("/home/kmjstage/releases")/H
APP=R/"apps/platform"
SITE=Path("/home/kmjstage/htdocs/staging.kmjtechno.com")
LIVE=Path("/home/kmjprod/current")
LIVE_TARGET=Path("/home/kmjprod/releases/platform-f2d4fe2be90e")
SEAL=Path("/etc/kmj-codebridge/main-platform-staging-seal-"+H+".sha256")
ENV={"PATH":"/usr/sbin:/usr/bin:/sbin:/bin","LANG":"C"}

PHP=r'''
try {
    chdir($argv[1]);
    require "vendor/autoload.php";
    $app=require "bootstrap/app.php";
    $kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $db=Illuminate\Support\Facades\DB::connection();
    $cfg=$db->getConfig();
    $identity=$db->selectOne("SELECT current_database() AS db, current_user AS role");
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
    // All following application database operations are transaction read-only.
    $db->beginTransaction();
    try {
        $db->statement("SET TRANSACTION READ ONLY");
        $owners=App\Models\User::query()->where("is_platform_owner",true)->limit(3)->get();
        echo "OWNER_CANDIDATE_COUNT=".$owners->count()."\n";
        $configured=config("kmj-super-admin.owner_email");
        $valid=is_string($configured) && filter_var($configured,FILTER_VALIDATE_EMAIL)!==false;
        $flag=static fn(string $key,bool $value)=>print($key."=".($value?"YES":"NO")."\n");
        $flag("CONFIGURED_OWNER_EMAIL_VALID",$valid);
        $flag("CONFIGURATION_CACHED",$app->configurationIsCached());
        if ($owners->count()!==1) {
            echo "MAIL_403_REASON=OWNER_IDENTITY_AMBIGUOUS\n";
        } else {
            $owner=$owners->first();
            $verified=$owner->hasVerifiedEmail();
            $passkey=$owner->passkeys()->exists();
            $customer=$owner->customerProfile()->exists();
            $exact=$valid && hash_equals(strtolower(trim($configured)),strtolower(trim((string)$owner->email)));
            $platform=app(App\Services\PlatformOwnerAccess::class)->allows($owner);
            $policy=app(App\Services\Mail\MailEngineAccessPolicy::class);
            $read=$policy->allows($owner,"mailbox.read");
            $admin=$policy->allows($owner,"mail.admin");
            $flag("OWNER_EMAIL_VERIFIED",$verified);
            $flag("OWNER_PASSKEY_EXISTS",$passkey);
            $flag("OWNER_CUSTOMER_PROFILE_EXISTS",$customer);
            $flag("CONFIGURED_OWNER_EXACT_EMAIL_MATCH",$exact);
            $flag("SUPER_ADMIN_POLICY_ALLOWS",$platform);
            $flag("MAILBOX_POLICY_ALLOWS",$read);
            $flag("MAIL_ENGINE_ADMIN_POLICY_ALLOWS",$admin);
            if (!$verified || !$passkey || !$platform) {
                echo "MAIL_403_REASON=OWNER_SECURITY_PREREQUISITE\n";
            } elseif ($customer && !$exact) {
                echo "MAIL_403_REASON=CUSTOMER_PROFILE_AND_EMAIL_MISMATCH\n";
            } elseif ($customer) {
                echo "MAIL_403_REASON=CUSTOMER_PROFILE_CONFLICT\n";
            } elseif (!$exact) {
                echo "MAIL_403_REASON=CONFIGURED_OWNER_EMAIL_MISMATCH\n";
            } elseif (!$read || !$admin) {
                echo "MAIL_403_REASON=POLICY_OTHER_DENIAL\n";
            } else {
                echo "MAIL_403_REASON=POLICY_ALLOWS_CHECK_BROWSER_ROUTE_SESSION\n";
            }
        }
        $native=app(App\Services\Mail\PrivateMailHealthReceipt::class)->snapshot();
        $status=$native["status"]??"unavailable";
        echo "PRIVATE_NATIVE_MAIL_HEALTH=".(in_array($status,["verified","blocked","unavailable"],true)?strtoupper($status):"UNKNOWN")."\n";
        echo "STAGE_OUTBOUND_MAIL=LOG_ONLY\n";
        $products=KMJ\MainPlatform\Catalog\Models\Product::query()->get(["slug","image_path"]);
        $count=$products->count();
        $configuredArt=$products->filter(static fn($p)=>is_string($p->image_path) && trim($p->image_path)!=="")->count();
        echo "CATALOG_PRODUCT_COUNT=".$count."\n";
        echo "CATALOG_CONFIGURED_ARTWORK_COUNT=".$configuredArt."\n";
        echo "CATALOG_MISSING_ARTWORK_COUNT=".($count-$configuredArt)."\n";
    } finally {
        $db->rollBack();
    }
} catch(Throwable $e) {
    echo "DIAG_ERROR_CLASS=".get_class($e)."\n";
    exit(2);
}
'''

def need(value,label):
    if not value:raise ValueError(label)

def helper(name,pin):
    p=R/"scripts/operations"/name
    s=p.lstat()
    need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and 0<s.st_size<262144,"HELPER_METADATA")
    data=p.read_bytes()
    need(hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()==pin,"HELPER_PIN")
    return runpy.run_path(str(p))

def main():
    need(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    need(SITE.is_symlink() and SITE.resolve(strict=True)==APP,"STAGE_POINTER_DRIFT")
    need(LIVE.is_symlink() and LIVE.resolve(strict=True)==LIVE_TARGET,"LIVE_POINTER_DRIFT")
    s=SEAL.lstat()
    need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022,"SEAL_METADATA")
    expected=SEAL.read_text().strip()
    g=helper("prepare-elite-root-staging-candidate-20261119.py","c12529c8ddc361237310763df6edc985952ea695")
    need(re.fullmatch(r"[a-f0-9]{64}",expected) and g["seal_sha"](APP)==expected,"SEAL_DRIFT")
    p=types.SimpleNamespace(**helper("plan-elite-legacy-stage-hba-20261128.py","0d80534470728745a98c2f532c847c18859f49b5"))
    db,role,host,password=p.identity(p.read_regular(APP/".env",(0,),1048576))
    p.catalog(db,role)
    q=subprocess.run(["systemd-run","--quiet","--wait","--pipe","--collect","--uid=kmjstage","--gid=kmjstage",
      "-p","IPAddressDeny=any","-p","IPAddressAllow=localhost","-p","PrivateTmp=yes","-p","NoNewPrivileges=yes",
      "-p","ProtectSystem=full","-p","InaccessiblePaths=-/home/kmjprod -/etc/kmj-codebridge -/etc/kmj-mail-engine -/var/backups",
      "/usr/bin/env","-i","PATH=/usr/bin:/bin","LANG=C","APP_ENV=staging","APP_DEBUG=0","MAIL_MAILER=log",
      "/usr/bin/php8.4","-d","display_errors=0","-d","log_errors=0","-r",PHP,APP,db,role,host],
      env=ENV,cwd="/",stdin=subprocess.DEVNULL,capture_output=True,timeout=90,check=False)
    for line in q.stdout.decode(errors="replace").splitlines():
        if re.fullmatch(r"[A-Z0-9_]+=[A-Z0-9_]+",line) or re.fullmatch(r"DIAG_ERROR_CLASS=[A-Za-z_\\][A-Za-z0-9_\\]*",line):
            print(line,flush=True)
    need(q.returncode==0,"OWNER_POLICY_DIAGNOSTIC_FAILED")
    need(SITE.resolve(strict=True)==APP and LIVE.resolve(strict=True)==LIVE_TARGET and g["seal_sha"](APP)==expected,"POST_DIAG_SCOPE")
    print("STAGING_MAIL_403_DIAG=COMPLETE DATABASE_WRITES=NONE PRODUCTION_MUTATIONS=NONE",flush=True)

if __name__=="__main__":
    try:main()
    except (Exception,KeyboardInterrupt) as e:
        s=str(e)
        print("STAGING_MAIL_403_DIAG=BLOCKED_"+(s if re.fullmatch(r"[A-Z0-9_]+",s) else type(e).__name__),flush=True)
        sys.exit(2)
