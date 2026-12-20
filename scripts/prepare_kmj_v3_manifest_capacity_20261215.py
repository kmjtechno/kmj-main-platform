#!/usr/bin/env python3
"""Prepare a bounded manifest-capacity candidate from exact incumbent bytes.

Source-only candidate creation in an owner-private /root workspace. Never
installs, executes candidate source, touches existing backups, changes units,
starts a timer, grants release approval or certifies restore. The installed
Certbot-compatible publisher is NOT the older review-only GitHub file.
A separately reviewed, hash-pinned installation is required after generation.
"""
import difflib
import hashlib
import os
from pathlib import Path
import stat
import sys
import tempfile

BASE=Path("/usr/local/libexec/kmj-v3-owner-sources-certbot-20261115")
OLD_RUNTIME=Path("/usr/local/libexec/kmj-offsite-dual-local-v3-certbot-20261115")
NEW_BASE=Path("/usr/local/libexec/kmj-v3-owner-sources-certbot-manifest-20261215")
NEW_RUNTIME=Path("/usr/local/libexec/kmj-offsite-dual-local-v3-certbot-manifest-20261215")
GUARD=Path("/usr/local/libexec/kmj-v3-dual-local-health-onepass-20261215.py")
GUARD_PIN="2bcc3a6509771869958b4ad7c706e4542fc9540ff619e4d1fc8a09a843eca62c"
PUB="KMJ_OFFSITE_V3_LOCAL_DAILY_PUBLISHER_REVIEW_20261115.py"
PINS={
    "KMJ_OFFSITE_V3_DUAL_ARTIFACT_POLICY_REVIEW_20261115.py":"2d3fdc5456c3ee7a75fdb133fdab5e7713e036ed659cc7008c5ec2a8df0139c7",
    "KMJ_OFFSITE_V3_LOCAL_CIPHER_PUBLISHER_REVIEW_20261115.py":"22c85a6a5e239055b69697d47c733e7afe07c9c5cd74cf70478d3577dc3ebc3f",
    PUB:"58a5eb0c9d875620148cbe112e8d76793c103e9c413f1528023ea4523993e4de",
    "KMJ_OFFSITE_V3_DAILY_SOURCE_BUILDER_REVIEW_20261115.py":"ef310b88c2a2295c2fd7126f7e560372a164771c1baba872e5396755041a20fc",
    "KMJ_OFFSITE_V3_TRANSFER_BOUND_TRANSACTION_REVIEW_20261115.py":"cebc9366412ef689e4887d0ebac958989842c55fade1feff607f754c1bd209ea",
    "KMJ_OFFSITE_V3_PINNED_V2_ADMISSION_REVIEW_20261115.py":"a476833c2185f2271693ee5f957fc1434a782284a9c0050001ca3b2fd44594ed",
}
CAP=16*1024*1024

class Deny(Exception):
    pass

def need(ok,reason):
    if not ok:raise Deny(reason)

def sha(raw):
    return hashlib.sha256(raw).hexdigest()

def read_pinned(path,pin):
    for p in path.parents:
        st=p.lstat()
        need(stat.S_ISDIR(st.st_mode) and st.st_uid==0 and not st.st_mode&0o022,
             "SOURCE_PARENT_UNTRUSTED")
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK|os.O_CLOEXEC)
    with os.fdopen(fd,"rb") as f:
        a=os.fstat(f.fileno())
        need(stat.S_ISREG(a.st_mode) and a.st_uid==0 and a.st_nlink==1 and
             not a.st_mode&0o022 and 128<=a.st_size<=131072,"SOURCE_METADATA_UNTRUSTED")
        raw=f.read(131073)
        b=os.fstat(f.fileno())
        c=path.lstat()
        key=lambda s:(s.st_dev,s.st_ino,s.st_uid,s.st_mode,s.st_nlink,s.st_size,s.st_mtime_ns,s.st_ctime_ns)
        need(len(raw)==a.st_size and key(a)==key(b)==key(c) and sha(raw)==pin,
             "SOURCE_PIN_OR_IDENTITY_DRIFT")
        return raw

def exact_replace(raw,old,new):
    need(raw.count(old)==1,"MANIFEST_SOURCE_ANCHOR_DRIFT")
    return raw.replace(old,new,1)

def patch_publisher(raw):
    # Only the two exact old size/read anchors. Preserve all manifest digest,
    # directory, Certbot, nofollow, and no-clobber logic verbatim.
    need(b"def certbot_link_target(" in raw and b"MANIFEST_SIZE_UNEXPECTED" in raw,
         "CERTBOT_PUBLISHER_CONTRACT_REQUIRED")
    patched=exact_replace(raw,b"80<=mstat.st_size<=65536",
                          b"80<=mstat.st_size<=16777216")
    patched=exact_replace(patched,b"os.read(mf,65537)",b"os.read(mf,16777217)")
    compile(patched,PUB,"exec")
    return patched

