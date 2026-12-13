#!/usr/bin/env python3
"""Exact a892 inline Inertia component repair; final-path compile as kmjstage.
Private mount namespace only. Preserve original sealed files, verify public
FastCGI HTTP, roll back on failure. No route, migration or approval write.
"""
import argparse
import ctypes
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import signal
import socket
import shutil
import stat
import subprocess
import tempfile

SHA = "a892b0d5d851129a9d8ed00c1af1390da6ee584f"
OLD = "b2e69decab3acd861e94e11992cd8a4cff4f2b94"
LIVE = "platform-457481eb652f"
BASE = Path("/home/kmjstage")
RELEASE = BASE / "releases" / SHA
APP = RELEASE / "apps/platform"
FRAMEWORK = APP / "storage/framework"
VIEWS = FRAMEWORK / "views"
SEAL = Path("/etc/kmj-codebridge") / ("main-platform-staging-seal-" + SHA + ".sha256")
APPROVAL = SEAL.parent / "main-platform-staging-approval.json"
LOCK = Path("/run/kmj-main-platform-staging/deploy.lock")
BUILDER_BLOB = "654525519ee4b21c03f41a86da26fcf9f357d6dd"
RUNNER_SHA = "27f4c1734b15f886f761f60e37b6db9ddc5922737159a1c6089ad081b3b96477"
REMOTE = "https://github.com/kmjtechno/kmj-main-platform.git"
ENV = {"PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LANG": "C", "GIT_TERMINAL_PROMPT": "0"}
PHP_COMPILE = r"""<?php
try {
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $path = getcwd().'/storage/framework/views';
    if (config('view.compiled') !== $path) {
        throw new RuntimeException('compile path');
    }
    $compiler = $app->make('blade.compiler');
    $names = [];
    // Both exact locked vendor components have parameter-independent literal
    // render() bodies. Do not invoke constructors (SSR dispatch).
    foreach ([Inertia\View\Components\Head::class, Inertia\View\Components\App::class] as $class) {
        $instance = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $contents = $instance->render();
        if (!is_string($contents) || strlen($contents) > 4096 || $contents === '') {
            throw new RuntimeException('inline render scope');
        }
        $name = $instance->resolveView();
        if ($name !== '__components::'.hash('xxh128', $contents)) {
            throw new RuntimeException('component name');
        }
        $source = $app->make('view')->getFinder()->find($name);
        if ($source !== $path.'/'.hash('xxh128', $contents).'.blade.php'
            || file_get_contents($source) !== $contents) {
            throw new RuntimeException('inline source scope');
        }
        $compiler->compile($source);
        $compiled = $compiler->getCompiledPath($source);
        if (dirname($compiled) !== $path || !is_file($compiled)) {
            throw new RuntimeException('compiled scope');
        }
        if ($compiler->isExpired($source)) {
            sleep(1);
            $compiler->compile($source);
        }
        if ($compiler->isExpired($source)) {
            throw new RuntimeException('compiled expired');
        }
        $names[] = basename($source);
        $names[] = basename($compiled);
    }
    if (count(array_unique($names)) !== 4) {
        throw new RuntimeException('component collision');
    }
    sort($names);
    foreach ($names as $name) {
        echo "GENERATED=".$name."\n";
    }
    echo "COMPILE_OK\n";
} catch (Throwable $e) {
    echo "COMPILE_FAILED ".get_class($e)."\n";
    exit(1);
}
"""

NAMESPACE = r"""set -eu
mount --bind "$1" "$2"
cd "$3"
exec /usr/sbin/runuser -u kmjstage -- /usr/bin/env -i PATH=/usr/bin:/bin HOME=/home/kmjstage /usr/bin/php8.4 -d display_errors=0 -d log_errors=0
"""

def warm(output):
    # Only the private mount namespace sees the writable cache, at exactly
    # the final lexical source path. No host bind mount or FPM change.
    result = command(["/usr/bin/unshare", "--mount", "--propagation", "private",
                      "/bin/sh", "-c", NAMESPACE, "kmj-warm",
                      str(output), str(VIEWS), str(APP)],
                     input=PHP_COMPILE.encode(), cwd=APP, timeout=120)
    need(b"COMPILE_OK\n" in result, "COMPILE")
    names = sorted(re.findall(rb"(?m)^GENERATED=([a-f0-9]{32}(?:\.blade)?\.php)$", result))
    need(len(names) == 4 and len(set(names)) == 4, "GENERATED_NAMES")
    need(sum(n.endswith(b".blade.php") for n in names) == 2, "GENERATED_TEMPLATES")
    need(sorted(p.name.encode() for p in output.iterdir()) == names, "GENERATED_SCOPE")
    return [n.decode("ascii") for n in names]


