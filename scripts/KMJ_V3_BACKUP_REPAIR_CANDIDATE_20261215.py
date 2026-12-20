#!/usr/bin/python3
"""Build a review-only V3 repair candidate from the exact previously pinned code.

Never edits installed sources, systemd, certificates, databases or backups.
The resulting manifest is unsigned: protected review and Elite admission of
the exact output digests are required before any installation.
"""
from __future__ import annotations

import hashlib
import json
import os
from pathlib import Path
import stat
import sys

BASE = Path("/usr/local/libexec/kmj-v3-owner-sources-certbot-20261115")
OLD_RUNTIME = Path("/usr/local/libexec/kmj-offsite-dual-local-v3-certbot-20261115")
NEW_BASE = "/usr/local/libexec/kmj-v3-owner-sources-certbot-20261215"
NEW_RUNTIME = "/usr/local/libexec/kmj-offsite-dual-local-v3-certbot-20261215"
OUTPUT = Path("/root/kmj-v3-backup-repair-review-20261215")
RUNNERS = {
    Path("/usr/local/libexec/kmj-v3-dual-local-health-onepass-20261118.py"):
        "bea4fcffefd369b8200628b860a8af7971b3143662a9566b1db8c5d2607ad650",
    Path("/usr/local/libexec/kmj-v3-dual-local-health-onepass-20261126.py"):
        "c772dd3efb0303523530558b8b233fe2fd62e7fb9d105c3f3533a21be768e0f7",
}
PUBLISHER = "KMJ_OFFSITE_V3_LOCAL_DAILY_PUBLISHER_REVIEW_20261115.py"
PINS = {
    "KMJ_OFFSITE_V3_DUAL_ARTIFACT_POLICY_REVIEW_20261115.py":
        "2d3fdc5456c3ee7a75fdb133fdab5e7713e036ed659cc7008c5ec2a8df0139c7",
    "KMJ_OFFSITE_V3_LOCAL_CIPHER_PUBLISHER_REVIEW_20261115.py":
        "22c85a6a5e239055b69697d47c733e7afe07c9c5cd74cf70478d3577dc3ebc3f",
    PUBLISHER: "58a5eb0c9d875620148cbe112e8d76793c103e9c413f1528023ea4523993e4de",
    "KMJ_OFFSITE_V3_DAILY_SOURCE_BUILDER_REVIEW_20261115.py":
        "ef310b88c2a2295c2fd7126f7e560372a164771c1baba872e5396755041a20fc",
    "KMJ_OFFSITE_V3_TRANSFER_BOUND_TRANSACTION_REVIEW_20261115.py":
        "cebc9366412ef689e4887d0ebac958989842c55fade1feff607f754c1bd209ea",
    "KMJ_OFFSITE_V3_PINNED_V2_ADMISSION_REVIEW_20261115.py":
        "a476833c2185f2271693ee5f957fc1434a782284a9c0050001ca3b2fd44594ed",
}
CAP = 262144
MATRIX = {
    "cloudos.kmjtechno.com": "link",
    "kmjtechno.com": "regular",
    "kmjtechno.com-managed": "link",
    "mail.kmjtechno.com": "link",
    "staging.kmjtechno.com": "link",
}
class Deny(ValueError):
    pass

def need(ok, reason):
    if not ok:
        raise Deny(reason)

def sha(raw):
    return hashlib.sha256(raw).hexdigest()

def once(text, old, new):
    need(text.count(old) == 1, "REVIEW_SOURCE_ANCHOR_DRIFT")
    return text.replace(old, new, 1)

def patch_publisher(raw):
    need(sha(raw) == PINS[PUBLISHER], "PUBLISHER_PIN_DRIFT")
    text = raw.decode("utf-8")
    for field, fd in (("st", "f"), ("mstat", "mf")):
        text = once(text, f"80<={field}.st_size<=65536",
                    f"80<={field}.st_size<={CAP}")
        text = once(text, f"os.read({fd},65537)", f"os.read({fd},{CAP+1})")
    compile(text, PUBLISHER, "exec")
    return text.encode("utf-8")

