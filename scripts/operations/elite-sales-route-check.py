#!/usr/bin/env python3
"""Read-only Elite staging diagnosis. Fixed paths, anonymous HTTPS GET, no activation."""
import hashlib
import http.client
import os
from pathlib import Path
import re
import socket
import ssl
import stat
import sys

HOST = 'staging.kmjtechno.com'
SHA = '54eb663e241ebf209dd354015be7720c8b5b5d39'
OLD = '3b0736e621a483ae1d1627bc0ed2357246e3cfdb'
SITE = Path('/home/kmjstage/htdocs') / HOST
PROD = Path('/home/kmjprod/current')
APP = Path('/home/kmjstage/releases') / SHA / 'apps/platform'
PRIOR = Path('/home/kmjstage/releases') / OLD / 'apps/platform'
LIVE = Path('/home/kmjprod/releases') / ('platform-' + OLD[:12])
VHOST = Path('/etc/nginx/sites-enabled') / (HOST + '.conf')
ROUTES = ('/', '/products', '/login', '/contact-sales')
PINS = {'elite_release_receipt_readback.py', 'check-staging-readback.py'}


def trusted(path):
    for parent in path.parents:
        s = parent.lstat()
        if not stat.S_ISDIR(s.st_mode) or s.st_uid or s.st_mode & 0o022:
            raise ValueError('parent')
    fd = os.open(path, os.O_RDONLY | os.O_NONBLOCK | os.O_NOFOLLOW | os.O_CLOEXEC)
    with os.fdopen(fd, 'rb') as f:
        s = os.fstat(fd)
        if not stat.S_ISREG(s.st_mode) or s.st_uid or s.st_nlink != 1 or s.st_mode & 0o022 or not 0 < s.st_size <= 262144:
            raise ValueError('metadata')
        data = f.read(262145)
        if len(data) != s.st_size or s.st_ctime_ns != os.fstat(fd).st_ctime_ns:
            raise ValueError('changed')
        return data


def pointers():
    return (SITE.is_symlink() and SITE.resolve(strict=True) == APP and
            PROD.is_symlink() and PROD.resolve(strict=True) == LIVE)


def classify(value, suffix):
    if value == str(SITE) + suffix:
        return 'STAGE_LINK'
    if value == str(APP) + suffix:
        return 'TARGET'
    if value == str(PRIOR) + suffix:
        return 'PREVIOUS'
    if value in ('$realpath_root$fastcgi_script_name', '$realpath_root/index.php'):
        return 'REALPATH_ROOT'
    if value in ('$document_root$fastcgi_script_name', '$document_root/index.php'):
        return 'DOCUMENT_ROOT'
    m = re.fullmatch(r'/var/lib/kmj-main-platform-stage-serving/([0-9a-f]{40})/(?:code/)?public(?:/index.php)?', value)
    if m:
        return 'MIRROR_' + m[1][:12]
    if value.startswith('/home/kmjprod/'):
        return 'PRODUCTION_ALIAS_BLOCK'
    return 'OTHER'


def directives(text):
    # This is the trusted on-disk direct vhost only, never proof of worker state.
    lines = re.sub(r'(?m)#.*$', '', text)
    servers = re.findall(r'(?m)^\s*server_name\s+([^;]+);', lines)
    if not servers or any(v.strip() != HOST for v in servers):
        raise ValueError('vhost scope')
    def unique(key):
        fields = re.findall(r'(?m)^\s*' + key + r'\s+([^;\n]+);', lines)
        return fields[0].strip() if len(fields) == 1 else ''
    root = unique('root')
    script = unique(r'fastcgi_param\s+SCRIPT_FILENAME')
    endpoint = unique('fastcgi_pass')
    match = re.fullmatch(r'unix:(/run/php/kmjstage(?:-[a-zA-Z0-9_-]+)?\.sock)', endpoint)
    return {'NGINX_ROOT': classify(root, '/public'),
            'SCRIPT_FILENAME': classify(script, '/public/index.php'),
            'FPM_SOCKET': Path(match[1]).name if match else 'OTHER_OR_INCLUDED',
            'FRONT_CONTROLLER': 'PRESENT' if re.search(r'(?m)^\s*try_files\s+[^;]*/index\.php(?:\?[^;]*)?\s*;', lines) else 'CHECK_INCLUDES',
            'STATIC_SHA_DIRECTIVE': 'PRESENT' if re.search(r'(?im)^\s*add_header\s+X-KMJ-Deploy-SHA\b', lines) else 'ABSENT',
            'FASTCGI_CACHE': 'CHECK' if re.search(r'(?m)^\s*fastcgi_cache\s+(?!off\s*;)', lines) else 'NO_DIRECT_CACHE'}