def public_http():
    # Run the direct FCGI client as www-data, not root. Do not print cookies,
    # headers, response bodies, exceptions or application environment.
    script = r'''
import socket,struct,re
sha="a892b0d5d851129a9d8ed00c1af1390da6ee584f"
app="/home/kmjstage/releases/"+sha+"/apps/platform"
def rec(t,d=b""):
    return struct.pack("!BBHHBB",1,t,1,len(d),0,0)+d
def length(n):
    return bytes([n]) if n<128 else struct.pack("!I",n|0x80000000)
def param(k,v):
    k,v=k.encode(),v.encode()
    return length(len(k))+length(len(v))+k+v
def readn(s,n):
    d=bytearray()
    while len(d)<n:
        p=s.recv(n-len(d))
        if not p: raise RuntimeError("truncated")
        d.extend(p)
    return bytes(d)
def probe(uri):
    params={"REQUEST_METHOD":"GET","REQUEST_URI":uri,"QUERY_STRING":"",
      "SCRIPT_FILENAME":app+"/public/index.php","SCRIPT_NAME":"/index.php",
      "DOCUMENT_ROOT":app+"/public","HTTP_HOST":"staging.kmjtechno.com",
      "SERVER_NAME":"staging.kmjtechno.com","SERVER_PORT":"443",
      "SERVER_PROTOCOL":"HTTP/1.1","GATEWAY_INTERFACE":"CGI/1.1",
      "REQUEST_SCHEME":"https","HTTPS":"on","REMOTE_ADDR":"127.0.0.1",
      "REDIRECT_STATUS":"200","CONTENT_LENGTH":"0"}
    out=bytearray();err=bytearray()
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(30);s.connect("/run/kmj-stage-a892-fpm/fpm.sock")
        s.sendall(rec(1,struct.pack("!HB5x",1,0))+rec(4,b"".join(param(k,v) for k,v in params.items()))+rec(4)+rec(5))
        while True:
            v,t,rid,n,pad,_=struct.unpack("!BBHHBB",readn(s,8))
            assert v==1 and rid==1
            d=readn(s,n);readn(s,pad)
            if t==6: out.extend(d)
            elif t==7: err.extend(d)
            elif t==3:
                assert len(d)==8 and d[:5]==b"\0"*5
                break
            assert len(out)+len(err)<=4194304
    h,sep,b=bytes(out).partition(b"\r\n\r\n")
    if not sep: h,sep,b=bytes(out).partition(b"\n\n")
    m=re.search(rb"(?im)^Status:[ \t]*(\d{3})",h)
    status=int(m.group(1)) if m else 200
    exact=re.findall(rb"(?im)^X-KMJ-Deploy-SHA:[ \t]*([^\r\n]+)",h)==[sha.encode()]
    cache=re.findall(rb"(?im)^Cache-Control:[ \t]*([^\r\n]+)",h)
    ok=bool(sep and b.strip() and not err and status==200 and exact and any(b"no-store" in x.lower() for x in cache))
    print("ROUTE="+uri+" HTTP="+str(status)+" RESULT="+("PASS" if ok else "FAIL"),flush=True)
    return ok
results=[]
for uri in ("/","/login","/products"):
    try: results.append(probe(uri))
    except Exception:
        print("ROUTE="+uri+" RESULT=BLOCKED",flush=True)
        results.append(False)
raise SystemExit(0 if all(results) else 2)
'''
    p = subprocess.run(["/usr/sbin/runuser", "-u", "www-data", "--",
                        "/usr/bin/env", "-i", "PATH=/usr/bin:/bin",
                        "/usr/bin/python3", "-I", "-B", "-c", script],
                       env=ENV, cwd="/", capture_output=True, timeout=110)
    for line in p.stdout.splitlines():
        if re.fullmatch(rb"ROUTE=/(?:login|products)? (?:HTTP=\d{3} )?RESULT=(?:PASS|FAIL|BLOCKED)", line):
            print(line.decode("ascii"), flush=True)
    need(p.returncode == 0, "PUBLIC_HTTP_FAILED")


