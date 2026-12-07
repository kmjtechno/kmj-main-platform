#!/usr/bin/env python3
"""Real Laravel cache regression in GitHub-hosted temporary files only.

PHP always runs as the runner user. sudo is limited to ownership of generated
fixture caches, so read-only permissions cannot be bypassed by their owner.
"""
import hashlib
import importlib.util
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import time


def need(ok, label):
    if not ok:
        raise RuntimeError(label)


def command(args, *, cwd=None, env=None, success=True):
    result = subprocess.run(args, cwd=cwd, env=env, capture_output=True,
                            text=True, timeout=180, check=False)
    if success and result.returncode:
        raise RuntimeError('Fixture command failed: ' + result.stdout[-1200:] + result.stderr[-1200:])
    return result


def main():
    need(os.environ.get('GITHUB_ACTIONS') == 'true' and os.geteuid() != 0,
         'GitHub-hosted non-root CI only')
    need(len(sys.argv) == 2 and re.fullmatch(r'[0-9a-f]{40}', sys.argv[1]), 'Exact SHA required')
    repo = Path(__file__).resolve().parents[2]
    head = command(['git', '-C', str(repo), 'rev-parse', 'HEAD']).stdout.strip()
    need(head == sys.argv[1], 'Wrong source HEAD')
    need(not (repo / 'apps/platform/.env').exists(), 'Existing environment must not be copied')
    need((repo / 'apps/platform/vendor/autoload.php').is_file(), 'Locked dependencies required')
    php = shutil.which('php')
    need(php is not None, 'PHP missing')
    command([php, '-r', 'exit(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 4 && posix_geteuid() !== 0 ? 0 : 1);'])
    command(['sudo', '-n', 'true'])
    spec = importlib.util.spec_from_file_location('stage_views', repo / 'scripts/operations/prepare-elite-root-staging-candidate-20261119.py')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    runner_temp = Path(os.environ['RUNNER_TEMP']).resolve(strict=True)
    temporary = Path(tempfile.mkdtemp(prefix='kmj-blade-regression-', dir=runner_temp))

    def ownership(path, owner):
        need(path.is_relative_to(temporary) and path.is_dir() and not path.is_symlink(),
             'Fixture ownership scope')
        command(['sudo', '-n', 'chown', '-hR', owner, str(path)])

    try:
        build = temporary / 'scratch-source'
        for relative in ('apps/platform', 'packages'):
            shutil.copytree(repo / relative, build / relative,
                            ignore=shutil.ignore_patterns('node_modules', '.git'))
        helper_relative = Path('scripts/operations/prepare-staging-blade-cache.php')
        (build / helper_relative.parent).mkdir(parents=True)
        shutil.copy2(repo / helper_relative, build / helper_relative)
        app = build / 'apps/platform'
        (app / '.env').write_text(
            'APP_NAME="KMJ staging regression"\nAPP_ENV=staging\nAPP_DEBUG=false\n'
            'APP_URL=https://staging.kmjtechno.com\n'
            'APP_KEY=base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=\n'
            'DB_CONNECTION=sqlite\nDB_DATABASE=:memory:\nSESSION_DRIVER=array\n'
            'CACHE_STORE=array\nQUEUE_CONNECTION=sync\nMAIL_MAILER=array\n'
            'LOG_CHANNEL=single\nKMJ_TRANSACTIONAL_NOTIFICATIONS_ENABLED=false\n')
        (temporary / 'home').mkdir()
        php_env = {'PATH': os.environ['PATH'], 'HOME': str(temporary / 'home'), 'LANG': 'C'}
        php_args = [php, '-d', 'display_errors=0', '-d', 'log_errors=0']
        fixture = app / 'resources/views/staging-cache-probe.blade.php'
        os.utime(fixture, (time.time() - 5,) * 2)
        # The actual old algorithm: normal view:cache at scratch, then frozen and moved.
        command([*php_args, 'artisan', 'view:cache', '--no-ansi'], cwd=app, env=php_env)
        views = app / 'storage/framework/views'

        def freeze_cache(path):
            for entry in path.iterdir():
                need(entry.is_file() and not entry.is_symlink(), 'Unexpected cache entry')
                entry.chmod(0o444)
            path.chmod(0o755)
            ownership(path, '0:0')

        freeze_cache(views)
        final = temporary / 'final-release'
        module.publish_noclobber(build, final)
        app = final / 'apps/platform'
        views = app / 'storage/framework/views'
        fixture = app / 'resources/views/staging-cache-probe.blade.php'
        helper = final / helper_relative
        marker = views / '.gitignore'
        marker_bytes, marker_mtime = marker.read_bytes(), marker.stat().st_mtime_ns

        def probe(kind, passes, env=None):
            result = command([*php_args, str(helper), 'probe', str(app), kind],
                             cwd=app, env=php_env if env is None else env, success=False)
            if passes:
                kinds = ['health', 'fixture', 'error', 'inertia'] if kind == 'all' else [kind]
                expected = '\n'.join('STAGING_BLADE_' + item.upper() + '=PASS' for item in kinds)
                need(result.returncode == 0 and result.stdout.strip() == expected,
                     'Expected successful render: ' + result.stdout + result.stderr)
            else:
                need(result.returncode != 0 and 'BLOCKED_PROBE_' + kind.upper() in result.stdout,
                     'Negative control did not fail at actual rendering: ' + result.stdout + result.stderr)

        probe('fixture', False)
        probe('health', False)
        print('OLD_SCRATCH_CACHE_RENDER=FAIL_AS_EXPECTED')

        def install(output):
            # Same parent permits a non-root exchange of root-owned directories;
            # cross-parent rename would require changing their protected '..'.
            frozen = Path(tempfile.mkdtemp(prefix='frozen-', dir=views.parent))
            module.copy_compiled_views(output, frozen, os.getuid())
            module.copy_view_marker(views, frozen)
            freeze_cache(frozen)
            module.exchange_view_directories(views, frozen)
            need(marker.read_bytes() == marker_bytes and marker.stat().st_mtime_ns == marker_mtime,
                 'Tracked cache marker changed')

        # Normal final-path views plus only realpath(health) must still fail HTML /up.
        canonical = Path(tempfile.mkdtemp(prefix='canonical-only-', dir=temporary))
        canonical_env = {**php_env, 'VIEW_COMPILED_PATH': str(canonical)}
        command([*php_args, 'artisan', 'view:cache', '--no-ansi'], cwd=app, env=canonical_env)
        canonical_php = r'''
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $source = realpath(dirname((new ReflectionClass(Illuminate\Foundation\Http\HealthCheck::class))->getFileName()).'/../resources/health-up.blade.php');
        $app->make('blade.compiler')->compile($source);
        echo "CANONICAL_HEALTH_COMPILED\n";
        '''
        command([*php_args, '-r', canonical_php], cwd=app, env=canonical_env)
        install(canonical)
        probe('fixture', True)
        probe('health', False)
        print('CANONICAL_ONLY_HEALTH_RENDER=FAIL_AS_EXPECTED')
        probe('inertia', False)
        print('MISSING_INLINE_INERTIA_CACHE=FAIL_AS_EXPECTED')

        def snapshot():
            directory = views.lstat()
            need(stat.S_ISDIR(directory.st_mode) and directory.st_uid == 0
                 and stat.S_IMODE(directory.st_mode) == 0o755, 'Cache directory is not immutable')
            rows = [('.', directory.st_ino, directory.st_uid, directory.st_gid,
                     directory.st_mode, directory.st_mtime_ns, directory.st_ctime_ns)]
            for path in sorted(views.iterdir()):
                st = path.lstat()
                need(stat.S_ISREG(st.st_mode) and st.st_uid == 0 and st.st_nlink == 1
                     and stat.S_IMODE(st.st_mode) == 0o444, 'Cache is not root-owned read-only')
                rows.append((path.name, st.st_ino, st.st_uid, st.st_gid, st.st_mode,
                             st.st_mtime_ns, st.st_ctime_ns, hashlib.sha256(path.read_bytes()).hexdigest()))
            return rows

        before = snapshot()
        future = Path(tempfile.mkdtemp(prefix='future-refusal-', dir=temporary))
        os.utime(fixture, (time.time() + 60,) * 2)
        refused = command([*php_args, str(helper), 'compile', str(app), str(future)],
                          cwd=app, env=php_env, success=False)
        need(refused.returncode != 0 and 'BLOCKED_SOURCE_CLOCK' in refused.stdout
             and list(future.iterdir()) == [] and snapshot() == before,
             'Future source was not rejected before output/cache mutation')
        print('FUTURE_SOURCE_TIMESTAMP=REFUSED')

        # Current-second source must become older naturally; never alter it in the compiler.
        os.utime(fixture, (int(time.time()),) * 2)
        source_mtime = fixture.stat().st_mtime_ns
        correct = Path(tempfile.mkdtemp(prefix='final-path-', dir=temporary))
        compiled = command([*php_args, str(helper), 'compile', str(app), str(correct)],
                           cwd=app, env=php_env)
        need(compiled.stdout.strip() == 'STAGING_BLADE_COMPILE=PASS'
             and fixture.stat().st_mtime_ns == source_mtime, 'Compiler changed protected source')
        install(correct)
        need(len(list(views.glob('*.blade.php'))) == 2,
             'Expected exactly two immutable inline Inertia templates')
        before = snapshot()
        probe('all', True)
        probe('all', True)  # A fresh process again; no warmed compiler state may mask a write.
        need(snapshot() == before, 'Rendering mutated the immutable cache')
        rejected = command([*php_args, str(helper), 'probe', str(app), 'all'], cwd=app,
                           env={**php_env, 'VIEW_COMPILED_PATH': str(correct)}, success=False)
        need(rejected.returncode != 0 and 'BLOCKED_ARGUMENTS' in rejected.stdout,
             'Inherited probe cache override accepted')
        need(snapshot() == before, 'Rejected probe changed the cache')
        print('FINAL_PATH_HTML_HEALTH_FIXTURE_ERROR=PASS')
        print('FINAL_PATH_INLINE_INERTIA_RENDER=PASS')
        print('IMMUTABLE_CACHE_AND_TRACKED_MARKER=UNCHANGED')
        print('SOURCE_SHA=' + head)
        print('PRODUCTION_OR_STAGING_DEPLOYMENT=NONE')
    finally:
        ownership(temporary, str(os.getuid()) + ':' + str(os.getgid()))
        shutil.rmtree(temporary)


if __name__ == '__main__':
    main()
