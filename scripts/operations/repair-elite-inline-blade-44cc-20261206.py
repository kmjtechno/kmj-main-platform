#!/usr/bin/env python3
"""Owner-only exact 44cc staging generated Blade cache repair; no source/DB/route changes."""
import base64
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import shutil
import socket
import stat
import struct
import subprocess
import sys
import tempfile
import time

H = "44cc72666d152a53fc3f52f21c007ca73986312e"
R = Path("/home/kmjstage/releases") / H
APP = R / "apps/platform"
VIEWS = APP / "storage/framework/views"
SEAL = Path("/etc/kmj-codebridge/main-platform-staging-seal-" + H + ".sha256")
RUNNER = Path("/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh")
HELPER = R / "scripts/operations/prepare-elite-root-staging-candidate-20261119.py"
UNIT = "kmj-stage-44cc-fpm.service"
SOCKET = Path("/run/kmj-stage-44cc-fpm/fpm.sock")
SITE = Path("/home/kmjstage/htdocs/staging.kmjtechno.com")
OLD = Path("/home/kmjstage/releases/b2e69decab3acd861e94e11992cd8a4cff4f2b94/apps/platform")
LIVE = Path("/home/kmjprod/current")
LIVE_TARGET = Path("/home/kmjprod/releases/platform-f2d4fe2be90e")
VHOST = Path("/etc/nginx/sites-enabled/staging.kmjtechno.com.conf")
ENV = {"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LANG": "C"}
CONFIRM = "OWNER_REPAIR_EXACT_GENERATED_BLADE_ONLY"

PHP = r'''
chdir($argv[1]);
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
if (!$app->environment("staging") || config("view.compiled") !== $argv[1]."/storage/framework/views") {
    throw new RuntimeException("STAGING_VIEW_SCOPE");
}
if ($argv[2] === "probe") {
    $handler = $app->make(Illuminate\Contracts\Debug\ExceptionHandler::class);
    $handler->reportable(function(Throwable $e) {
        for ($i=0; $e && $i<6; $i++, $e=$e->getPrevious()) {
            if (str_contains($e->getMessage(), "tempnam")) {
                foreach ($e->getTrace() as $frame) {
                    if (($frame["function"] ?? "") === "createBladeViewFromString") {
                        fwrite(STDERR, "INLINE_COMPONENT_TEMPNAM=YES\n");
                    }
                }
            }
        }
    });
    $request = Illuminate\Http\Request::create("https://staging.kmjtechno.com/", "GET", server:["HTTP_ACCEPT"=>"text/html"]);
    $response = $kernel->handle($request);
    echo "CLI_HOME_HTTP=".$response->getStatusCode()."\n";
    exit;
}
$c = $app->make("blade.compiler");
$out = [];
foreach ([Inertia\View\Components\Head::class, Inertia\View\Components\App::class] as $name) {
    $reflection = new ReflectionClass($name);
    $expected = $argv[1]."/vendor/inertiajs/inertia-laravel/src/View/Components/".$reflection->getShortName().".php";
    if ($reflection->getFileName() !== $expected) {
        throw new RuntimeException("COMPONENT_SOURCE_SCOPE");
    }
    // These exact pinned classes' render() methods return literal templates.
    // Do not construct components (constructors may invoke the SSR dispatcher).
    $raw = $reflection->newInstanceWithoutConstructor()->render();
    if (!is_string($raw) || strlen($raw)<20 || strlen($raw)>16384) {
        throw new RuntimeException("COMPONENT_TEMPLATE_SCOPE");
    }
    $source = $argv[1]."/storage/framework/views/".hash("xxh128", $raw).".blade.php";
    $compiled = $c->getCompiledPath($source);
    $c->setPath($source);
    $append = new ReflectionMethod($c, "appendFilePath");
    $body = $append->invoke($c, $c->compileString($raw));
    $out[] = ["source"=>basename($source), "raw"=>base64_encode($raw),
              "compiled"=>basename($compiled), "php"=>base64_encode($body)];
}
echo json_encode($out, JSON_THROW_ON_ERROR);
'''

def require(ok, label):
    if not ok:
        raise RuntimeError(label)

def run(args, timeout=60, check=True):
    r = subprocess.run([str(x) for x in args], cwd="/", env=ENV,
                       capture_output=True, timeout=timeout, check=False)
    if check:
        require(r.returncode == 0, "COMMAND_FAILED")
    return r

