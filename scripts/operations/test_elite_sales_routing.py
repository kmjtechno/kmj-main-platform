import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

source = Path(__file__).with_name("elite-sales-routing-20122026.py")
spec = importlib.util.spec_from_file_location("routing", source)
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

APP = str(m.BASE / m.OLD / 'apps/platform')
BASELINE = f"""root /var/lib/kmj-staging-acme;
    root {APP}/public;
        alias {APP}/storage/app/public/;
        disable_symlinks on;
        fastcgi_param SCRIPT_FILENAME {APP}/public/index.php;
        fastcgi_pass unix:/run/{m.OLD_NAME}/fpm.sock;
    location = /register {{ return 403; }}
""".encode()


class Routing(unittest.TestCase):
    def test_exact_diff(self):
        with patch.object(m, 'ORIGINAL', m.digest(BASELINE)):
            new = m.patch_vhost(BASELINE)
            self.assertEqual(sum(a != b for a,b in zip(BASELINE.splitlines(),new.splitlines())), 4)
            self.assertEqual(new.count(m.NEW.encode()), 3)
            self.assertNotIn(m.OLD[:8].encode(), new)
            self.assertIn(str(m.SOCK).encode(), new)
            self.assertIn(b'disable_symlinks on;', new)
            self.assertIn(b'return 403;', new)
            self.assertNotIn(b'X-KMJ-Deploy-SHA', new)
            with self.assertRaises(m.Block):
                m.patch_vhost(BASELINE + b'\n')

    def test_unknown_duplicate_or_cross_environment_baseline_is_blocked(self):
        for bad in [BASELINE + BASELINE, BASELINE.replace(b'root /home/kmjstage',b'root /home/kmjprod'),
                    BASELINE.replace(m.OLD_NAME.encode(),b'other'),BASELINE + m.OLD.encode()]:
            with patch.object(m,'ORIGINAL',m.digest(bad)), self.assertRaises(m.Block):
                m.patch_vhost(bad)

    def test_wrong_sha_or_form_refused(self):
        for value in [(404,[],b''),(200,[m.OLD],b''),(200,[m.NEW,m.NEW],b''),(200,[m.NEW],b'placeholder')]:
            with patch.object(m,'probe',return_value=value), self.assertRaises(m.Block):
                m.verify_web(True)

    def exercise_switch(self, failure=None):
        import tempfile
        from contextlib import ExitStack
        with tempfile.TemporaryDirectory() as d, ExitStack() as stack:
            base = Path(d)
            vhost = base / 'site.conf'
            vhost.write_bytes(BASELINE)
            vhost.chmod(0o640)
            backup = base / 'backup'
            backup.mkdir()
            for name, value in {'VHOST':vhost,'ORIGINAL':m.digest(BASELINE)}.items():
                stack.enter_context(patch.object(m,name,value))
            stack.enter_context(patch.object(m,'directory'))
            stack.enter_context(patch.object(m,'read', side_effect=lambda p:p.read_bytes()))
            stack.enter_context(patch.object(m,'scope', return_value='same'))
            stack.enter_context(patch.object(m,'check_production',return_value='healthy'))
            stack.enter_context(patch.object(m,'nginx_snapshot',side_effect=lambda:b'other'+vhost.read_bytes()))
            reloads = stack.enter_context(patch.object(m, 'reload_and_wait'))
            stack.enter_context(patch.object(m, 'verify_web', side_effect=failure))
            new = m.patch_vhost(BASELINE)
            args = (BASELINE,new,'same','healthy',b'other'+BASELINE,backup)
            if failure:
                with self.assertRaises(m.Block):
                    m.swap(*args)
                self.assertEqual(vhost.read_bytes(),BASELINE)
                self.assertEqual([c.args[0] for c in reloads.call_args_list],[m.NEW,m.OLD])
            else:
                m.swap(*args)
                reloads.assert_called_once_with(m.NEW)
                self.assertEqual(vhost.read_bytes(),new)
            self.assertEqual((backup / 'site.conf').read_bytes(),BASELINE)
            self.assertEqual(vhost.stat().st_mode & 0o777,0o640)

    def test_verified_switch(self):
        self.exercise_switch()

    def test_failed_public_check_restores_prior(self):
        self.exercise_switch([None, m.Block('public')])

    def test_install_scope_and_rebase(self):
        from contextlib import ExitStack
        pool = f"""[kmjstage-e1f9287d]
user = kmjstage
group = kmjstage
listen = /run/{m.OLD_NAME}/fpm.sock
listen.mode = 0660
chdir = {APP}
"""
        unit = f"""[Unit]
RequiresMountsFor={APP}/storage/app
[Service]
NoNewPrivileges=yes
InaccessiblePaths=-/home/kmjprod
ExecStart=/usr/sbin/php-fpm8.4 --nodaemonize --fpm-config /etc/{m.OLD_NAME}/php-fpm.conf
"""
        def fake(path, pin):
            return {m.SERVICE_PIN:unit, m.POOL_PIN:pool,
                    m.DROPIN_PIN:f'[Unit]\nRequiresMountsFor={APP}/storage/app\n'}[pin].encode()
        with ExitStack() as stack:
            stack.enter_context(patch.object(m,'read',side_effect=fake))
            stack.enter_context(patch.object(m,'directory'))
            stack.enter_context(patch.object(Path,'resolve', lambda p,strict=True:p))
            stack.enter_context(patch.object(Path,'samefile',return_value=True))
            stack.enter_context(patch.object(Path,'is_dir',return_value=False))
            stack.enter_context(patch.object(m,'run',return_value=str(m.STORAGE).encode()))
            files = m.planned_files()
        self.assertEqual(len(files),4)
        self.assertIn(str(m.SOCK).encode(),files[m.POOL])
        self.assertIn(str(m.LAST/'storage/app').encode(),files[m.SYSTEM/m.MOUNT])
        self.assertIn(b'InaccessiblePaths=-/home/kmjprod',files[m.SYSTEM/m.SERVICE])
        for key, raw in files.items():
            self.assertNotIn(m.OLD[:8].encode(),raw)
            self.assertNotIn('kmjprod',str(key))
            self.assertNotIn('/etc/php/',str(key))

    def test_origin_requires_exact_form(self):
        inputs = b''.join(b'<input name="'+name+b'">' for name in
                          (b'_token',b'reference',b'product',b'email',b'details',b'consent'))
        html = b'<form method="post" action="https://staging.kmjtechno.com/contact-sales">' + inputs + b'</form>'
        with patch.object(m,'probe',return_value=(200,[m.NEW],html)) as fetch:
            m.verify_web(True)
            self.assertEqual(fetch.call_count,4)

    def test_additional_change_before_switch_never_reloads(self):
        from tempfile import TemporaryDirectory
        with TemporaryDirectory() as d, patch.object(m,'scope',return_value='drift'), \
             patch.object(m,'publish') as write, patch.object(m,'reload_and_wait') as reload:
            path=Path(d)/'site'
            path.write_bytes(BASELINE)
            path.chmod(0o644)
            with patch.object(m,'VHOST',path), self.assertRaises(m.Block):
                m.swap(BASELINE,b'new','original',None,None,Path(d))
            self.assertEqual(write.call_count,1)
            reload.assert_not_called()

    def test_no_release_or_migration_command(self):
        raw = source.read_text()
        for term in ('artisan ', 'systemctl restart', 'shell=True', 'staging_deploy',
                     'production_activate', "'mount',", "'umount',", 'verify=False', "'--insecure'"):
            self.assertNotIn(term,raw)
