#!/usr/bin/env python3
"""Exact staging-only route correction for an already sealed and active candidate."""
import fcntl
import hashlib
import http.client
import json
import os
from pathlib import Path
import re
import socket
import ssl
import stat
import subprocess
import sys
import tempfile
import time

OLD = '9f058af6e697b5958859632ed64cff131888c53c'
NEW = '54eb663e241ebf209dd354015be7720c8b5b5d39'
PREV = '3b0736e621a483ae1d1627bc0ed2357246e3cfdb'
HOST = 'staging.kmjtechno.com'
LIVE = 'platform-' + PREV[:12]
STAGE = Path('/home/kmjstage/htdocs') / HOST
BASE = Path('/home/kmjstage/releases')
APP = BASE / NEW / 'apps/platform'
LAST = BASE / PREV / 'apps/platform'
PROD = Path('/home/kmjprod/current')
VHOST = Path('/etc/nginx/sites-available') / (HOST + '.conf')
LINK = Path('/etc/nginx/sites-enabled') / VHOST.name
ORIGINAL = 'de3fe78c1783348768eaf8579cc88c8b2602fc8360e756bbbb43f13dbb58e7be'
RUNNER = Path('/usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh')
RUNNER_PIN = '27f4c1734b15f886f761f60e37b6db9ddc5922737159a1c6089ad081b3b96477'
APPROVAL = Path('/etc/kmj-codebridge/main-platform-staging-approval.json')
SEAL = APPROVAL.parent / ('main-platform-staging-seal-' + NEW + '.sha256')
SYSTEM = Path('/etc/systemd/system')
NGINX = '/usr/sbin/nginx'
CTL = '/usr/bin/systemctl'
ENV = {'PATH':'/usr/sbin:/usr/bin:/sbin:/bin', 'HOME':'/nonexistent','LANG':'C.UTF-8',
       'GIT_CONFIG_NOSYSTEM':'1', 'GIT_CONFIG_GLOBAL':'/dev/null', 'GIT_TERMINAL_PROMPT':'0',
       'GIT_OPTIONAL_LOCKS':'0'}
LOCKS = ('/run/lock/kmj-main-platform-production-release.lock','/run/kmj-main-platform-staging/deploy.lock')
OLD_NAME = 'kmj-stage-' + OLD[:8] + '-fpm'
NAME = 'kmj-stage-' + NEW[:8] + '-fpm'
SOCK = Path('/run') / NAME / 'fpm.sock'


class Block(Exception):
    pass


def need(value, reason):
    if not value:
        raise Block(reason)


def emit(label):
    print(label, flush=True)


def digest(data):
    return hashlib.sha256(data).hexdigest()


def run(args, reason, timeout=30):
    try:
        p = subprocess.run(args, cwd='/', env=ENV, timeout=timeout, capture_output=True,
                           stdin=subprocess.DEVNULL, check=False)
    except (OSError, subprocess.SubprocessError):
        raise Block(reason) from None
    need(p.returncode == 0, reason)
    return p.stdout


def directory(path):
    for parent in (*reversed(path.parents), path):
        info = parent.lstat()
        need(stat.S_ISDIR(info.st_mode) and info.st_uid == 0 and not info.st_mode & 0o022,
             'DIRECTORY_' + parent.name)


def read(path, pin=None, limit=262144):
    directory(path.parent)
    fd = os.open(path, os.O_NOFOLLOW | os.O_NONBLOCK | os.O_RDONLY)
    with os.fdopen(fd, 'rb') as f:
        s = os.fstat(fd)
        need(stat.S_ISREG(s.st_mode) and s.st_uid == 0 and not s.st_mode & 0o022
             and s.st_nlink == 1 and 0 < s.st_size <= limit, 'METADATA_' + path.name)
        data = f.read(limit + 1)
        need(len(data) == s.st_size and s.st_ctime_ns == os.fstat(fd).st_ctime_ns
             and path.lstat().st_ino == s.st_ino, 'READ_DRIFT')
        need(not pin or digest(data) == pin, 'PIN_' + path.name)
        return data