def need(ok, label):
    if not ok:
        raise ValueError(label)


def protected_dir(path):
    for p in (path, *path.parents):
        s = p.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid == 0 and not s.st_mode & 0o022,
             "UNTRUSTED_ROOT_DIRECTORY")


def stamp(s):
    return (s.st_dev, s.st_ino, s.st_mode, s.st_uid, s.st_gid, s.st_nlink,
            s.st_size, s.st_mtime_ns, s.st_ctime_ns)


def read_file(path, owner, limit, protected=True, allow_empty=False):
    if protected:
        protected_dir(path.parent)
    fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC)
    with os.fdopen(fd, "rb") as f:
        s = os.fstat(f.fileno())
        need(stat.S_ISREG(s.st_mode) and s.st_uid == owner and s.st_nlink == 1
             and not s.st_mode & 0o022 and (0 if allow_empty else 1) <= s.st_size <= limit, "FILE_METADATA")
        data = f.read(limit + 1)
        need(len(data) == s.st_size and stamp(s) == stamp(os.fstat(f.fileno()))
             and stamp(s) == stamp(path.lstat()), "FILE_DRIFT")
    return data, s


def command(args, *, input=None, timeout=120, cwd="/"):
    p = subprocess.run(args, input=input, cwd=cwd, env=ENV, capture_output=True,
                       timeout=timeout, check=False)
    if p.returncode != 0:
        marker = re.search(rb"(?m)^(?:COMPILE|HEALTH)_FAILED [A-Za-z0-9_\\]+$", p.stdout)
        if marker:
            print(marker.group().decode("ascii"), flush=True)
        for line in p.stdout.splitlines():
            if re.fullmatch(rb"COMPILE_(?:PHASE=[A-Z_]+|LOCATION=[A-Za-z0-9_.-]+:[0-9]+|TRACE=[A-Za-z0-9_\\:{}().-]+)", line):
                print(line.decode("ascii"), flush=True)
        raise ValueError("COMMAND_FAILED")
    return p.stdout




def exchange(a, b):
    f = getattr(ctypes.CDLL(None, use_errno=True), "renameat2", None)
    need(f is not None, "ATOMIC_EXCHANGE_UNAVAILABLE")
    f.argtypes = [ctypes.c_int, ctypes.c_char_p, ctypes.c_int, ctypes.c_char_p, ctypes.c_uint]
    f.restype = ctypes.c_int
    need(f(-100, os.fsencode(a), -100, os.fsencode(b), 2) == 0, "ATOMIC_EXCHANGE_FAILED")