def secure_regular(path, limit):
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    with os.fdopen(fd, "rb") as f:
        a = os.fstat(f.fileno())
        require(stat.S_ISREG(a.st_mode) and a.st_uid == 0 and a.st_nlink == 1
                and not a.st_mode & 0o022 and 0 < a.st_size <= limit, "ROOT_FILE_METADATA")
        raw = f.read(limit+1)
        b = os.fstat(f.fileno())
        require(len(raw)==a.st_size and (a.st_dev,a.st_ino,a.st_mtime_ns,a.st_ctime_ns)
                ==(b.st_dev,b.st_ino,b.st_mtime_ns,b.st_ctime_ns), "ROOT_FILE_DRIFT")
        return raw

def blob(raw):
    return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()

def scope():
    require(SITE.is_symlink() and SITE.resolve(strict=True)==OLD, "STAGE_POINTER_DRIFT")
    require(LIVE.is_symlink() and LIVE.resolve(strict=True)==LIVE_TARGET, "PRODUCTION_POINTER_DRIFT")
    require(hashlib.sha256(VHOST.read_bytes()).hexdigest()=="01031d4d5bf8ff6ab11bea193b6a481bb7bc8a609e3a2234e6dc8a4ac0de837d", "VHOST_DRIFT")
    require(run(["git","-c","safe.directory="+str(R),"-C",R,"rev-parse","HEAD"]).stdout.strip()==H.encode(), "SOURCE_SHA")
    require(not run(["git","-c","safe.directory="+str(R),"-C",R,"status","--porcelain","--untracked-files=no"]).stdout.strip(), "TRACKED_SOURCE_DRIFT")

def php(mode):
    return run(["runuser","-u","kmjstage","--","env","-i","PATH=/usr/bin:/bin",
                "APP_ENV=staging","APP_DEBUG=0","MAIL_MAILER=log","/usr/bin/php8.4",
                "-d","display_errors=0","-d","log_errors=0","-r",PHP,APP,mode],timeout=90)

def lock(path):
    fd=os.open(path,os.O_RDWR|os.O_CREAT|os.O_NOFOLLOW|os.O_NONBLOCK,0o600)
    st=os.fstat(fd)
    require(stat.S_ISREG(st.st_mode) and st.st_uid==0 and st.st_nlink==1
            and stat.S_IMODE(st.st_mode)==0o600,"LOCK_METADATA")
    fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
    return fd