def locks():
    directory(Path('/run'))
    base = Path(LOCKS[1]).parent
    if not base.exists():
        base.mkdir(mode=0o700)
    directory(base)
    lockdir = Path(LOCKS[0]).parent.lstat()
    need(stat.S_ISDIR(lockdir.st_mode) and not lockdir.st_uid and
         (not lockdir.st_mode & 0o022 or lockdir.st_mode & stat.S_ISVTX), 'LOCK_PARENT')
    for path in LOCKS:
        flags = os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK
        if path == LOCKS[1] and not os.path.lexists(path):
            flags |= os.O_CREAT | os.O_EXCL
        fd = os.open(path, flags, 0o600)
        st = os.fstat(fd)
        need(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and st.st_nlink == 1 and
             stat.S_IMODE(st.st_mode) == 0o600, 'LOCK_UNTRUSTED')
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        need(os.path.samestat(os.lstat(path), st), 'LOCK_DRIFT')
        # Retain both open descriptions until this single-purpose process exits.


def scope():
    need(STAGE.is_symlink() and STAGE.resolve(strict=True) == APP, 'STAGE_POINTER')
    need(PROD.is_symlink() and PROD.resolve(strict=True) == PROD.parent / 'releases' / LIVE, 'LIVE_POINTER')
    need(LINK.is_symlink() and LINK.resolve(strict=True) == VHOST, 'VHOST_LINK')
    need((APP / 'storage/app').samefile(LAST / 'storage/app') and
         not (APP / 'storage/app').samefile(PROD / 'apps/platform/storage/app'), 'UPLOAD_BIND')
    a = json.loads(read(APPROVAL))
    need(a['approvedSha'] == NEW and a['expectedCurrentSha'] == PREV and
         a['expectedProductionRelease'] == LIVE and a['runnerSha256'] == RUNNER_PIN and
         all(a[k] is True for k in ['backupVerified','rollbackVerified','storageVerified',
                                    'zeroAdditionalCostVerified']), 'STAGING_APPROVAL')
    return digest(read(APPROVAL)), digest(read(SEAL))


def seal():
    # Use only the pinned digest routine from the existing runner, never its switch logic.
    code = re.search(rb"<<'DIGEST_PY'\n(.*?)\nDIGEST_PY\n", read(RUNNER, RUNNER_PIN), re.S)
    need(code, 'RUNNER_FORMAT')
    expected = read(SEAL).strip()
    need(re.fullmatch(rb'[0-9a-f]{64}', expected), 'SEAL_FORMAT')
    result = run(['/usr/bin/python3','-I','-B','-c',code[1].decode(),str(APP)], 'SEAL_RUN', 300)
    need(result.strip() == b'OK ' + expected, 'STAGING_SEAL')
    env = read(APP / '.env').splitlines()
    need(b'APP_ENV=staging' in env and b'APP_URL=https://staging.kmjtechno.com' in env and
         not os.path.lexists(APP / 'bootstrap/cache/config.php'), 'STAGE_ENV')
    git = ['/usr/bin/git','-c','core.hooksPath=/dev/null','-c','core.fsmonitor=false',
           '-c','safe.directory=' + str(BASE / NEW),'-C',str(BASE / NEW)]
    need(run(git + ['rev-parse','HEAD'], 'LOCAL_GIT').strip() == NEW.encode(), 'HEAD_DRIFT')
    emit('SEALED_STAGING_AND_HEAD=PASS')


def patch_vhost(original):
    need(digest(original) == ORIGINAL, 'VHOST_BASELINE')
    old_app = str(BASE / OLD / 'apps/platform')
    text = original.decode('utf-8')
    for key, value in [('root', old_app + '/public'),
                       ('alias', old_app + '/storage/app/public/'),
                       ('fastcgi_param SCRIPT_FILENAME', old_app + '/public/index.php'),
                       ('fastcgi_pass', 'unix:/run/' + OLD_NAME + '/fpm.sock')]:
        source = key + ' ' + value + ';'
        need(text.count(source) == 1, 'VHOST_DIRECTIVES')
        replacement = source.replace(old_app, str(APP)).replace(OLD_NAME, NAME)
        text = text.replace(source, replacement)
    need(OLD[:8] not in text and text.count(NEW) == 3 and text.count(NAME) == 1, 'VHOST_RESIDUE')
    return text.encode()