def sync_dir(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def replace_seal(old, new):
    need(read_file(SEAL, 0, 65)[0] == old, "SEAL_DRIFT")
    fd, path = tempfile.mkstemp(prefix=".kmj-view-seal-", dir=SEAL.parent)
    try:
        with os.fdopen(fd, "wb") as f:
            os.fchmod(f.fileno(), 0o644)
            f.write(new)
            f.flush()
            os.fsync(f.fileno())
        need(read_file(SEAL, 0, 65)[0] == old, "SEAL_DRIFT")
        os.replace(path, SEAL)
        sync_dir(SEAL.parent)
    finally:
        if os.path.lexists(path):
            os.unlink(path)


def guard(b):
    need(b["exact_link"](BASE / "htdocs/staging.kmjtechno.com",
                         BASE / "releases" / OLD / "apps/platform"), "STAGE_DRIFT")
    need(b["exact_link"](Path("/home/kmjprod/current"),
                         Path("/home/kmjprod/releases") / LIVE), "LIVE_DRIFT")
    target = APP / "storage/app"
    source = BASE / "shared/storage-app-b2e69decab3a"
    need(not target.is_symlink() and not source.is_symlink(), "SHARED_STORAGE_LINK")
    mountpoint = command(["/usr/bin/findmnt", "--noheadings", "--output", "TARGET",
                          "--mountpoint", str(target)]).decode().strip()
    need(mountpoint == str(target), "SHARED_STORAGE_MOUNT")
    a, c = target.stat(), source.stat()
    need((a.st_dev, a.st_ino) == (c.st_dev, c.st_ino), "SHARED_STORAGE_DRIFT")
    need(command(["/usr/bin/systemctl", "is-active", "kmj-stage-a892-fpm.service"]).strip()
         == b"active", "DEDICATED_FPM_INACTIVE")
    for file, digest in (
        (Path("/etc/systemd/system/kmj-stage-a892-fpm.service"),
         "1758661191d04847dcb538bdcde135c8a0d74eae5f62c3d0100fd45432d3c9ef"),
        (Path("/etc/kmj-stage-a892-fpm/php-fpm.conf"),
         "a07a4f9f08280bee0a194f02bfb587c00db6b5647cb6c82c3c32605c74f5065e"),
    ):
        raw, _ = read_file(file, 0, 65536)
        need(hashlib.sha256(raw).hexdigest() == digest, "DEDICATED_FPM_PIN")
    need(hashlib.sha256(Path("/etc/nginx/sites-available/staging.kmjtechno.com.conf").read_bytes()).hexdigest()
         == "c619e1d581cc298dbf6fa616eb1835b22ad42d923e112d18265dc45b5d91fb33", "STAGE_ROUTE_DRIFT")
    refs = command(["/usr/bin/git", "ls-remote", "--exit-code", REMOTE,
                    "refs/heads/main", "refs/heads/staging-approved"], timeout=30)
    need(set(refs.decode().splitlines()) ==
         {SHA + "\trefs/heads/main", SHA + "\trefs/heads/staging-approved"}, "SOURCE_DRIFT")
    head = command(["/usr/bin/git", "-c", "safe.directory=" + str(RELEASE),
                    "-C", str(RELEASE), "rev-parse", "HEAD"]).decode().strip()
    need(head == SHA, "CANDIDATE_HEAD")
    approval, _ = read_file(APPROVAL, 0, 65536)
    need(json.loads(approval).get("approvedSha") != SHA, "CANDIDATE_ALREADY_APPROVED")
    runner = b["protected_root_file"](b["RUNNER"])
    need(hashlib.sha256(runner).hexdigest() == RUNNER_SHA, "RUNNER_DRIFT")
    raw, _ = read_file(APP / ".env", 0, 1048576)
    need(b["staging_env_isolated"](raw), "ENV_SCOPE")
    old = BASE / "releases" / OLD / "apps/platform/.env"
    need(b["normalize_candidate_mailer"](old.read_bytes()) == raw, "ENV_DRIFT")
    need(not (APP / "bootstrap/cache/config.php").exists(), "CONFIG_CACHE_PRESENT")


def copy_original_tree(source, dest, owner=0):
    """Copy only an already seal-verified immutable subtree, without name guesses."""
    entries = 0
    total = 0

    def metadata(src, dst, st):
        os.chown(dst, st.st_uid, st.st_gid, follow_symlinks=False)
        os.chmod(dst, stat.S_IMODE(st.st_mode))
        # Preserve ACLs and other extended metadata, not merely digest-covered mode.
        attrs = {k: os.getxattr(src, k, follow_symlinks=False)
                 for k in os.listxattr(src, follow_symlinks=False)}
        for k in os.listxattr(dst, follow_symlinks=False):
            if k not in attrs:
                os.removexattr(dst, k, follow_symlinks=False)
        for k, v in attrs.items():
            os.setxattr(dst, k, v, follow_symlinks=False)
        need({k: os.getxattr(dst, k, follow_symlinks=False)
              for k in os.listxattr(dst, follow_symlinks=False)} == attrs,
             "ORIGINAL_VIEW_XATTR")
        os.utime(dst, ns=(st.st_atime_ns, st.st_mtime_ns), follow_symlinks=False)
        copied = dst.lstat()
        need((copied.st_uid, copied.st_gid, copied.st_mode, copied.st_mtime_ns) ==
             (st.st_uid, st.st_gid, st.st_mode, st.st_mtime_ns), "ORIGINAL_VIEW_METADATA")

    def visit(src, dst, depth):
        nonlocal entries, total
        st = src.lstat()
        need(stat.S_ISDIR(st.st_mode) and st.st_uid == owner and
             not st.st_mode & 0o022 and depth <= 16, "ORIGINAL_VIEW_DIRECTORY")
        names = sorted(p.name for p in src.iterdir())
        for name in names:
            entries += 1
            need(entries <= 4000 and "\n" not in name and "\r" not in name,
                 "ORIGINAL_VIEW_TREE_BOUND")
            p, q = src / name, dst / name
            info = p.lstat()
            if stat.S_ISDIR(info.st_mode):
                q.mkdir(mode=0o700)
                visit(p, q, depth+1)
            else:
                need(stat.S_ISREG(info.st_mode), "ORIGINAL_VIEW_SPECIAL")
                data, info = read_file(p, owner, 4*1024*1024,
                                       protected=False, allow_empty=True)
                total += len(data)
                need(total <= 128*1024*1024, "ORIGINAL_VIEW_TREE_BYTES")
                fd = os.open(q, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
                with os.fdopen(fd, "wb") as out:
                    out.write(data)
                    out.flush()
                    metadata(p, q, info)
                    os.fsync(out.fileno())
                copied, _ = read_file(q, owner, 4*1024*1024,
                                      protected=False, allow_empty=True)
                need(copied == data and stamp(p.lstat()) == stamp(info),
                     "ORIGINAL_VIEW_COPY_DRIFT")
        need(sorted(p.name for p in src.iterdir()) == names and
             stamp(src.lstat()) == stamp(st), "ORIGINAL_VIEW_DIRECTORY_DRIFT")
        metadata(src, dst, st)
        sync_dir(dst)

    visit(source, dest, 0)
    return entries


def copy_views(src, dest, uid, names):
    # The original tree is already verified by the root-owned release seal.
    # Preserve every original entry; strict generated-name and collision
    # checks still apply to the four new files only.
    original = copy_original_tree(VIEWS, dest)
    print("ORIGINAL_VIEW_ENTRIES_PRESERVED="+str(original), flush=True)
    for name in names:
        need(re.fullmatch(r"[a-f0-9]{32}(?:\.blade)?\.php", name) is not None, "VIEW_NAME")
        data, st = read_file(src / name, uid, 4*1024*1024, protected=False)
        need(not os.path.lexists(dest / name), "VIEW_COLLISION")
        fd = os.open(dest / name, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o444)
        with os.fdopen(fd, "wb") as out:
            out.write(data)
            out.flush()
            os.fchmod(out.fileno(), 0o444)
            os.utime(out.fileno(), ns=(st.st_atime_ns, st.st_mtime_ns))
            os.fsync(out.fileno())
        if not name.endswith(".blade.php"):
            command(["/usr/sbin/runuser", "-u", "kmjstage", "--",
                     "/usr/bin/php8.4", "-l", str(dest/name)], timeout=15)
    need(sorted(p.name for p in src.iterdir()) == names, "VIEW_LIST_DRIFT")
    sync_dir(dest)
    return len(names)


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--builder", type=Path, required=True)
    p.add_argument("--apply", action="store_true")
    p.add_argument("--confirm", default="")
    args = p.parse_args()
    need(os.geteuid() == 0 and socket.gethostname().split(".")[0] == "KMJ-elite", "HOST_ROOT")
    need((args.apply and args.confirm == "OWNER_RESEAL_EXACT_STAGING_INLINE_VIEWS") or
         (not args.apply and not args.confirm), "CONFIRMATION")
    os.umask(0o077)
    raw, _ = read_file(args.builder, 0, 65536)
    need(hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest() == BUILDER_BLOB,
         "BUILDER_PIN")
    b = runpy.run_path(str(args.builder))
    protected_dir(FRAMEWORK)
    protected_dir(VIEWS)
    need(command(["/usr/bin/systemctl", "show", "kmj-main-platform-staging-deploy.service",
                  "-p", "ActiveState", "--value"]).strip() == b"inactive", "STAGE_UNIT_BUSY")
    if not os.path.lexists(LOCK.parent):
        LOCK.parent.mkdir(mode=0o700)
    protected_dir(LOCK.parent)
    fd = os.open(LOCK, os.O_RDONLY | os.O_CREAT | os.O_NOFOLLOW | os.O_NONBLOCK, 0o600)
    with os.fdopen(fd, "rb") as lock:
        st = os.fstat(lock.fileno())
        need(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and st.st_nlink == 1
             and stat.S_IMODE(st.st_mode) == 0o600, "LOCK_SCOPE")
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        guard(b)
        old_seal, _ = read_file(SEAL, 0, 65)
        need(re.fullmatch(rb"[a-f0-9]{64}\n?", old_seal) is not None, "SEAL_FORMAT")
        need(b["seal_sha"](APP) == old_seal.decode().strip(), "ORIGINAL_SEAL")
        print("ORIGINAL_SEAL=PASS", flush=True)
        import pwd
        user = pwd.getpwnam("kmjstage")
        scratch = Path(tempfile.mkdtemp(prefix="kmj-view-repair-", dir="/run"))
        # Root-only ancestor: normal stage workers cannot reach the writable
        # scratch on the host. The compiler sees it only via its private bind.
        scratch.chmod(0o700)
        output = scratch / "compiled"
        output.mkdir(mode=0o700)
        os.chown(output, user.pw_uid, user.pw_gid)
        names = warm(output)
        print("FINAL_PATH_INLINE_COMPILE=PASS GENERATED_FILES=4", flush=True)
        next_views = Path(tempfile.mkdtemp(prefix="views.before-repair-", dir=FRAMEWORK))
        next_views.chmod(0o755)
        count = copy_views(output, next_views, user.pw_uid, names)
        guard(b)
        need(b["seal_sha"](APP) == old_seal.decode().strip(), "ORIGINAL_SEAL_DRIFT")
        print("ORIGINAL_VIEW_COPY_PREFLIGHT=PASS", flush=True)
        if not args.apply:
            # Only delete the temporary duplicate created by this invocation.
            # The sealed original and all historical backups stay untouched.
            shutil.rmtree(next_views)
            sync_dir(FRAMEWORK)
            print("VIEW_REPAIR=DRY_RUN_NO_SEAL_CHANGE")
            print("SCRATCH="+str(scratch))
            return
        witness = Path(tempfile.mkdtemp(prefix="kmj-view-seal-backup-", dir="/root"))
        (witness / "original.sha256").write_bytes(old_seal)
        print("ORIGINAL_SEAL_BACKUP="+str(witness), flush=True)
        print("ORIGINAL_VIEWS_BACKUP="+str(next_views), flush=True)
        swapped = False
        new_seal = None
        try:
            exchange(VIEWS, next_views)
            swapped = True
            sync_dir(FRAMEWORK)
            public_http()
            new_seal = (b["seal_sha"](APP) + "\n").encode()
            guard(b)
            replace_seal(old_seal, new_seal)
            need(read_file(SEAL, 0, 65)[0] == new_seal, "SEAL_READBACK")
            need(b["seal_sha"](APP) == new_seal.decode().strip(), "FINAL_SEAL")
            guard(b)
        except BaseException:
            if swapped:
                current = read_file(SEAL, 0, 65)[0]
                need(current in (old_seal, new_seal), "ROLLBACK_SEAL_DRIFT")
                exchange(VIEWS, next_views)
                sync_dir(FRAMEWORK)
                if current != old_seal:
                    replace_seal(current, old_seal)
                need(b["seal_sha"](APP) == old_seal.decode().strip(), "ROLLBACK_SEAL")
                print("VIEW_REPAIR_ROLLBACK=PASS", flush=True)
            raise
        print("COMPILED_VIEWS="+str(count))
        print("IMMUTABLE_PUBLIC_HTTP=PASS")
        print("CANDIDATE_SECURITY_SEAL=REGENERATED_VERIFIED")
        print("STAGING_POINTER=UNCHANGED PRODUCTION_POINTER=UNCHANGED APPROVAL_UPDATED=NO")
        print("VIEW_REPAIR=PASS")


if __name__ == "__main__":
    def interrupted(_signum, _frame):
        raise InterruptedError("SIGNAL")
    signal.signal(signal.SIGHUP, interrupted)
    signal.signal(signal.SIGTERM, interrupted)
    try:
        main()
    except (OSError, ValueError, KeyError, subprocess.SubprocessError) as e:
        # No raw subprocess output, environment or credentials.
        print("VIEW_REPAIR=BLOCKED_" + (str(e) if isinstance(e, ValueError)
              and re.fullmatch(r"[A-Z_]+", str(e)) else type(e).__name__))
        raise SystemExit(2)