def atomic_seal(old,new):
    require(secure_regular(SEAL,65)==old,"SEAL_DRIFT")
    fd,name=tempfile.mkstemp(prefix=".kmj-inline-seal-",dir=SEAL.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            os.fchmod(f.fileno(),0o644)
            f.write(new)
            f.flush()
            os.fsync(f.fileno())
        require(secure_regular(SEAL,65)==old,"SEAL_DRIFT")
        os.replace(name,SEAL)
        fd=os.open(SEAL.parent,os.O_RDONLY|os.O_DIRECTORY)
        try: os.fsync(fd)
        finally: os.close(fd)
    finally:
        if os.path.lexists(name): os.unlink(name)

def private_http(uri, expected):
    with socket.socket(socket.AF_UNIX) as s:
        s.settimeout(35)
        s.connect(str(SOCKET))
        def record(t,data):
            s.sendall(struct.pack("!BBHHBB",1,t,1,len(data),0,0)+data)
        def size(n):
            return bytes([n]) if n<128 else struct.pack("!I",n|0x80000000)
        def read(n):
            out=b""
            while len(out)<n:
                c=s.recv(n-len(out))
                require(bool(c),"FASTCGI_EOF")
                out+=c
            return out
        params={"SCRIPT_FILENAME":str(APP/"public/index.php"),"SCRIPT_NAME":"/index.php",
                "DOCUMENT_ROOT":str(APP/"public"),"REQUEST_METHOD":"GET","REQUEST_URI":uri,
                "QUERY_STRING":"","SERVER_NAME":"staging.kmjtechno.com","HTTP_HOST":"staging.kmjtechno.com",
                "SERVER_PORT":"443","SERVER_PROTOCOL":"HTTP/1.1","HTTPS":"on","REMOTE_ADDR":"127.0.0.1",
                "REDIRECT_STATUS":"200","HTTP_ACCEPT":"text/html"}
        data=b""
        for k,v in params.items():
            k,v=k.encode(),v.encode()
            data+=size(len(k))+size(len(v))+k+v
        record(1,struct.pack("!HB5x",1,0));record(4,data);record(4,b"");record(5,b"")
        out=b""
        while True:
            ver,t,r,n,pad,_=struct.unpack("!BBHHBB",read(8))
            chunk=read(n);read(pad)
            require(ver==1 and r==1,"FASTCGI_RECORD")
            if t==6:
                out+=chunk
                require(len(out)<4194304,"FASTCGI_LIMIT")
            if t==3:
                require(chunk[:5]==b"\0"*5,"FASTCGI_END")
                break
        headers,sep,body=out.partition(b"\r\n\r\n")
        require(bool(sep),"FASTCGI_HEADERS")
        parsed={}
        for line in headers.splitlines():
            k,_,v=line.partition(b":")
            parsed[k.lower()]=v.strip()
        status=int(parsed.get(b"status",b"200").split()[0])
        print("PRIVATE_ROUTE="+uri+" HTTP="+str(status),flush=True)
        require(status in expected,"PRIVATE_ROUTE_HTTP")
        if uri in ("/","/products"):
            require(parsed.get(b"x-kmj-deploy-sha")==H.encode() and b"<html" in body.lower(),
                    "PRIVATE_ROUTE_IDENTITY")

def main():
    require(os.geteuid()==0 and socket.gethostname().split(".")[0]=="KMJ-elite","HOST_ROOT")
    require(sys.argv[1:]==["--confirm",CONFIRM],"OWNER_CONFIRMATION")
    os.umask(0o077)
    require(blob(secure_regular(HELPER,262144))=="c12529c8ddc361237310763df6edc985952ea695","HELPER_PIN")
    require(hashlib.sha256(secure_regular(RUNNER,65536)).hexdigest()=="27f4c1734b15f886f761f60e37b6db9ddc5922737159a1c6089ad081b3b96477","RUNNER_PIN")
    helper=runpy.run_path(str(HELPER))
    prep_lock=lock("/run/lock/kmj-stage-root-prepare.lock")
    lockdir=Path("/run/kmj-main-platform-staging")
    lockdir.mkdir(mode=0o755,exist_ok=True)
    st=lockdir.lstat()
    require(stat.S_ISDIR(st.st_mode) and st.st_uid==0 and not st.st_mode&0o022,"DEPLOY_LOCK_DIR")
    deploy_lock=lock(lockdir/"deploy.lock")
    try:
        scope()
        old=secure_regular(SEAL,65)
        require(re.fullmatch(rb"[a-f0-9]{64}\n?",old) and helper["seal_sha"](APP)==old.decode().strip(),"ORIGINAL_SEAL")
        print("ORIGINAL_SEAL=PASS",flush=True)
        p=php("probe")
        require(p.stdout.strip()==b"CLI_HOME_HTTP=500" and b"INLINE_COMPONENT_TEMPNAM=YES" in p.stderr,"INLINE_COMPONENT_CAUSE_NOT_PROVEN")
        print("INLINE_COMPONENT_TEMPNAM=CONFIRMED",flush=True)
        data=json.loads(php("generate").stdout)
        require(isinstance(data,list) and len(data)==2,"GENERATED_COMPONENT_COUNT")
        backup=Path(tempfile.mkdtemp(prefix=".kmj-inline-view-recovery-",dir=R.parent))
        oldseal=backup/"original-seal.sha256"
        oldseal.write_bytes(old)
        target=backup/"views"
        shutil.copytree(VIEWS,target,symlinks=False,copy_function=shutil.copy2)
        require(stat.S_IMODE(target.stat().st_mode)==0o755,"VIEW_DIRECTORY_MODE")
        added=0
        for row in data:
            require(set(row)=={"source","raw","compiled","php"},"GENERATOR_SCHEMA")
            names=[row["source"],row["compiled"]]
            require(re.fullmatch(r"[a-f0-9]{32}\.blade\.php",names[0]) and re.fullmatch(r"[a-f0-9]{32}\.php",names[1]),"GENERATED_FILENAME")
            raws=[base64.b64decode(row["raw"],validate=True),base64.b64decode(row["php"],validate=True)]
            require(all(0<len(b)<=65536 for b in raws),"GENERATED_SIZE")
            for n,b in zip(names,raws):
                p=target/n
                if p.exists():
                    require(secure_regular(p,65536)==b,"EXISTING_GENERATED_FILE_DIFFERS")
                else:
                    fd=os.open(p,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o444)
                    with os.fdopen(fd,"wb") as f:
                        f.write(b)
                        f.flush()
                        # The root repair runs with umask 077. An open(0444)
                        # alone therefore produces 0400, which the immutable
                        # staging seal rejects and the stage worker cannot read.
                        os.fchmod(f.fileno(),0o444)
                        os.fsync(f.fileno())
                    added+=1
                st=p.lstat()
                require(stat.S_ISREG(st.st_mode) and st.st_uid==0
                        and st.st_nlink==1 and stat.S_IMODE(st.st_mode)==0o444,
                        "GENERATED_VIEW_MODE")
            # Laravel considers equal source/compiled mtimes expired.
            now=int(time.time())
            os.utime(target/names[0],(now-2,now-2))
            os.utime(target/names[1],(now-1,now-1))
            run(["/usr/bin/php8.4","-n","-l",target/names[1]])
        require(1<=added<=4,"NO_MISSING_GENERATED_FILES")
        print("GENERATED_FILES_ADDED="+str(added),flush=True)
        print("GENERATED_VIEW_PERMISSIONS=ROOT_0444_PASS",flush=True)
        scope()
        require(helper["seal_sha"](APP)==old.decode().strip(),"PRE_SWAP_SEAL")
        run(["systemctl","stop",UNIT])
        swapped=False
        new=None
        try:
            helper["exchange_view_directories"](VIEWS,target)
            swapped=True
            new=(helper["seal_sha"](APP)+"\n").encode()
            require(new.strip()!=old.strip(),"NEW_SEAL_UNCHANGED")
            require(php("probe").stdout.strip()==b"CLI_HOME_HTTP=200","CLI_HOME_REPAIR_FAILED")
            print("CLI_HOME_HTTP=200",flush=True)
            run(["systemctl","start",UNIT])
            for _ in range(15):
                if SOCKET.is_socket(): break
                time.sleep(1)
            require(SOCKET.is_socket(),"NEW_SOCKET_MISSING")
            private_http("/",{200})
            private_http("/products",{200})
            private_http("/login",{200,301,302,303})
            private_http("/up",{200})
            require(helper["seal_sha"](APP)==new.decode().strip(),"POST_QA_SEAL_DRIFT")
            scope()
            atomic_seal(old,new)
            require(secure_regular(SEAL,65)==new,"NEW_SEAL_READBACK")
            for service in ("kmj-stage-a892-fpm.service","php8.4-fpm.service","nginx.service",UNIT):
                require(run(["systemctl","is-active",service]).stdout.strip()==b"active","SERVICE_NOT_ACTIVE")
            print("NEW_SEAL=PASS",flush=True)
            print("ORIGINAL_CACHE_AND_SEAL_BACKUP="+str(backup),flush=True)
            print("INLINE_BLADE_REPAIR=PASS",flush=True)
            print("PUBLIC_ROUTE=UNCHANGED PRODUCTION_POINTER=UNCHANGED DATABASE_MIGRATIONS=NONE",flush=True)
        except BaseException:
            run(["systemctl","stop",UNIT],check=False)
            if swapped:
                helper["exchange_view_directories"](VIEWS,target)
            # Inspect actual protected bytes, including an interrupted
            # atomic publication between rename and the caller's readback.
            current_seal=secure_regular(SEAL,65)
            if new is not None and current_seal==new:
                atomic_seal(new,old)
            else:
                require(current_seal==old,"ROLLBACK_EXTERNAL_SEAL_DRIFT")
            require(helper["seal_sha"](APP)==old.decode().strip(),"ROLLBACK_SEAL_MISMATCH")
            require(secure_regular(SEAL,65)==old,"ROLLBACK_PROTECTED_SEAL_MISMATCH")
            print("REPAIR_ROLLBACK=ORIGINAL_CACHE_AND_SEAL_RESTORED",flush=True)
            raise
    finally:
        os.close(deploy_lock)
        os.close(prep_lock)

if __name__=="__main__":
    try:
        main()
    except (Exception,KeyboardInterrupt) as e:
        msg=str(e)
        print("INLINE_BLADE_REPAIR=BLOCKED_"+(msg if re.fullmatch(r"[A-Z0-9_]+",msg) else type(e).__name__))
        sys.exit(2)