def publish(path, data, mode, previous=None):
    directory(path.parent)
    fd, name = tempfile.mkstemp(prefix='.kmj-routing-', dir=path.parent)
    try:
        with os.fdopen(fd, 'wb') as handle:
            handle.write(data)
            os.fchmod(handle.fileno(), mode)
            os.fsync(handle.fileno())
        if previous is None:
            os.link(name, path)
        else:
            need(read(path) == previous, 'VHOST_COMPARE_FAILED')
            os.replace(name, path)
        if os.path.lexists(name):
            os.unlink(name)
        folder = os.open(path.parent, os.O_DIRECTORY)
        try:
            os.fsync(folder)
        finally:
            os.close(folder)
    finally:
        if os.path.lexists(name):
            os.unlink(name)


class LocalTLS(http.client.HTTPSConnection):
    def connect(self):
        with socket.create_connection(('127.0.0.1', 443), timeout=self.timeout) as raw:
            self.sock = self._context.wrap_socket(raw, server_hostname=HOST)


def probe(route, local):
    conn = (LocalTLS if local else http.client.HTTPSConnection)(HOST, timeout=7, context=ssl.create_default_context())
    try:
        conn.request('GET', route, headers={'Accept':'text/html', 'Cache-Control':'no-cache'})
        r = conn.getresponse()
        fields = [v.strip() for k, v in r.getheaders() if k.lower() == 'x-kmj-deploy-sha']
        body = r.read(262145) if route == '/contact-sales' else b''
        return r.status, fields, body
    finally:
        conn.close()


def verify_web(local):
    side = 'ORIGIN' if local else 'PUBLIC'
    for path in ('/contact-sales','/','/products','/login'):
        code, fields, body = probe(path, local)
        emit(f'{side} {path} HTTP={code} SHA=' + ('MATCH' if fields == [NEW] else 'UNVERIFIED'))
        need(code == 200 and fields == [NEW], side + '_HTTP_' + path)
        if path == '/contact-sales':
            form = re.search(rb'<form\s+method="post"\s+action="(?:https://staging\.kmjtechno\.com)?/contact-sales"[^>]*>(.*?)</form>', body, re.S)
            need(form and len(body) <= 262144 and all(b'name="' + key + b'"' in form[1]
                 for key in (b'_token',b'reference',b'product',b'email',b'details',b'consent')), side + '_FORM')
            emit(side + '_SALES_FORM=PASS_NO_SUBMISSION')


def nginx_snapshot():
    result = run([NGINX,'-T'], 'NGINX_CONFIG')
    header = b'# configuration file ' + os.fsencode(LINK) + b':\n'
    need(result.count(header) == 1, 'NGINX_STAGING_LAYOUT')
    return result


def check_production():
    # Read-only health over the production listener. Never send credentials or follow a redirect.
    con = http.client.HTTPSConnection('kmjtechno.com', timeout=8, context=ssl.create_default_context())
    try:
        con.request('GET','/', headers={'Cache-Control':'no-cache'})
        r = con.getresponse()
        need(r.status == 200, 'PRODUCTION_HEALTH')
        return r.status, tuple(v for k,v in r.getheaders() if k.lower() == 'x-kmj-deploy-sha')
    finally:
        con.close()


def reload_and_wait(expected):
    run([NGINX,'-t'], 'NGINX_TEST')
    run([CTL,'reload','nginx.service'], 'NGINX_RELOAD')
    for i in range(10):
        time.sleep(0.5)
        try:
            code, fields, _ = probe('/', True)
            if code == 200 and fields == [expected]:
                return
        except (OSError, http.client.HTTPException):
            pass
    raise Block('ORIGIN_AFTER_RELOAD')


def swap(original, proposed, protected, production, before, backup):
    mode = stat.S_IMODE(VHOST.stat().st_mode)
    need(mode in (0o600,0o640,0o644), 'VHOST_MODE')
    publish(backup / VHOST.name, original, 0o600)
    need(scope() == protected and check_production() == production and nginx_snapshot() == before,
         'PRE_SWITCH_DRIFT')
    reload_started = False
    try:
        publish(VHOST, proposed, mode, previous=original)
        need(nginx_snapshot() == before.replace(original, proposed, 1) and before.count(original) == 1,
             'OTHER_CONFIG_DRIFT')
        need(scope() == protected, 'PROTECTED_DRIFT')
        reload_started = True
        reload_and_wait(NEW)
        verify_web(True)
        verify_web(False)
        need(check_production() == production and scope() == protected, 'POST_SWITCH_DRIFT')
        need(read(VHOST) == proposed, 'POST_VHOST_DRIFT')
    except BaseException:
        if read(VHOST) == proposed:
            publish(VHOST, original, mode, previous=proposed)
            need(nginx_snapshot() == before, 'ROLLBACK_OTHER_CONFIG_DRIFT')
            if reload_started:
                reload_and_wait(OLD)
            emit('STAGING_VHOST_ROLLBACK=VERIFIED')
        else:
            need(read(VHOST) == original, 'UNEXPECTED_VHOST_REVIEW')
        raise
    emit('STAGING_ROUTE=VERIFIED PRODUCTION_POINTER_AND_HEALTH=UNCHANGED')


