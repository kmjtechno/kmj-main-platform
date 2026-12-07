import importlib.util
from pathlib import Path
import unittest
import shutil
import subprocess
import tempfile
import socket
import time
import urllib.request
from unittest.mock import Mock

spec = importlib.util.spec_from_file_location(
    "refresh", Path(__file__).parent / "operations/refresh_production_release_sha_map.py")
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class TransactionTests(unittest.TestCase):
    def test_success(self):
        write, validate, reload = Mock(), Mock(), Mock()
        self.assertEqual(m.transaction("old", "new", lambda: True, write,
                                       validate, reload, lambda: True), "MAP_REFRESHED")
        write.assert_called_once_with("new")
        self.assertEqual(validate.call_count, 2)
        reload.assert_called_once()

    def test_initial_witness_blocks_write(self):
        write = Mock()
        with self.assertRaisesRegex(ValueError, "PREVIOUS_LIVE"):
            m.transaction("old", "new", lambda: True, write, Mock(), Mock(), lambda: False)
        write.assert_not_called()

    def test_failed_config_restores_previous(self):
        write, reload = Mock(), Mock()
        validate = Mock(side_effect=[None, RuntimeError("syntax"), None])
        with self.assertRaisesRegex(RuntimeError, "syntax"):
            m.transaction("old", "new", lambda: True, write, validate, reload, lambda: True)
        self.assertEqual([c.args for c in write.call_args_list], [("new",), ("old",)])
        reload.assert_called_once()

    def test_failed_post_witness_restores_previous(self):
        write, reload = Mock(), Mock()
        witness = Mock(side_effect=[True, False, True])
        with self.assertRaisesRegex(ValueError, "POST_MAP_WITNESS"):
            m.transaction("old", "new", lambda: True, write, Mock(), reload, witness)
        self.assertEqual([c.args for c in write.call_args_list], [("new",), ("old",)])
        self.assertEqual(reload.call_count, 2)

    def test_failed_rollback_is_not_pass(self):
        witness = Mock(side_effect=[True, False, False])
        with self.assertRaisesRegex(RuntimeError, "ROLLBACK_WITNESS"):
            m.transaction("old", "new", lambda: True, Mock(), Mock(), Mock(), witness)

    def test_idempotent_no_reload(self):
        write, reload = Mock(), Mock()
        self.assertEqual(m.transaction("old", "old", lambda: True, write, Mock(), reload, lambda: True),
                         "MAP_ALREADY_READY")
        write.assert_not_called()
        reload.assert_not_called()


