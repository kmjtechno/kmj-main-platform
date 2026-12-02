#!/usr/bin/env bash
# KMJ-elite exact-release local pre-deploy recovery (parameterized): real pg_dump, app storage, disposable
# PostgreSQL restore, integrity checks and root-owned evidence.
# NO production DB writes, no site switch, no approval flag changes, no offsite claim.
set -Eeuo pipefail
umask 077
# Usage (root on KMJ-elite, after the exact candidate is staged):
#   prepare-main-platform-local-recovery-exact.sh <approved-40-hex-sha> <expected-current-release>
# Both values are explicit owner inputs; nothing is inferred from the network.
fail() { echo "KMJ_LOCAL_RECOVERY=BLOCKED $1"; exit 2; }
[[ "$#" -eq 2 ]] || fail EXACT_SHA_AND_CURRENT_RELEASE_REQUIRED
[[ "$1" =~ ^[a-f0-9]{40}$ ]] || fail EXACT_SHA_REQUIRED
[[ "$2" =~ ^platform-[a-f0-9]{12}$ ]] || fail EXPECTED_CURRENT_RELEASE_INVALID
readonly TARGET_SHA="$1"
readonly SHORT_SHA="${TARGET_SHA:0:12}"
readonly EXPECTED_CURRENT="$2"
[[ "platform-$SHORT_SHA" != "$EXPECTED_CURRENT" ]] || fail TARGET_ALREADY_CURRENT
readonly ROOT=/home/kmjprod
readonly BACKUP_DIR=/var/backups/kmj-platform
readonly ARCHIVE="$BACKUP_DIR/pre-deploy-$SHORT_SHA.tar.gz"
readonly WITNESS="$BACKUP_DIR/pre-deploy-$SHORT_SHA.json"
status() { printf '%s=%s\n' "$1" "$2"; }
[[ "$(id -u)" == 0 && "$(hostname -s)" == KMJ-elite ]] || fail WRONG_HOST
[[ -L "$ROOT/current" ]] || fail CURRENT_NOT_SYMLINK
readonly OLD="$(readlink -f "$ROOT/current")"
[[ "$OLD" == "$ROOT"/releases/* && -d "$OLD" ]] || fail CURRENT_RELEASE_UNSAFE
readonly OLD_NAME="$(basename "$OLD")"
[[ "$OLD_NAME" == "$EXPECTED_CURRENT" ]] || fail CURRENT_RELEASE_CHANGED
[[ -d "$ROOT/releases/platform-$SHORT_SHA/.git" ]] || fail CANDIDATE_MISSING
[[ "$(runuser -u kmjprod -- git -C "$ROOT/releases/platform-$SHORT_SHA" rev-parse HEAD)" == "$TARGET_SHA" ]] || fail WRONG_CANDIDATE_SHA
[[ -f "$OLD/apps/platform/.env" && -f "$OLD/apps/platform/vendor/autoload.php" && -d "$OLD/apps/platform/storage/app" ]] || fail SOURCE_APP_MISSING
# GNU tar archives a symlink as a LINK, not its customer upload contents.
# A successful tar listing alone is never an upload backup proof.
[[ ! -L "$OLD/apps/platform/storage/app" && ! -L "$OLD/apps/platform/.env" ]] || fail SOURCE_STORAGE_OR_ENV_LINK
for cmd in git php8.4 pg_dump pg_restore tar sha256sum python3 runuser; do
  command -v "$cmd" >/dev/null 2>&1 || fail "MISSING_$cmd"
done
[[ -d "$BACKUP_DIR" && ! -L "$BACKUP_DIR" ]] || fail BACKUP_DIR_MISSING
[[ ! -e "$ARCHIVE" && ! -L "$ARCHIVE" && ! -e "$WITNESS" && ! -L "$WITNESS" ]] || fail EXISTING_EVIDENCE_REQUIRES_MANUAL_REVIEW
[[ "$(stat -c %U "$BACKUP_DIR")" == root ]] || fail BACKUP_DIR_OWNER
systemctl is-active --quiet nginx || fail NGINX_NOT_ACTIVE
systemctl is-active --quiet php8.4-fpm || fail FPM_NOT_ACTIVE
df -Pk /tmp | awk 'END {exit !($4 > 12582912)}' || fail LOW_FREE_SPACE
pgdir=''
for dir in /usr/lib/postgresql/*/bin; do
  [[ -x "$dir/initdb" && -x "$dir/pg_ctl" && -x "$dir/psql" && -x "$dir/pg_restore" && -x "$dir/createdb" ]] && pgdir="$dir"
done
[[ -n "$pgdir" ]] || fail POSTGRES_RESTORE_BINARIES_MISSING
# Root must never create/truncate through a pre-planted symlink in the sticky /run/lock:
# O_EXCL create (noclobber) never follows a symlink; then require a root-owned 0600 single-link file.
readonly RELEASE_LOCK=/run/lock/kmj-main-platform-production-release.lock
# Only an atomic new 0600 inode is created. Never chmod an existing inode:
# a hostile hardlink or file replacement must fail instead of being repaired.
( umask 077; set -o noclobber; : >"$RELEASE_LOCK" ) 2>/dev/null || :
[[ -f "$RELEASE_LOCK" && ! -L "$RELEASE_LOCK" ]] || fail RELEASE_LOCK_UNSAFE
[[ "$(stat -c '%u:%h:%a' -- "$RELEASE_LOCK")" == "0:1:600" ]] || fail RELEASE_LOCK_UNSAFE
# Read-only open cannot truncate any swapped path. Reattest the actual open
# descriptor and compare its inode with the fixed lock path before/after flock.
exec 9<"$RELEASE_LOCK"
release_lock_fingerprint="$(stat -Lc '%u:%h:%a:%d:%i' -- /proc/self/fd/9)" || fail RELEASE_LOCK_FD_UNSAFE
[[ "$release_lock_fingerprint" == "0:1:600:$(stat -c '%d:%i' -- "$RELEASE_LOCK")" ]] || fail RELEASE_LOCK_FD_UNSAFE
flock -n 9 || fail PRODUCTION_RELEASE_IN_PROGRESS
[[ "$release_lock_fingerprint" == "0:1:600:$(stat -c '%d:%i' -- "$RELEASE_LOCK")" ]] || fail RELEASE_LOCK_CHANGED
scratch="$(mktemp -d /tmp/kmj-local-recovery.XXXXXXXX)"
# Root owns the parent and all archival outputs; only a narrow child workdir
# is writable by the app user. Never write root files in app-writable directories.
chown root:kmjprod "$scratch"
chmod 0750 "$scratch"
install -d -o kmjprod -g kmjprod -m 0700 "$scratch/restore"
started=0
cleanup() {
  if [[ "$started" == 1 ]]; then
    runuser -u kmjprod -- "$pgdir/pg_ctl" -D "$scratch/restore/pgdata" -m immediate -w stop >/dev/null 2>&1 || :
  fi
  rm -rf -- "$scratch"
}
trap cleanup EXIT
# Real production config is read via Laravel as the non-root app user.
# Credentials are passed only in the isolated child process environment.
cat >"$scratch/dump.php" <<'PHP'
<?php
try {
    $root = $argv[1];
    $destination = $argv[2];
    require $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $name = config('database.default');
    $db = config('database.connections.' . $name);
    if (!is_array($db) || ($db['driver'] ?? null) !== 'pgsql' ||
        !empty($db['url']) || !empty($db['read']) || !empty($db['write'])) {
        throw new RuntimeException('DB_CONFIG_NOT_SUPPORTED');
    }
    $host = $db['host'] ?? '';
    if (!in_array($host, ['127.0.0.1', 'localhost', '::1', '/var/run/postgresql', '/run/postgresql'], true)) {
        throw new RuntimeException('DB_NOT_LOCAL');
    }
    $port = (string)($db['port'] ?? '5432');
    $database = $db['database'] ?? null;
    $username = $db['username'] ?? null;
    $password = $db['password'] ?? '';
    if (!preg_match('/^[0-9]{2,5}$/', $port) || !is_string($database) ||
        $database === '' || !is_string($username) || $username === '') {
        throw new RuntimeException('DB_FIELDS_MISSING');
    }
    $command = [
        '/usr/bin/pg_dump', '--format=custom', '--no-owner', '--no-acl',
        '--host=' . $host, '--port=' . $port,
        '--username=' . $username, '--dbname=' . $database,
        '--file=' . $destination,
    ];
    $pipes = [];
    $process = proc_open($command, [
        0 => ['file', '/dev/null', 'r'],
        1 => ['file', '/dev/null', 'w'],
        2 => ['file', '/dev/null', 'w'],
    ], $pipes, $root, [
        'PATH' => '/usr/bin:/bin',
        'PGPASSWORD' => (string)$password,
        'PGCONNECT_TIMEOUT' => '12',
        'PGOPTIONS' => '-c statement_timeout=300000',
    ]);
    if (!is_resource($process) || proc_close($process) !== 0 || !is_file($destination) || filesize($destination) <= 0) {
        throw new RuntimeException('PG_DUMP_FAILED');
    }
    // Count only the three critical authority tables, from the same local
    // production connection. This is a READ-ONLY transaction after pg_dump:
    // concurrent writes may make the witness fail safely, never claim parity.
    $connection = $app->make('db')->connection($name);
    $connection->beginTransaction();
    $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $counts = [];
    foreach (['users', 'organizations', 'entitlements'] as $table) {
        $count = $connection->table('public.' . $table)->count();
        if (!is_int($count) || $count < 0) {
            throw new RuntimeException('PRODUCTION_ROWCOUNT_NOT_INTEGER');
        }
        $counts[$table] = $count;
    }
    $connection->commit();
    $countsPath = dirname($destination) . '/source-counts.json';
    $handle = @fopen($countsPath, 'x'); // exclusive private scratch create
    if ($handle === false) {
        throw new RuntimeException('ROWCOUNT_WITNESS_EXISTS');
    }
    $payload = json_encode($counts, JSON_THROW_ON_ERROR);
    try {
        if (fwrite($handle, $payload . "\n") !== strlen($payload) + 1 || !fflush($handle)) {
            throw new RuntimeException('ROWCOUNT_WITNESS_WRITE_FAILED');
        }
    } finally {
        fclose($handle);
    }
    echo "PRODUCTION_DATABASE_DUMP=PASS\n";
    echo "PRODUCTION_CRITICAL_ROWCOUNTS=RECORDED_PRIVATE_ONLY\n";
} catch (Throwable $error) {
    fwrite(STDERR, "PRODUCTION_DATABASE_DUMP=FAIL\n");
    exit(2);
}
PHP
chown root:kmjprod "$scratch/dump.php"
chmod 0640 "$scratch/dump.php"
status LOCAL_BACKUP STARTED
runuser -u kmjprod -- php8.4 "$scratch/dump.php" "$OLD/apps/platform" "$scratch/restore/database.dump" || fail REAL_DATABASE_DUMP_FAILED
[[ -f "$scratch/restore/database.dump" && ! -L "$scratch/restore/database.dump" ]] || fail DUMP_NOT_REGULAR
[[ "$(stat -c %U "$scratch/restore/database.dump")" == kmjprod ]] || fail DUMP_OWNER
[[ -s "$scratch/restore/database.dump" ]] || fail DUMP_EMPTY
install -o root -g root -m 0600 "$scratch/restore/database.dump" "$scratch/database.dump"
"$pgdir/pg_restore" --list "$scratch/database.dump" >/dev/null || fail DUMP_UNREADABLE
tar -czf "$scratch/storage.tar.gz" -C "$OLD/apps/platform" storage/app .env || fail STORAGE_BACKUP
[[ -s "$scratch/storage.tar.gz" ]] || fail STORAGE_EMPTY
# Full member+byte read of the actual archive; tar -tzf validates headers,
# not the customer payload/type policy. This still is NOT independent restore.
python3 - "$scratch/storage.tar.gz" <<'STORAGE_ARCHIVE_VERIFY'
import hashlib
import sys
import tarfile

MAX_MEMBERS = 100000
MAX_BYTES = 256 * 1024 * 1024 * 1024

def validated(path):
    members = set()
    directories = set()
    bytes_read = 0
    files = 0
    with tarfile.open(path, "r:gz") as archive:
        for member in archive:
            name = member.name.rstrip("/")
            if (not name or name.startswith("/") or "\\" in name or
                any(ord(ch) < 32 or ord(ch) == 127 for ch in name) or
                name in members or len(members) >= MAX_MEMBERS or
                member.size < 0 or member.sparse is not None or
                not (member.isdir() or member.isfile())):
                return False
            parts = name.split("/")
            if (name != ".env" and
                (len(parts) < 2 or parts[:2] != ["storage", "app"] or
                 any(part in ("", ".", "..") for part in parts))):
                return False
            if name == ".env" and not member.isfile():
                return False
            if name == "storage/app" and not member.isdir():
                return False
            members.add(name)
            if member.isdir():
                directories.add(name)
                continue
            payload = archive.extractfile(member)
            if payload is None:
                return False
            read = 0
            digest = hashlib.sha256()
            with payload:
                for block in iter(lambda: payload.read(1024 * 1024), b""):
                    read += len(block)
                    bytes_read += len(block)
                    if read > member.size or bytes_read > MAX_BYTES:
                        return False
                    digest.update(block)
            if read != member.size:
                return False
            files += 1
    # Every published snapshot must carry the real storage/app directory
    # and a regular private application .env (content never printed).
    return "storage/app" in directories and ".env" in members and files >= 1

try:
    safe = validated(sys.argv[1])
except (OSError, ValueError, tarfile.TarError, EOFError):
    safe = False
if not safe:
    print("LOCAL_STORAGE_ARCHIVE=BLOCKED", file=sys.stderr)
    sys.exit(2)
print("LOCAL_STORAGE_ARCHIVE=BYTE_READ_PASS_RESTORE_NOT_VERIFIED")
STORAGE_ARCHIVE_VERIFY

# Restore the validated inner upload archive into a fresh PRIVATE scratch tree,
# re-hash every extracted regular file, and require exact path/type parity.
# No production path is written; offsite + independent host remain UNVERIFIED.
python3 - "$scratch/storage.tar.gz" <<'STORAGE_SCRATCH_RESTORE_VERIFY'
import hashlib
import os
from pathlib import Path
import shutil
import stat
import sys
import tarfile
import tempfile

MAX_MEMBERS = 100000
MAX_BYTES = 256 * 1024 * 1024 * 1024
MIN_FREE_RESERVE = 4 * 1024 * 1024 * 1024

def proof(archive_path):
    expected_files = {}
    expected_dirs = set()
    source_members = set()
    total = 0
    with tempfile.TemporaryDirectory(prefix="kmj-storage-scratch-", dir=str(archive_path.parent)) as temp:
        root = Path(temp)
        free_bytes = shutil.disk_usage(root).free
        if free_bytes <= MIN_FREE_RESERVE:
            return False, 0
        usable_bytes = min(MAX_BYTES, free_bytes - MIN_FREE_RESERVE)
        with tarfile.open(archive_path, "r:gz") as archive:
            for member in archive:
                name = member.name.rstrip("/")
                if (not name or name.startswith("/") or "\\" in name or
                    any(ord(ch) < 32 or ord(ch) == 127 for ch in name) or
                    name in source_members or len(source_members) >= MAX_MEMBERS or
                    member.size < 0 or member.sparse is not None or
                    not (member.isdir() or member.isfile())):
                    return False, 0
                parts = name.split("/")
                if (name != ".env" and
                    (len(parts) < 2 or parts[:2] != ["storage", "app"] or
                     any(part in ("", ".", "..") for part in parts))):
                    return False, 0
                if (name == ".env" and not member.isfile()) or (
                    name == "storage/app" and not member.isdir()
                ):
                    return False, 0
                source_members.add(name)
                for n in range(1, len(parts)):
                    expected_dirs.add("/".join(parts[:n]))
                target = root.joinpath(*parts)
                if member.isdir():
                    expected_dirs.add(name)
                    target.mkdir(mode=0o700, parents=True, exist_ok=True)
                    continue
                target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
                # Check declared uncompressed size BEFORE writing. Highly
                # compressible uploads must never exhaust the Elite filesystem.
                if total + member.size > usable_bytes:
                    return False, 0
                source = archive.extractfile(member)
                if source is None:
                    return False, 0
                fd = os.open(target, os.O_WRONLY | os.O_CREAT | os.O_EXCL |
                             os.O_NOFOLLOW | os.O_CLOEXEC, 0o600)
                digest = hashlib.sha256()
                count = 0
                with source, os.fdopen(fd, "wb") as output:
                    for block in iter(lambda: source.read(1024 * 1024), b""):
                        count += len(block)
                        total += len(block)
                        if count > member.size or total > usable_bytes:
                            return False, 0
                        output.write(block)
                        digest.update(block)
                    output.flush()
                    os.fsync(output.fileno())
                if count != member.size:
                    return False, 0
                expected_files[name] = (member.size, digest.hexdigest())
        if ("storage/app" not in expected_dirs or ".env" not in expected_files or
            set(expected_files).intersection(expected_dirs)):
            return False, 0
        actual_files = {}
        actual_dirs = set()
        for parent, dirs, files in os.walk(root, followlinks=False):
            parent_path = Path(parent)
            for dirname in dirs:
                item = parent_path / dirname
                if not stat.S_ISDIR(item.lstat().st_mode):
                    return False, 0
                actual_dirs.add(item.relative_to(root).as_posix())
            for filename in files:
                item = parent_path / filename
                info = item.lstat()
                if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1:
                    return False, 0
                digest = hashlib.sha256()
                with item.open("rb") as stream:
                    for block in iter(lambda: stream.read(1024 * 1024), b""):
                        digest.update(block)
                actual_files[item.relative_to(root).as_posix()] = (
                    info.st_size, digest.hexdigest()
                )
        return expected_files == actual_files and expected_dirs == actual_dirs, len(actual_files)

try:
    verified, count = proof(Path(sys.argv[1]))
except Exception:
    verified, count = False, 0
if not verified:
    print("LOCAL_STORAGE_SCRATCH_RESTORE=BLOCKED", file=sys.stderr)
    sys.exit(2)
print("LOCAL_STORAGE_SCRATCH_RESTORE=PASS_PRIVATE_ONLY")
print(f"LOCAL_STORAGE_SCRATCH_FILES_VERIFIED={count}")
STORAGE_SCRATCH_RESTORE_VERIFY


(
  cd "$scratch"
  printf 'current_release=%s\napproved_sha=%s\nbackup_kind=local_unencrypted_root_only\n' "$OLD_NAME" "$TARGET_SHA" >metadata.txt
  sha256sum database.dump storage.tar.gz metadata.txt > SHA256SUMS
  tar -czf bundle.tar.gz database.dump storage.tar.gz metadata.txt SHA256SUMS
  sha256sum -c SHA256SUMS >/dev/null
)
tar -tzf "$scratch/bundle.tar.gz" >/dev/null || fail ARCHIVE_UNREADABLE
status LOCAL_BACKUP_INTEGRITY PASS

# Actual restore into separately initialized local PostgreSQL cluster.
# Never connects to the production socket, network or database.
runuser -u kmjprod -- "$pgdir/initdb" -D "$scratch/restore/pgdata" \
  -U kmj_restore_drill --auth-local=trust --auth-host=reject \
  --no-instructions >"$scratch/initdb.log" 2>&1 || fail DISPOSABLE_INITDB
install -d -o kmjprod -g kmjprod -m 0700 "$scratch/restore/socket"
runuser -u kmjprod -- "$pgdir/pg_ctl" -D "$scratch/restore/pgdata" \
  -l "$scratch/restore/pg-server.log" \
  -o "-c listen_addresses='' -c unix_socket_directories='$scratch/restore/socket' -c unix_socket_permissions=0700 -c port=55479" \
  -w start >/dev/null 2>&1 || fail DISPOSABLE_PG_START
started=1
[[ -S "$scratch/restore/socket/.s.PGSQL.55479" ]] || fail PRIVATE_SOCKET_ABSENT
runuser -u kmjprod -- "$pgdir/createdb" \
  -h "$scratch/restore/socket" -p 55479 -U kmj_restore_drill kmj_recovered >/dev/null 2>&1 || fail RESTORE_CREATE_DB
runuser -u kmjprod -- "$pgdir/pg_restore" --exit-on-error --no-owner --no-acl \
  -h "$scratch/restore/socket" -p 55479 -U kmj_restore_drill -d kmj_recovered \
  "$scratch/restore/database.dump" >"$scratch/restore.log" 2>&1 || fail DATABASE_RESTORE_FAILED
schema="$(runuser -u kmjprod -- "$pgdir/psql" -X -A -t \
  -h "$scratch/restore/socket" -p 55479 -U kmj_restore_drill -d kmj_recovered \
  -v ON_ERROR_STOP=1 -c \
  "select (to_regclass('public.users') is not null and to_regclass('public.organizations') is not null and to_regclass('public.entitlements') is not null)::int" \
  2>/dev/null)" || fail SCHEMA_QUERY_FAILED
[[ "$schema" == 1 ]] || fail RECOVERED_SCHEMA_INCOMPLETE
# Read-only restored counts on the new private local socket (never production).
# The source counts were taken AFTER pg_dump, so concurrent live writes can
# cause an intentional BLOCKED rather than fabricated row-data equivalence.
restored_counts="$(runuser -u kmjprod -- "$pgdir/psql" -X -A -t -F ',' \
  -h "$scratch/restore/socket" -p 55479 -U kmj_restore_drill -d kmj_recovered \
  -v ON_ERROR_STOP=1 -c \
  "select (select count(*) from public.users), (select count(*) from public.organizations), (select count(*) from public.entitlements)" \
  2>/dev/null)" || fail RECOVERED_ROWCOUNT_QUERY_FAILED
python3 - "$scratch/restore/source-counts.json" "$restored_counts" <<'ROWCOUNT_VERIFY'
import json
import re
import sys

EXPECTED = ("users", "organizations", "entitlements")

def unique_pairs(pairs):
    out = {}
    for key, value in pairs:
        if key in out:
            raise ValueError("duplicate key")
        out[key] = value
    return out

def compare(source, recovered):
    if len(source) > 512 or not re.fullmatch(r"[0-9]+,[0-9]+,[0-9]+", recovered):
        return False
    record = json.loads(source, object_pairs_hook=unique_pairs)
    if type(record) is not dict or set(record) != set(EXPECTED):
        return False
    if any(type(record[name]) is not int or
           not 0 <= record[name] <= 9223372036854775807 for name in EXPECTED):
        return False
    values = tuple(int(n) for n in recovered.split(","))
    return values == tuple(record[name] for name in EXPECTED)

try:
    with open(sys.argv[1], "r", encoding="utf-8") as stream:
        raw = stream.read(513)
    safe = compare(raw, sys.argv[2])
except (OSError, ValueError, TypeError, UnicodeError, json.JSONDecodeError):
    safe = False
if not safe:
    print("LOCAL_CRITICAL_ROWCOUNT_PARITY=BLOCKED", file=sys.stderr)
    sys.exit(2)
print("LOCAL_CRITICAL_ROWCOUNT_PARITY=PASS_COUNTS_ONLY")
ROWCOUNT_VERIFY
tar -tzf "$scratch/storage.tar.gz" >/dev/null || fail STORAGE_ARCHIVE_UNREADABLE
status LOCAL_DISPOSABLE_POSTGRES_RESTORE PASS
status LOCAL_SCHEMA_VERIFICATION PASS
status OFFSITE_INDEPENDENT_RESTORE NOT_VERIFIED
status ROLLBACK_DRILL NOT_VERIFIED
runuser -u kmjprod -- "$pgdir/pg_ctl" -D "$scratch/restore/pgdata" -m immediate -w stop >/dev/null 2>&1 || fail DISPOSABLE_SHUTDOWN_FAILED
started=0

# Publish evidence only after real successful restore. Never overwrite.
digest="$(sha256sum "$scratch/bundle.tar.gz" | awk '{print $1}')"
python3 - "$scratch/bundle.tar.gz" "$ARCHIVE" "$WITNESS" "$TARGET_SHA" "$OLD_NAME" "$digest" <<'PY'
import json, os, shutil, sys
source, archive, witness, sha, previous, digest = sys.argv[1:]
fd = os.open(archive, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
with os.fdopen(fd, 'wb') as output, open(source, 'rb') as stream:
    shutil.copyfileobj(stream, output, 1024 * 1024)
    output.flush()
    os.fsync(output.fileno())
record = {"approvedSha": sha, "currentRelease": previous, "backupSha256": digest}
fd = os.open(witness, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
with os.fdopen(fd, 'w') as output:
    json.dump(record, output, separators=(',', ':'))
    output.write('\n')
    output.flush()
    os.fsync(output.fileno())
PY
printf '%s  %s\n' "$digest" "$ARCHIVE" | sha256sum -c >/dev/null || fail PUBLISHED_BACKUP_DIGEST
[[ "$(readlink -f "$ROOT/current")" == "$OLD" ]] || fail CURRENT_RELEASE_CHANGED
status LOCAL_BACKUP_WITNESS PASS
status PRODUCTION_SWITCH NOT_ATTEMPTED
status OFFSITE_BACKUP NOT_VERIFIED
status ROLLBACK_VERIFIED NOT_YET
status APPROVAL_UPDATED NO