POOL_PIN = 'fd5ec48ca3a32cd822b11aff078974e40b2bf8fc13c4bb11e3580cf727812f7f'
SERVICE_PIN = 'a56beabda01d02e2b33b7fa68430ba9468989db29f8bd8b31989f3e84079fea1'
DROPIN_PIN = '26fffa46bf2bcd059de0507875817d9592d8da9c835d6d0f10cba988753e62e0'
SERVICE = NAME + '.service'
POOL = Path('/etc') / NAME / 'php-fpm.conf'
STORAGE = APP / 'storage/app'
MOUNT = str(STORAGE).lstrip('/').replace('/', '-') + '.mount'
REFRESH_SHA = '70d83c8fd45dd0345ca8e325d15f4fbe131f61f5f26a8bb3ecef90597157dc36'
REFRESH_SOURCE = ('https://raw.githubusercontent.com/kmjtechno/kmj-codebridge/'
                  '09e1505df01e4c09107832be8918dd6e76318bba/scripts/production/elite_public_receipt_refresh.py')
RECEIPTS = Path('/var/lib/kmj-release-receipts')


def rebase(raw):
    text = raw.decode().replace(OLD, NEW).replace(OLD_NAME, NAME)
    text = text.replace('[kmjstage-e1f9287d]', '[kmjstage-' + NEW[:8] + ']')
    text = text.replace('Description=KMJ exact bfb920ec ', 'Description=KMJ exact ' + NEW[:8] + ' ')
    need(OLD[:8] not in text and NEW in text, 'FPM_PATH_DRIFT')
    return text.encode()


def planned_files():
    directory(SYSTEM)
    old = OLD_NAME + '.service'
    unit = rebase(read(SYSTEM / old, SERVICE_PIN))
    storage = rebase(read(SYSTEM / (old + '.d') / '95-kmj-storage.conf', DROPIN_PIN))
    pool = rebase(read(Path('/etc') / OLD_NAME / 'php-fpm.conf', POOL_PIN))
    need(b'InaccessiblePaths=-/home/kmjprod' in unit and b'NoNewPrivileges=yes' in unit and
         ('--fpm-config ' + str(POOL)).encode() in unit and
         ('RequiresMountsFor=' + str(STORAGE)).encode() in storage, 'FPM_ISOLATION')
    for line in ('user = kmjstage', 'group = kmjstage', 'listen = ' + str(SOCK),
                 'chdir = ' + str(APP), 'listen.mode = 0660'):
        need(line.encode() in pool.splitlines(), 'FPM_POOL')
    # Persist the already-mounted source inode, never the unrelated old vhost's storage.
    source = (LAST / 'storage/app').resolve(strict=True)
    shared = Path('/home/kmjstage/shared/storage-app-persistent')
    if shared.is_dir() and shared.resolve(strict=True) == shared and shared.samefile(STORAGE):
        source = shared
    need(source in (LAST / 'storage/app', shared) and source.samefile(STORAGE) and
         STORAGE.resolve(strict=True) == STORAGE, 'MOUNT_SOURCE')
    directory(source.parent)
    directory(STORAGE.parent)
    need(run(['/usr/bin/findmnt','-n','-o','TARGET','--mountpoint',str(STORAGE)],
             'BIND_REQUIRED').decode().strip() == str(STORAGE), 'BIND_POINT')
    mount = (f'[Unit]\nDescription=KMJ stage {NEW[:12]} existing uploads bind\n'
             f'Before={SERVICE}\nRequiresMountsFor={source}\n\n'
             f'[Mount]\nWhat={source}\nWhere={STORAGE}\nType=none\nOptions=bind\n'
             '[Install]\nWantedBy=local-fs.target\n').encode()
    return {POOL:pool, SYSTEM / SERVICE:unit, SYSTEM / (SERVICE+'.d') / '95-kmj-storage.conf':storage,
            SYSTEM / MOUNT:mount}