class MissingCurrentRecoveryTests(unittest.TestCase):
    def test_http_identity_distinguishes_missing_from_wrong_or_malformed(self):
        sha = "a" * 40
        base = "HTTP/2 200\r\n\r\nKMJ_HTTP_STATUS=200"
        self.assertEqual(m.http_identity(base), "")
        self.assertEqual(m.http_identity(
            "HTTP/2 200\r\nX-KMJ-Deploy-SHA: " + sha + "\r\nKMJ_HTTP_STATUS=200"), sha)
        for response in (
            None, "", "HTTP/2 302\nKMJ_HTTP_STATUS=302",
            "HTTP/2 200\nHTTP/2 200\nKMJ_HTTP_STATUS=200",
            "HTTP/2 200\nX-KMJ-Deploy-SHA: malformed\nKMJ_HTTP_STATUS=200",
            "HTTP/2 200\nX-KMJ-Deploy-SHA: " + sha
            + "\nX-KMJ-Deploy-SHA: " + sha + "\nKMJ_HTTP_STATUS=200",
            "HTTP/2 200\nX-KMJ-Deploy-SHA:\nKMJ_HTTP_STATUS=200",
        ):
            with self.subTest(response=response):
                self.assertIsNone(m.http_identity(response))

    def test_discovery_requires_full_clean_git_identity(self):
        import re
        sha = "a" * 40
        gate = Mock(RELEASE_RE=re.compile(r"platform-[a-f0-9]{12}"),
                    SHA_RE=re.compile(r"[a-f0-9]{40}"),
                    RELEASES=Path("/home/kmjprod/releases"))
        gate.fixed_run.return_value = sha
        gate.candidate_sha.return_value = sha
        self.assertEqual(m.discover_current_sha(gate, "platform-" + sha[:12]), sha)
        self.assertEqual(gate.fixed_run.call_args.args[0][:5],
                         ["/usr/sbin/runuser", "-u", "kmjprod", "--", "/usr/bin/git"])
        gate.candidate_sha.return_value = ""
        with self.assertRaisesRegex(ValueError, "CURRENT_GIT_IDENTITY"):
            m.discover_current_sha(gate, "platform-" + sha[:12])
        gate.candidate_sha.return_value = sha
        with self.assertRaisesRegex(ValueError, "CURRENT_GIT_IDENTITY"):
            m.discover_current_sha(gate, "platform-" + "b" * 12)

    def test_recovery_binding_requires_loaded_map_header_and_live_root(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            path = root / "map.conf"
            public = root / "public"
            public.mkdir()
            conf = ('# configuration file ' + str(path) + ':\n'
                    + 'root ' + str(public) + ';\n'
                    + 'add_header X-KMJ-Deploy-SHA $kmj_production_release_sha;\n')
            m.assert_nginx_binding(conf, path, public)
            for malformed, reason in (
                (conf.replace(str(path), str(root / "other.conf")), "MAP_NOT_LOADED"),
                (conf.replace("X-KMJ-Deploy-SHA", "X-Other"), "SHA_HEADER"),
                (conf.replace(str(public), str(root / "other")), "LIVE_ROOT"),
            ):
                with self.assertRaisesRegex(ValueError, reason):
                    m.assert_nginx_binding(malformed, path, public)

    def test_dual_https_witness_recovers_only_missing_baseline(self):
        sha = "a" * 40
        for invalid in ((sha, ""), ("b" * 40, ""), (None, "")):
            self.assertFalse(m.recovery_witness(
                "old", "new", lambda: "old", lambda: invalid, sha))
        self.assertTrue(m.recovery_witness(
            "old", "new", lambda: "old", lambda: ("", ""), sha))
        probe = Mock(side_effect=[("", sha), (sha, sha)])
        sleep = Mock()
        self.assertTrue(m.recovery_witness(
            "old", "new", lambda: "new", probe, sha, sleep))
        sleep.assert_called_once_with(1)
        wrong = Mock(return_value=(sha, "b" * 40))
        self.assertFalse(m.recovery_witness(
            "old", "new", lambda: "new", wrong, sha, sleep))
        wrong.assert_called_once()

    def test_missing_map_repair_rolls_back_unverified_public_sha(self):
        sha = "a" * 40
        current = ["old"]
        def write(value):
            current[0] = value
        def probe():
            return ("", "") if current[0] == "old" else (sha, "b" * 40)
        def witness():
            return m.recovery_witness("old", "new", lambda: current[0],
                                      probe, sha, lambda _: None)
        reload = Mock()
        with self.assertRaisesRegex(ValueError, "POST_MAP_WITNESS"):
            m.transaction("old", "new", lambda: True, write, Mock(), reload, witness)
        self.assertEqual(current[0], "old")
        self.assertEqual(reload.call_count, 2)

    def test_missing_map_repair_succeeds_only_after_exact_dual_readback(self):
        sha = "a" * 40
        current = ["old"]
        def write(value):
            current[0] = value
        def probe():
            return ("", "") if current[0] == "old" else (sha, sha)
        def witness():
            return m.recovery_witness("old", "new", lambda: current[0],
                                      probe, sha, lambda _: None)
        self.assertEqual(m.transaction(
            "old", "new", lambda: True, write, Mock(), Mock(), witness),
            "MAP_REFRESHED")
        self.assertEqual(current[0], "new")


class UnitContractTests(unittest.TestCase):
    def test_admission_depends_on_fixed_preparation_unit(self):
        root = Path(__file__).resolve().parents[1] / "infra/server/systemd"
        unit = (root / "kmj-elite-production-sha-map.service").read_text()
        dep = (root / "kmj-elite-release-admission-broker.service.d/20-production-sha-map.conf").read_text()
        self.assertIn("Requires=kmj-elite-production-sha-map.service", dep)
        self.assertIn("After=kmj-elite-production-sha-map.service", dep)
        self.assertIn("refresh_production_release_sha_map.py --apply", unit)
        self.assertIn("ReadWritePaths=/etc/nginx/conf.d", unit)
        self.assertIn("NoNewPrivileges=true", unit)
        self.assertNotIn("production-release.service", unit)
        self.assertNotIn("RemainAfterExit=true", unit)

    @unittest.skipUnless(shutil.which("nginx"), "Nginx not installed on local test host")
    def test_real_nginx_accepts_long_regex_map(self):
        planner_spec = importlib.util.spec_from_file_location(
            "planner", Path(__file__).parent / "operations/production_release_sha_map.py")
        planner = importlib.util.module_from_spec(planner_spec)
        planner_spec.loader.exec_module(planner)
        with tempfile.TemporaryDirectory() as folder:
            p = Path(folder)
            (p / "map.conf").write_text(planner.render(["a" * 40, "b" * 40]))
            conf = (
                "pid " + str(p / "nginx.pid") + ";\n"
                "error_log stderr;\nevents {}\nhttp {\n"
                "access_log off;\ninclude " + str(p / "map.conf") + ";\n"
                "server { listen 127.0.0.1:18081; "
                "root /home/kmjprod/current/apps/platform/public; "
                "add_header X-KMJ-Deploy-SHA $kmj_production_release_sha; "
                "location / { return 200 ok; } }\n}\n"
            )
            (p / "nginx.conf").write_text(conf)
            r = subprocess.run([shutil.which("nginx"), "-t", "-p", folder + "/",
                                "-c", str(p / "nginx.conf")],
                               capture_output=True, text=True, timeout=15)
            self.assertEqual(r.returncode, 0, r.stderr)

    @unittest.skipUnless(shutil.which("nginx"), "Nginx not installed on local test host")
    def test_real_nginx_release_switch_and_rollback_header(self):
        spec = importlib.util.spec_from_file_location(
            "planner", Path(__file__).parent / "operations/production_release_sha_map.py")
        planner = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(planner)
        a, b = "a" * 40, "b" * 40
        with tempfile.TemporaryDirectory() as folder:
            p = Path(folder)
            releases = p / "releases"
            for sha in (a, b, "c" * 40):
                (releases / ("platform-" + sha[:12]) / "apps/platform/public").mkdir(parents=True)
            live = p / "current"
            def switch(sha):
                tmp = p / "next"
                tmp.symlink_to(releases / ("platform-" + sha[:12]), target_is_directory=True)
                tmp.replace(live)
            switch(a)
            # Relocate the production root only for this isolated fixture.
            data = planner.render([a, b]).replace("/home/kmjprod/releases/", str(releases) + "/")
            (p / "map.conf").write_text(data)
            with socket.socket() as sock:
                sock.bind(("127.0.0.1", 0))
                port = sock.getsockname()[1]
            conf = (
                "pid " + str(p / "nginx.pid") + ";\n"
                "error_log stderr;\nevents {}\nhttp {\n"
                "access_log off;\ninclude " + str(p / "map.conf") + ";\n"
                "server { listen 127.0.0.1:" + str(port) + "; "
                "root " + str(live / "apps/platform/public") + "; "
                "add_header X-KMJ-Deploy-SHA $kmj_production_release_sha; "
                "location / { return 200 ok; } }\n}\n"
            )
            (p / "nginx.conf").write_text(conf)
            proc = subprocess.Popen([shutil.which("nginx"), "-p", folder + "/",
                                     "-c", str(p / "nginx.conf"), "-g", "daemon off; master_process off;"],
                                    stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
            def header(path):
                with opener.open("http://127.0.0.1:" + str(port) + path, timeout=2) as response:
                    self.assertEqual(response.status, 200)
                    return response.headers.get_all("X-KMJ-Deploy-SHA") or []
            try:
                for _ in range(50):
                    if proc.poll() is not None:
                        self.fail("isolated nginx exited before serving")
                    try:
                        first = header("/login")
                        break
                    except OSError:
                        time.sleep(0.05)
                else:
                    self.fail("isolated nginx not ready")
                self.assertEqual(first, [a])
                self.assertEqual(header("/products"), [])
                switch(b)
                self.assertEqual(header("/login"), [b])
                switch(a)
                self.assertEqual(header("/login"), [a])
                switch("c" * 40)
                self.assertEqual(header("/login"), [])
            finally:
                proc.terminate()
                try:
                    proc.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    proc.kill()
                    proc.wait(timeout=5)

if __name__ == "__main__":
    unittest.main()