def patch_guard(raw,publisher_pin):
    patched=exact_replace(raw,str(BASE).encode(),str(NEW_BASE).encode())
    patched=exact_replace(patched,str(OLD_RUNTIME).encode(),str(NEW_RUNTIME).encode())
    patched=exact_replace(patched,PINS[PUB].encode(),publisher_pin.encode())
    patched=exact_replace(patched,b"if mstat.st_size>64000:raise Deny",
                          b"if not 80<=mstat.st_size<=16777216:raise Deny")
    patched=exact_replace(patched,b"os.read(mf,64001)",b"os.read(mf,16777217)")
    patched=exact_replace(patched,b'        builder.new_private_file(fd,"SHA256SUMS.new",fresh)',
        b'        if len(fresh)>16777216:raise Deny("DAILY_MANIFEST_OVERSIZE_AFTER_APPEND")\n'
        b'        builder.new_private_file(fd,"SHA256SUMS.new",fresh)')
    compile(patched,"candidate-guard.py","exec")
    return patched

def write_new(path,raw):
    fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW|os.O_CLOEXEC,0o600)
    with os.fdopen(fd,"wb") as f:
        os.fchmod(f.fileno(),0o600)
        f.write(raw);f.flush();os.fsync(f.fileno())

def syncdir(path):
    fd=os.open(path,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW|os.O_CLOEXEC)
    try:os.fsync(fd)
    finally:os.close(fd)

def run():
    need(os.geteuid()==0 and os.uname().nodename.lower()=="kmj-elite","ELITE_ROOT_REQUIRED")
    for p in (NEW_BASE,NEW_RUNTIME):
        need(not os.path.lexists(p),"NEW_BUNDLE_PATH_ALREADY_EXISTS")
    raw={name:read_pinned(BASE/name,pin) for name,pin in PINS.items()}
    for name,pin in PINS.items():
        need(read_pinned(OLD_RUNTIME/name,pin)==raw[name],"RUNTIME_BUNDLE_DRIFT")
    old_guard=read_pinned(GUARD,GUARD_PIN)
    pub=patch_publisher(raw[PUB])
    guard=patch_guard(old_guard,sha(pub))
    original=raw[PUB]
    raw[PUB]=pub
    # Output only source code and source digests, never snapshot data or
    # secret material. No candidate is executed or installed.
    root=Path(tempfile.mkdtemp(prefix="kmj-manifest-candidate-15122026.",dir="/root"))
    bundle=root/"bundle"
    bundle.mkdir(mode=0o700)
    for name,data in raw.items():
        write_new(bundle/name,data)
    write_new(root/"guard.py",guard)
    patch="".join(difflib.unified_diff(original.decode().splitlines(True),pub.decode().splitlines(True),
                fromfile="incumbent-publisher",tofile="candidate-publisher"))
    patch+="".join(difflib.unified_diff(old_guard.decode().splitlines(True),guard.decode().splitlines(True),
                fromfile="incumbent-guard",tofile="candidate-guard"))
    write_new(root/"review.diff",patch.encode())
    index={**{"bundle/"+n:sha(v) for n,v in raw.items()},"guard.py":sha(guard),"review.diff":sha(patch.encode())}
    write_new(root/"SOURCE-SHA256SUMS","".join(f"{v}  {n}\n" for n,v in sorted(index.items())).encode())
    syncdir(bundle);syncdir(root);syncdir(root.parent)
    print("CANDIDATE_WORKSPACE="+str(root))
    print("CANDIDATE_PUBLISHER_SHA256="+sha(pub))
    print("CANDIDATE_GUARD_SHA256="+sha(guard))
    print("SOURCE_DIFF_SHA256="+sha(patch.encode()))
    print("MANIFEST_CAP_BYTES="+str(CAP))
    print("CANDIDATE_PREPARED_NOT_INSTALLED=PASS")

if __name__=="__main__":
    try:
        need(len(sys.argv)==1,"FIXED_NO_ARGUMENTS_REQUIRED")
        run()
    except (Deny,OSError,ValueError,SyntaxError) as exc:
        print("BLOCKER="+(str(exc) if isinstance(exc,Deny) else type(exc).__name__.upper()))
        sys.exit(2)
    finally:
        print("BACKUP_UNIT_PRODUCTION_MUTATION=NO")