def verify_files(files):
    for path, payload in files.items():
        need(read(path) == payload, 'STAGE_CONFIG_DRIFT')
    need(set(POOL.parent.iterdir()) == {POOL} and
         set((SYSTEM / (SERVICE+'.d')).iterdir()) == {SYSTEM / (SERVICE+'.d') / '95-kmj-storage.conf'},
         'STAGE_LAYOUT')
    for name in (SERVICE, MOUNT):
        for key, expected in [('FragmentPath',str(SYSTEM / name)),
                              ('DropInPaths',str(SYSTEM / (SERVICE+'.d') / '95-kmj-storage.conf')
                               if name == SERVICE else '')]:
            actual = run([CTL,'show',name,'-p',key,'--value'], 'SYSTEMD_' + key).decode().strip()
            need(actual == expected, name + '_' + key)


def prepare_pool(files):
    exist = [os.path.lexists(p) for p in files]
    if any(exist):
        need(all(exist) and all(read(p) == raw for p,raw in files.items()), 'EXISTING_FPM_REVIEW')
    else:
        need(not os.path.lexists(POOL.parent) and not os.path.lexists(SYSTEM / (SERVICE+'.d'))
             and not os.path.lexists(SOCK.parent), 'POOL_ALREADY_PRESENT')
        for d in (POOL.parent,SYSTEM / (SERVICE+'.d')):
            d.mkdir(mode=0o755)
        for p,raw in files.items():
            publish(p, raw, 0o600 if p == POOL else 0o644)
    run(['/usr/sbin/php-fpm8.4','-t','--fpm-config',str(POOL)], 'FPM_SYNTAX')
    run([CTL,'daemon-reload'], 'DAEMON_RELOAD',60)
    verify_files(files)
    run([CTL,'is-active','--quiet',MOUNT], 'BIND_INACTIVE')
    run([CTL,'start',SERVICE], 'NEW_STAGE_FPM',60)
    for _ in range(60):
        if SOCK.is_socket() and not SOCK.is_symlink():
            break
        time.sleep(.1)
    run([CTL,'is-active','--quiet',SERVICE], 'FPM_NOT_ACTIVE')
    need(SOCK.is_socket() and not SOCK.is_symlink() and stat.S_IMODE(SOCK.stat().st_mode)==0o660,
         'STAGING_SOCKET')
    run(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-w',str(SOCK)], 'WEB_SOCKET_ACCESS')
    run(['/usr/sbin/runuser','-u','www-data','--','/usr/bin/test','-r',str(APP/'public/build/manifest.json')],
        'WEB_ASSETS')
    run([CTL,'--no-reload','enable',MOUNT,SERVICE], 'BOOT_ENABLE')
    for name in (MOUNT, SERVICE):
        run([CTL,'is-enabled','--quiet',name], 'BOOT_VERIFY')
    emit('DEDICATED_STAGE_FPM=PASS EXISTING_BIND=PASS BOOT_UNITS=ENABLED')


def candidate_receipts(protected):
    # One-shot owner run. Do not replace the signed Supervisor helper, change any
    # release manifest, or run the recovery service. Use the same restricted sandbox.
    directory(RECEIPTS)
    need(RECEIPTS.stat().st_mode & 0o077 == 0, 'RECEIPT_DIR')
    old = Path('/opt/kmj-main-platform-public-receipt-refresh/elite_public_receipt_refresh.py')
    installed = digest(read(old))
    need(installed in ('000e589773068f03e44d6a344d5d64bba9ab831af0b568f46e77395131600e6e',
                       REFRESH_SHA), 'UNKNOWN_RECEIPT_HELPER')
    raw = run(['/usr/bin/curl','--disable','--proto','=https','--silent','--fail','--max-time','35',
               '--max-filesize','32768',REFRESH_SOURCE], 'RECEIPT_DOWNLOAD', 40)
    need(digest(raw) == REFRESH_SHA, 'RECEIPT_SOURCE')
    need(scope() == protected, 'RECEIPT_POINTER_DRIFT')
    started = int(time.time())
    with tempfile.TemporaryDirectory(prefix='kmj-sales-qa-',dir='/run') as tmp:
        helper = Path(tmp) / 'public_qa.py'
        publish(helper,raw,0o600)
        opts = ['User=root','Group=root','WorkingDirectory=/','NoNewPrivileges=yes',
                'ProtectSystem=strict','ProtectHome=read-only','PrivateTmp=yes','PrivateDevices=yes',
                'ProtectKernelTunables=yes','ProtectKernelModules=yes','ProtectControlGroups=yes',
                'RestrictSUIDSGID=yes','LockPersonality=yes','CapabilityBoundingSet=','AmbientCapabilities=',
                'RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6','ReadWritePaths=' + str(RECEIPTS),
                'InaccessiblePaths=-/etc/kmj-codebridge -/var/backups','RuntimeMaxSec=150',
                'MemoryMax=134217728','TasksMax=16','UMask=0077']
        result = run(['/usr/bin/systemd-run','--quiet','--pipe','--wait','--collect',
                      '--unit=kmj-sales-https-' + NEW[:12],
                      *['--property='+p for p in opts],'/usr/bin/python3','-I','-B',str(helper)],
                     'PUBLIC_RECEIPT_SERVICE',165)
        need(b'KMJ_PUBLIC_RECEIPT_REFRESH=PASS' in result.splitlines(), 'RECEIPT_UNVERIFIED')
    need(scope() == protected, 'POST_RECEIPT_DRIFT')
    for kind in ('staging-origin','public-qa'):
        path = RECEIPTS / (kind + '-' + NEW[:12] + '.json')
        r = json.loads(read(path, limit=4096))
        need(not path.stat().st_mode & 0o077 and r['kind']==kind and r['host']=='kmj-elite'
             and r['approvedSha']==NEW and r['expectedCurrentRelease']==LIVE
             and r['result']=='pass' and r['schema']=='kmj.release.evidence-receipt.v1'
             and started <= r['capturedAt'] <= int(time.time()) and re.fullmatch('[0-9a-f]{64}',r['artifactSha256']),
             'PROTECTED_RECEIPT')
        emit(kind + '=FRESH_PASS CANDIDATE=' + NEW[:12])


def main():
    need(sys.argv[1:] in (['--repair-staging'], ['--receipts-only']), 'ARGUMENTS')
    need(os.geteuid() == 0 and socket.gethostname().split('.')[0].lower() == 'kmj-elite', 'HOST')
    os.umask(0o077)
    locks()
    protected = scope()
    seal()
    production = check_production()
    files = planned_files()
    original = read(VHOST)
    if sys.argv[1] == '--repair-staging' and digest(original) == ORIGINAL:
        proposed = patch_vhost(original)
        before = nginx_snapshot()
        need(before.count(original) == 1, 'BASELINE_DUMP')
        need(probe('/',True)[:2] == (200,[OLD]), 'ORIGIN_BASELINE')
        run([CTL, 'is-active','--quiet',OLD_NAME+'.service'],'OLD_FPM')
        directory(Path('/root'))
        backup = Path(tempfile.mkdtemp(prefix='kmj-sales-routing-', dir='/root'))
        emit('STAGING_ROLLBACK_DIRECTORY=' + str(backup))
        prepare_pool(files)
        swap(original,proposed,protected,production,before,backup)
    else:
        prior = original.replace(str(APP).encode(), str(BASE / OLD / 'apps/platform').encode())
        prior = prior.replace(NAME.encode(), OLD_NAME.encode())
        need(patch_vhost(prior) == original, 'UNKNOWN_VHOST')
        verify_files(files)
        run([CTL,'is-active','--quiet',SERVICE], 'FPM_NOT_ACTIVE')
        verify_web(True)
        verify_web(False)
        emit('STAGING_ROUTE=ALREADY_VERIFIED NO_RELOAD')
    emit('PUBLIC_RECEIPT_REFRESH=STARTING')
    candidate_receipts(protected)
    need(check_production() == production and protected == scope(), 'FINAL_DRIFT')
    emit('STAGING_HTTPS=PASS PRODUCTION=' + LIVE + ' APPROVAL_CHANGE=NONE MIGRATION=NONE REDEPLOY=NONE')


if __name__ == '__main__':
    try:
        main()
    except Block as exc:
        emit('BLOCKED=' + str(exc))
        sys.exit(2)
    except (OSError, RuntimeError, ValueError, KeyError, TypeError, http.client.HTTPException) as exc:
        emit('BLOCKED=' + type(exc).__name__ + '_AT_' + str(__import__('traceback').extract_tb(exc.__traceback__)[-1].lineno))
        sys.exit(2)