def vhost():
    file = VHOST.resolve(strict=True)
    if file not in (VHOST, Path('/etc/nginx/sites-available') / VHOST.name):
        raise ValueError('path')
    info = directives(trusted(file).decode())
    if info['FPM_SOCKET'].endswith('.sock'):
        sock = Path('/run/php') / info['FPM_SOCKET']
        info['FPM_SOCKET_INODE'] = 'PRESENT' if sock.is_socket() and not sock.is_symlink() else 'MISSING'
        pools = []
        for path in Path('/etc/php/8.4/fpm/pool.d').glob('kmjstage*.conf'):
            body = trusted(path).decode()
            if re.search(r'(?m)^\s*listen\s*=\s*' + re.escape(str(sock)) + r'\s*$', body):
                pools.append(body)
        info['FPM_POOL'] = 'CHECK_INCLUDES'
        if len(pools) == 1:
            pool = pools[0]
            info['FPM_POOL'] = 'STAGING_USER' if re.search(r'(?m)^\s*user\s*=\s*kmjstage\s*$', pool) else 'OTHER_USER'
            info['FPM_PATHS'] = ('PREVIOUS' if OLD in pool else 'TARGET' if SHA in pool
                                 else 'MIRROR' if 'kmj-main-platform-stage-serving/' in pool else 'CHECK_RUNTIME')
    return info


def inspect_pins():
    helper = trusted(Path('/opt/kmj-main-platform-public-receipt-refresh/elite_public_receipt_refresh.py')).decode()
    info = {}
    for name in sorted(PINS):
        declared = re.findall(r'["\x27]' + re.escape(name) + r'["\x27]\s*:\s*["\x27]([0-9a-f]+)["\x27]', helper)
        actual = hashlib.sha256(trusted(Path('/opt/kmj-main-platform-receipt-readback') / name)).hexdigest()
        info['PIN_' + name] = 'MATCH' if declared == [actual] else 'MISMATCH_OR_UNKNOWN'
    return info


class Loopback(http.client.HTTPSConnection):
    def connect(self):
        with socket.create_connection(('127.0.0.1', 443), timeout=self.timeout) as raw:
            self.sock = self._context.wrap_socket(raw, server_hostname=HOST)


def response_info(status, headers, body, path):
    values = [v.strip() for k, v in headers if k.lower() == 'x-kmj-deploy-sha']
    if not values:
        identity = 'MISSING'
    elif len(values) != 1 or not re.fullmatch('[0-9a-f]{40}', values[0]):
        identity = 'INVALID_OR_DUPLICATE'
    else:
        identity = 'TARGET' if values[0] == SHA else 'OTHER_' + values[0][:12]
    form = '-'
    if path == '/contact-sales':
        page = re.sub(rb'<!--.*?-->', b'', body, flags=re.S)
        m = re.search(rb'<form\s+method="post"\s+action="(?:https://staging\.kmjtechno\.com)?/contact-sales"[^>]*>(.*?)</form>', page, re.S)
        form = 'YES' if m and len(body) <= 262144 and all(
            b'name="' + k + b'"' in m[1] for k in (b'_token', b'reference', b'product', b'email', b'details', b'consent')) else 'NO'
    return status, identity, form


def probe(local, route):
    connection = (Loopback if local else http.client.HTTPSConnection)(HOST, timeout=6, context=ssl.create_default_context())
    try:
        connection.request('GET', route, headers={'Accept': 'text/html', 'Cache-Control': 'no-cache'})
        r = connection.getresponse()
        body = r.read(262145) if route == '/contact-sales' else b''
        return response_info(r.status, r.getheaders(), body, route)
    except (OSError, http.client.HTTPException, ValueError):
        return 0, 'TLS_OR_TRANSPORT', '-'
    finally:
        connection.close()


def storage():
    folder = APP / 'storage/app'
    return {'STAGING_UPLOADS': 'SAME_INODE' if folder.samefile(PRIOR / 'storage/app') and
            not folder.samefile(LIVE / 'apps/platform/storage/app') else 'DRIFT'}


def main():
    if len(sys.argv) != 1 or os.geteuid() or socket.gethostname().split('.')[0].lower() != 'kmj-elite' or not pointers():
        print('BLOCKED=HOST_OR_POINTER_DRIFT')
        return 2
    print('STAGE=' + SHA, 'PROD=' + LIVE.name, 'MODE=READ_ONLY')
    for label, fn in [('VHOST', vhost), ('PIN_CHECK', inspect_pins), ('STORAGE', storage)]:
        try:
            for key, value in fn().items():
                print(key + '=' + value)
        except (ValueError, OSError, RuntimeError):
            print(label + '=UNVERIFIED')
    cache = APP / 'bootstrap/cache'
    print('ROUTE_CACHE=' + ('PRESENT' if any(cache.glob('routes*.php')) else 'ABSENT'))
    print('CONFIG_CACHE=' + ('PRESENT' if (cache / 'config.php').exists() else 'ABSENT'))
    print('ATTESTATION_FILE=' + ('PRESENT' if (APP / 'public/build/.kmj-deploy-sha').is_file() else 'ABSENT'))
    ok = True
    for local in (True, False):
        for path in ROUTES:
            code, identity, form = probe(local, path)
            print('ORIGIN' if local else 'PUBLIC', path, code, identity, 'FORM=' + form, flush=True)
            ok &= code == 200 and identity == 'TARGET' and form != 'NO'
    if not pointers():
        print('BLOCKED=POINTER_DRIFT')
        return 2
    print('HTTPS_ONLY=' + ('PASS' if ok else 'BLOCKED'))
    return 0 if ok else 1


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (OSError, ValueError, RuntimeError):
        print('BLOCKED=INSPECTION_INCOMPLETE')
        sys.exit(2)