def patch_runner(raw, new_publisher_sha):
    need(sha(raw) in RUNNERS.values(), "RUNNER_PIN_DRIFT")
    text = raw.decode("utf-8")
    text = once(text, str(BASE), NEW_BASE)
    text = once(text, str(OLD_RUNTIME), NEW_RUNTIME)
    text = once(text, PINS[PUBLISHER], new_publisher_sha)
    # Exact lineage identity AND entry type; no new names admitted by count.
    text = once(text, "    count=0\n    links=0\n    regular_files=0\n    lineages=0\n",
                "    expected_matrix="+repr(MATRIX)+"\n"
                "    seen_lineages=set()\n"
                "    count=0\n    links=0\n    regular_files=0\n    lineages=0\n")
    text = once(text, "                fd=os.open(lineage,flags,dir_fd=livefd)",
                "                if lineage not in expected_matrix or lineage in seen_lineages:\n"
                "                    raise Deny(\"CERTBOT_LINEAGE_NOT_PINNED\")\n"
                "                seen_lineages.add(lineage)\n"
                "                fd=os.open(lineage,flags,dir_fd=livefd)")
    text = once(text, "                        if stat.S_ISLNK(before.st_mode):\n",
                "                        if stat.S_ISLNK(before.st_mode):\n"
                "                            if expected_matrix[lineage]!=\"link\":\n"
                "                                raise Deny(\"CERTBOT_LINEAGE_TYPE_DRIFT\")\n")
    text = once(text, "                        elif stat.S_ISREG(before.st_mode):\n",
                "                        elif stat.S_ISREG(before.st_mode):\n"
                "                            if expected_matrix[lineage]!=\"regular\":\n"
                "                                raise Deny(\"CERTBOT_LINEAGE_TYPE_DRIFT\")\n")
    old = ("    if (lineages!=3 or count!=12 or links!=8 or regular_files!=4):"
           if "    if (lineages!=3 or count!=12 or links!=8 or regular_files!=4):" in text
           else "    if (lineages!=4 or count!=16 or links!=12 or regular_files!=4):")
    text = once(text, old,
                "    if (seen_lineages!=set(expected_matrix) or lineages!=5 or "
                "count!=20 or links!=16 or regular_files!=4):")
    for token, replacement in (
        ("CERTBOT_LINEAGES=3_VERIFIED", "CERTBOT_LINEAGES=5_VERIFIED"),
        ("CERTBOT_LINEAGES=4_VERIFIED", "CERTBOT_LINEAGES=5_VERIFIED"),
        ("CERTBOT_STANDARD_INTERNAL_LINKS=8_VERIFIED", "CERTBOT_STANDARD_INTERNAL_LINKS=16_VERIFIED"),
        ("CERTBOT_STANDARD_INTERNAL_LINKS=12_VERIFIED", "CERTBOT_STANDARD_INTERNAL_LINKS=16_VERIFIED"),
    ):
        if token in text:
            text = once(text, token, replacement)
    # Reserve room for exactly one archive digest line and check the final size.
    text = once(text, 'if mstat.st_size>64000:raise Deny("DAILY_MANIFEST_OVERSIZE")',
                f'if not 80<=mstat.st_size<={CAP-128}:raise Deny("DAILY_MANIFEST_OVERSIZE")')
    text = once(text, "body=os.read(mf,64001)", f"body=os.read(mf,{CAP+1})")
    text = once(text, '        builder.new_private_file(fd,"SHA256SUMS.new",fresh)',
                f'        if len(fresh)>{CAP}:raise Deny("DAILY_MANIFEST_OVERSIZE")\n'
                '        builder.new_private_file(fd,"SHA256SUMS.new",fresh)')
    compile(text, "runner.py", "exec")
    return text.encode("utf-8")

def root_bytes(path, pin):
    for parent in reversed(path.parents):
        st = parent.lstat()
        need(stat.S_ISDIR(st.st_mode) and st.st_uid == 0 and not st.st_mode & 0o022,
             "SOURCE_PARENT_UNTRUSTED")
    fd = os.open(path, os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK|os.O_CLOEXEC)
    with os.fdopen(fd, "rb") as f:
        st = os.fstat(f.fileno())
        need(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and st.st_nlink == 1
             and not st.st_mode & 0o022 and 128<=st.st_size<=131072,
             "SOURCE_FILE_UNTRUSTED")
        raw = f.read(131073)
        end = os.fstat(f.fileno())
        need(len(raw)==st.st_size and (st.st_mtime_ns,st.st_ctime_ns,st.st_size)
             == (end.st_mtime_ns,end.st_ctime_ns,end.st_size) and sha(raw)==pin,
             "SOURCE_PIN_DRIFT")
    return raw

def build(runner_path):
    need(os.getuid()==os.geteuid()==0 and os.uname().nodename.split(".")[0]=="KMJ-elite",
         "ELITE_ROOT_REQUIRED")
    need(runner_path in RUNNERS, "RUNNER_NOT_PINNED")
    raw = root_bytes(runner_path, RUNNERS[runner_path])
    bundle = {name:root_bytes(BASE/name,pin) for name,pin in PINS.items()}
    # Verify the current runtime copy too, if present; do not silently replace it.
    for name,pin in PINS.items():
        if os.path.lexists(OLD_RUNTIME/name):
            root_bytes(OLD_RUNTIME/name,pin)
    bundle[PUBLISHER] = patch_publisher(bundle[PUBLISHER])
    candidate = patch_runner(raw,sha(bundle[PUBLISHER]))
    files = {**bundle,"kmj-v3-dual-local-health-onepass-20261215.py":candidate}
    manifest = {"schema":"KMJ_V3_BACKUP_REPAIR_REVIEW_ONLY_V1",
                "original_runner_sha256":sha(raw),
                "certificate_matrix":MATRIX,"manifest_cap":CAP,
                "files":{name:sha(data) for name,data in files.items()},
                "signed":False,"installed":False,"backup_verified":False}
    # No overwrite and no systemd or live path writes.
    os.mkdir(OUTPUT,0o700)
    for name,data in files.items():
        with (OUTPUT/name).open("xb") as out:
            out.write(data);out.flush();os.fsync(out.fileno())
        os.chmod(OUTPUT/name,0o600)
    with (OUTPUT/"manifest.json").open("x",encoding="ascii") as out:
        json.dump(manifest,out,sort_keys=True,indent=2);out.write("\n")
        out.flush();os.fsync(out.fileno())
    fd=os.open(OUTPUT,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try:os.fsync(fd)
    finally:os.close(fd)
    print("V3_REVIEW_CANDIDATE="+str(OUTPUT))
    print("MANIFEST_SHA256="+sha((OUTPUT/"manifest.json").read_bytes()))
    print("SIGNED=NO INSTALL=NO BACKUP_RUN=NO PRODUCTION_CHANGED=NO")

if __name__=="__main__":
    os.umask(0o077)
    try:
        need(len(sys.argv)==2,"EXACT_RUNNER_PATH_REQUIRED")
        build(Path(sys.argv[1]))
    except (Deny,OSError,UnicodeError,SyntaxError) as exc:
        print("RESULT=BLOCKED_REVIEW_CANDIDATE")
        print("BLOCKER="+(str(exc) if isinstance(exc,Deny) else type(exc).__name__.upper()))
        raise SystemExit(3)
