import hashlib, json, os, re, shutil, subprocess, tempfile, unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
RUNNER = ROOT / "deploy/staging/kmj-main-platform-staging-deploy.sh"
UNIT = ROOT / "deploy/staging/kmj-main-platform-staging-deploy.service"
SEAL = ROOT / "scripts/operations/seal-staging-candidate-20261031.py"
PROPOSAL = ROOT / "scripts/operations/build-staging-approval-proposal-20261031.py"
KEYS = {"schema", "approvedSha", "expectedCurrentSha", "expectedProductionRelease", "runnerSha256",
        "unitSha256", "backupVerified", "rollbackVerified", "storageVerified", "zeroAdditionalCostVerified"}
OLD, NEW, PROD = "a" * 40, "b" * 40, "platform-574e443a2c75"


class LiveProposalContract(unittest.TestCase):
    def setUp(self):
        import importlib.util
        spec = importlib.util.spec_from_file_location("proposal_live", PROPOSAL)
        self.mod = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(self.mod)

    def test_standalone_shallow_path_import_and_live_mode(self):
        import importlib.util
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as temp:
            standalone = Path(temp) / "proposal.py"
            shutil.copyfile(PROPOSAL, standalone)
            # /root/proposal.py has just two ancestors. Simulate that exact
            # deployment shape without requiring root or touching /root.
            shallow = Path("/root/proposal.py")
            spec = importlib.util.spec_from_file_location("standalone_proposal", standalone)
            mod = importlib.util.module_from_spec(spec)
            original_resolve = Path.resolve
            def resolve(path, *args, **kwargs):
                if path == standalone:
                    return shallow
                return original_resolve(path, *args, **kwargs)
            with patch.object(Path, "resolve", resolve):
                spec.loader.exec_module(mod)
                with patch.object(mod, "verify_live_inputs", return_value=(b"runner", b"unit")):
                    result = mod.proposal(NEW, OLD, PROD, inspect_elite=True)
                self.assertIs(result["backupVerified"], False)
                with self.assertRaisesRegex(SystemExit, "OFFLINE_CHECKOUT_REQUIRED"):
                    mod.proposal(NEW, OLD, PROD)

    def test_production_pointer_accepts_only_canonical_spellings(self):
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            target = root / "releases" / PROD
            target.mkdir(parents=True)
            link = root / "current"
            with patch.object(self.mod, "PROD", link):
                for raw, ok in ((str(target), True), ("releases/" + PROD, True),
                                ("./releases/" + PROD, False), ("releases/../releases/" + PROD, False),
                                ("releases/other", False)):
                    link.symlink_to(raw)
                    self.assertEqual(self.mod.exact_pointer(link, target), ok)
                    link.unlink()
                target.rmdir()
                target.symlink_to(root)
                link.symlink_to("releases/" + PROD)
                self.assertFalse(self.mod.exact_pointer(link, target))

    def test_committed_pins(self):
        for path, pin in ((RUNNER, self.mod.RUNNER_BLOB), (UNIT, self.mod.UNIT_BLOB)):
            raw = path.read_bytes()
            self.assertEqual(hashlib.sha1(b"blob " + str(len(raw)).encode() + b"\0" + raw).hexdigest(), pin)

    def test_live_proposal_uses_actual_pins_but_never_approves(self):
        from unittest.mock import patch
        m = self.mod
        with patch.object(m.os, "geteuid", return_value=0), \
             patch.object(m.socket, "gethostname", return_value="KMJ-elite"), \
             patch.object(m, "exact_pointer", return_value=True), \
             patch.object(m, "remote_approved", return_value=NEW), \
             patch.object(m, "require_effective_unit"), \
             patch.object(m, "pinned_bytes", side_effect=[b"runner", b"unit", b"runner", b"unit"]):
            p = m.proposal(NEW, OLD, PROD, inspect_elite=True)
        self.assertEqual(set(p), KEYS)
        self.assertEqual(p["runnerSha256"], hashlib.sha256(b"runner").hexdigest())
        self.assertEqual(p["unitSha256"], hashlib.sha256(b"unit").hexdigest())
        self.assertTrue(all(p[k] is False for k in KEYS if k.endswith("Verified")))

    def test_live_proposal_rejects_effective_unit_drift(self):
        from unittest.mock import patch
        from types import SimpleNamespace
        m = self.mod
        good = ("LoadState=loaded\nActiveState=inactive\nFragmentPath=" + str(m.ELITE_UNIT)
                + "\nDropInPaths=\nNeedDaemonReload=no\n")
        with patch.object(m.subprocess, "run", return_value=SimpleNamespace(stdout=good)):
            m.require_effective_unit()
        for bad in (good.replace("inactive", "active"),
                    good.replace("NeedDaemonReload=no", "NeedDaemonReload=yes"),
                    good.replace("DropInPaths=\n", "DropInPaths=/run/override.conf\n"),
                    good.replace(str(m.ELITE_UNIT), "/run/wrong.service"),
                    good.replace("LoadState=loaded", "LoadState=not-found"),
                    good + "ActiveState=inactive\n",
                    good.replace("DropInPaths=\n", "")):
            with self.subTest(output=bad):
                with patch.object(m.subprocess, "run", return_value=SimpleNamespace(stdout=bad)):
                    with self.assertRaisesRegex(SystemExit, "EFFECTIVE_UNIT"):
                        m.require_effective_unit()

    def test_live_proposal_rechecks_effective_unit_and_source(self):
        from unittest.mock import patch
        m = self.mod
        with patch.object(m.os, "geteuid", return_value=0), \
             patch.object(m.socket, "gethostname", return_value="KMJ-elite"), \
             patch.object(m, "exact_pointer", return_value=True), \
             patch.object(m, "remote_approved", return_value=NEW):
            with patch.object(m, "require_effective_unit",
                              side_effect=[None, SystemExit("BLOCKED_EFFECTIVE_UNIT_DRIFT")]), \
                 patch.object(m, "pinned_bytes", return_value=b"verified"):
                with self.assertRaisesRegex(SystemExit, "EFFECTIVE_UNIT_DRIFT"):
                    m.proposal(NEW, OLD, PROD, inspect_elite=True)
            with patch.object(m, "require_effective_unit"), \
                 patch.object(m, "pinned_bytes", side_effect=[b"runner", b"unit", b"changed"]):
                with self.assertRaisesRegex(SystemExit, "INSTALLED_SOURCE_DRIFT"):
                    m.proposal(NEW, OLD, PROD, inspect_elite=True)

    def test_live_inspection_rejects_pointer_and_ref_drift(self):
        from unittest.mock import patch
        m = self.mod
        with patch.object(m.os, "geteuid", return_value=0), \
             patch.object(m.socket, "gethostname", return_value="KMJ-elite"):
            with patch.object(m, "exact_pointer", side_effect=[True, False]):
                with self.assertRaisesRegex(SystemExit, "PRODUCTION_POINTER_DRIFT"):
                    m.proposal(NEW, OLD, PROD, inspect_elite=True)
            with patch.object(m, "exact_pointer", return_value=True), \
                 patch.object(m, "remote_approved", side_effect=[NEW, OLD]), \
                 patch.object(m, "require_effective_unit"), \
                 patch.object(m, "pinned_bytes", return_value=b"verified"):
                with self.assertRaisesRegex(SystemExit, "REMOTE_APPROVED_SHA_DRIFT"):
                    m.proposal(NEW, OLD, PROD, inspect_elite=True)

    def test_live_inspection_rejects_wrong_host_and_unpinned_source(self):
        from unittest.mock import patch
        m = self.mod
        with patch.object(m.os, "geteuid", return_value=0), \
             patch.object(m.socket, "gethostname", return_value="other"):
            with self.assertRaisesRegex(SystemExit, "ELITE_ROOT"):
                m.proposal(NEW, OLD, PROD, inspect_elite=True)
        with patch.object(m.os, "geteuid", return_value=0), \
             patch.object(m.socket, "gethostname", return_value="KMJ-elite"), \
             patch.object(m, "exact_pointer", return_value=True), \
             patch.object(m, "remote_approved", return_value=NEW), \
             patch.object(m, "require_effective_unit"), \
             patch.object(m, "pinned_bytes", side_effect=SystemExit("BLOCKED_INSTALLED_SOURCE_PIN")):
            with self.assertRaisesRegex(SystemExit, "INSTALLED_SOURCE_PIN"):
                m.proposal(NEW, OLD, PROD, inspect_elite=True)


class StagingRunnerUpgradeContract(unittest.TestCase):
    def setUp(self):
        import importlib.util
        path = ROOT / "scripts/operations/upgrade-elite-staging-runner-relative-link-20261128.py"
        spec = importlib.util.spec_from_file_location("runner_upgrade", path)
        self.mod = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(self.mod)

    def test_reviewed_pins_match_repository(self):
        self.assertEqual(self.mod.blob(RUNNER.read_bytes()), self.mod.NEW)
        self.assertEqual(self.mod.blob(UNIT.read_bytes()), self.mod.UNIT_PIN)
        self.assertNotEqual(self.mod.OLD, self.mod.NEW)

    def test_atomic_replacement_preserves_mode(self):
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / "runner"
            original_fchown = os.fchown
            # Offline CI is unprivileged; exercise bytes/mode/rename, not root ownership.
            with patch.object(self.mod.os, "fchown", side_effect=lambda fd, uid, gid:
                              original_fchown(fd, os.getuid(), os.getgid())):
                self.mod.replace(path, b"old", 0o700, os.getgid())
                self.mod.replace(path, b"new", 0o700, os.getgid())
            self.assertEqual(path.read_bytes(), b"new")
            self.assertEqual(path.stat().st_mode & 0o777, 0o700)

    def test_unit_must_be_quiescent_and_exact(self):
        from unittest.mock import patch
        from types import SimpleNamespace
        m = self.mod
        good = ("LoadState=loaded\nActiveState=inactive\nFragmentPath=" + str(m.UNIT) +
                "\nDropInPaths=\nNeedDaemonReload=no\n")
        with patch.object(m.subprocess, "run", return_value=SimpleNamespace(stdout=good)), \
             patch.object(m, "protected", return_value=(UNIT.read_bytes(), 0o644, 0)):
            m.quiet()
        for bad in (good.replace("inactive", "active"), good.replace("DropInPaths=\n", "DropInPaths=/tmp/x\n")):
            with patch.object(m.subprocess, "run", return_value=SimpleNamespace(stdout=bad)):
                with self.assertRaisesRegex(ValueError, "UNIT_NOT_QUIESCENT"):
                    m.quiet()


class StaticContract(unittest.TestCase):
    def test_unit_is_fixed_and_not_installable(self):
        t = "\n".join(l for l in UNIT.read_text().splitlines() if not l.startswith("#")) + "\n"
        self.assertIn("ExecStart=/usr/bin/bash /usr/local/libexec/kmj-codebridge/kmj-main-platform-staging-deploy.sh\n", t)
        self.assertEqual(len(re.findall(r"^ExecStart=", t, re.M)), 1)
        self.assertNotIn("[Install]", t)
        for line in ("NoNewPrivileges=yes", "ProtectSystem=strict", "Type=oneshot"):
            self.assertIn(line, t)
        self.assertNotIn("/home/kmjprod", t)  # production is never writable from this unit

    def test_runner_has_no_dynamic_execution_or_network(self):
        raw = RUNNER.read_text()
        self.assertTrue(raw.startswith("#!/usr/bin/env bash\n"))
        t = "\n".join(l for l in raw.splitlines() if not l.lstrip().startswith("#"))
        self.assertIn("set -Eeuo pipefail", t)
        for bad in ("eval ", "curl ", "wget ", "systemctl", "composer", "npm ", "git pull", "git fetch",
                    "rm -rf", "$@", "$*", "${1"):
            self.assertNotIn(bad, t, bad)
        self.assertIsNone(re.search(r"^\s*exec\s+\d*>", raw, re.M), "truncating lock open is forbidden")
        self.assertNotIn("noclobber", raw)
        self.assertIsNone(re.search(r"chmod[^\n]*LOCKFILE", raw), "no pathname chmod on the lock")
        self.assertIsNone(re.search(r"exec 9<", raw), "no second pathname open of the lock")
        for needle in ("O_NOFOLLOW", "O_NONBLOCK", "O_CLOEXEC", "os.fstat(fd)", "os.fchmod(fd", "fcntl.flock(fd"):
            self.assertIn(needle, raw, needle)
        self.assertNotIn("/home/kmjprod", re.sub(r"^(PROD=|.*\$PROD|.*prod_target|.*kmjprod/releases).*$", "", t, flags=re.M))

    def test_proposal_is_bound_but_never_approved(self):
        out = subprocess.run(["python3", "-I", str(PROPOSAL), "--approved-sha", NEW, "--expected-current-sha", OLD,
                              "--expected-production-release", PROD], capture_output=True, text=True, check=True).stdout
        p = json.loads(out)
        self.assertEqual(set(p), KEYS)
        self.assertEqual(p["runnerSha256"], hashlib.sha256(RUNNER.read_bytes()).hexdigest())
        self.assertEqual(p["unitSha256"], hashlib.sha256(UNIT.read_bytes()).hexdigest())
        for k in ("backupVerified", "rollbackVerified", "storageVerified", "zeroAdditionalCostVerified"):
            self.assertIs(p[k], False)
        bad = subprocess.run(["python3", "-I", str(PROPOSAL), "--approved-sha", OLD, "--expected-current-sha", OLD,
                              "--expected-production-release", PROD], capture_output=True, text=True)
        self.assertNotEqual(bad.returncode, 0)


class Sandbox(unittest.TestCase):
    """Runs a copy of the runner with its fixed constants pointed at a temp tree (non-root)."""

    def setUp(self):
        self.d = Path(tempfile.mkdtemp(prefix="kmj-stage-"))
        self.addCleanup(shutil.rmtree, self.d, True)
        self.me = subprocess.run(["id", "-un"], capture_output=True, text=True).stdout.strip()
        self.host = subprocess.run(["hostname", "-s"], capture_output=True, text=True).stdout.strip()
        (self.d / "etc").mkdir(mode=0o755)
        self.rel = self.d / "stage/releases"
        self.rel.mkdir(parents=True)
        (self.d / "stage/htdocs").mkdir()
        (self.d / "prod/releases" / PROD).mkdir(parents=True)
        os.symlink(self.d / "prod/releases" / PROD, self.d / "prod/current")
        self.OLD = self.make_release()
        self.NEW = self.make_release()
        os.symlink(self.rel / self.OLD / "apps/platform", self.d / "stage/htdocs/site")
        (self.d / "lockdir").mkdir(mode=0o755)
        (self.d / "unitdir").mkdir(mode=0o755)
        self.unit = self.d / "unitdir/staging.service"
        shutil.copy(UNIT, self.unit)
        os.chmod(self.unit, 0o644)
        self.runner = self.d / "runner.sh"
        self.build_runner()
        self.write_approval()
        self.seal()

    n = 0

    def make_release(self, *, env="APP_ENV=staging\nAPP_URL=https://staging.kmjtechno.com\n", manifest="{}"):
        """Create a prepared release dir NAMED by its real git commit sha (what the runner verifies)."""
        Sandbox.n += 1
        tmp = self.rel / f".tmp{Sandbox.n}"
        app = tmp / "apps/platform"
        (app / "public/build").mkdir(parents=True)
        # Compiled Blade PHP is sealed/read-only; other storage stays mutable.
        views = app / "storage/framework/views"
        views.mkdir(parents=True)
        (views / "compiled.php").write_text("<?php echo 'precompiled';")
        (app / "artisan").write_text("x")
        (app / "public/build/manifest.json").write_text(manifest)
        (app / ".env").write_text(env)
        os.chmod(app / ".env", 0o640)
        subprocess.run(["git", "init", "-q"], cwd=tmp, check=True)
        subprocess.run(["git", "add", "apps/platform/artisan", "apps/platform/public"], cwd=tmp, check=True)
        subprocess.run(["git", "-c", "user.name=t", "-c", "user.email=t@t", "commit", "-q", "--allow-empty",
                        "-m", f"release {Sandbox.n}"], cwd=tmp, check=True)
        sha = subprocess.run(["git", "rev-parse", "HEAD"], cwd=tmp, capture_output=True, text=True).stdout.strip()
        tmp.rename(self.rel / sha)
        return sha

    def seal(self, sha=None, digest=None):
        sha = sha or self.NEW
        out = subprocess.run(["python3", "-I", str(SEAL), "--tree", str(self.rel / sha / "apps/platform"),
                              "--runner", str(self.runner)], capture_output=True, text=True)
        val = digest or out.stdout.strip()
        p = self.d / "etc" / f"main-platform-staging-seal-{sha}.sha256"
        if p.exists():
            p.unlink()
        p.write_text(val + "\n")
        os.chmod(p, 0o644)

    def build_runner(self):
        t = RUNNER.read_text()
        subs = {
            "APPROVAL=/etc/kmj-codebridge/main-platform-staging-approval.json": f"APPROVAL={self.d}/etc/approval.json",
            "SITE=/home/kmjstage/htdocs/staging.kmjtechno.com": f"SITE={self.d}/stage/htdocs/site",
            "PROD=/home/kmjprod/current": f"PROD={self.d}/prod/current",
            "RELEASES=/home/kmjstage/releases": f"RELEASES={self.rel}",
            "LOCKFILE=/run/kmj-main-platform-staging/deploy.lock": f"LOCKFILE={self.d}/lockdir/deploy.lock",
            "SEAL_DIR=/etc/kmj-codebridge": f"SEAL_DIR={self.d}/etc",
            "REQUIRE_UID=0": f"REQUIRE_UID={os.getuid()}",
            "ANCHOR=/\n": f"ANCHOR={self.d}\n",
            "UNIT_FILE=/etc/systemd/system/kmj-main-platform-staging-deploy.service": f"UNIT_FILE={self.unit}",
            "STAGE_USER=kmjstage": f"STAGE_USER={self.me}",
            "EXPECTED_HOST=KMJ-elite": f"EXPECTED_HOST={self.host}",
            '"/home/kmjprod/releases/': f'"{self.d}/prod/releases/',
        }
        for a, b in subs.items():
            self.assertIn(a, t, a)
            t = t.replace(a, b)
        self.runner.write_text(t)
        os.chmod(self.runner, 0o700)

    def write_approval(self, **over):
        v = {"schema": "kmj.main-platform.staging-approval.v1", "approvedSha": self.NEW, "expectedCurrentSha": self.OLD,
             "expectedProductionRelease": PROD,
             "runnerSha256": hashlib.sha256(self.runner.read_bytes()).hexdigest(),
             "unitSha256": hashlib.sha256(self.unit.read_bytes()).hexdigest(), "backupVerified": True, "rollbackVerified": True, "storageVerified": True,
             "zeroAdditionalCostVerified": True}
        v.update(over)
        p = self.d / "etc/approval.json"
        if p.exists() or p.is_symlink():
            p.unlink()
        p.write_text(json.dumps({k: v[k] for k in v if v[k] is not None}))
        os.chmod(p, 0o644)

    def run_runner(self, *args):
        r = subprocess.run(["bash", str(self.runner), *args], capture_output=True, text=True,
                           env={"PATH": os.environ["PATH"], "HOME": str(self.d)})
        return r.returncode, r.stdout.strip()

    def site(self):
        return os.readlink(self.d / "stage/htdocs/site")

    def assertBlocked(self, code, out, reason):
        self.assertEqual(code, 2, out)
        self.assertEqual(out, f"KMJ_STAGE_ACTIVATE=BLOCKED_{reason}")
        self.assertEqual(self.site(), str(self.rel / self.OLD / "apps/platform"))  # unchanged on every refusal

    def test_activates_exactly_the_approved_sha_and_is_idempotent(self):
        code, out = self.run_runner()
        self.assertEqual((code, out), (0, f"KMJ_STAGE_ACTIVATE=ACTIVATED sha={self.NEW} previous={self.OLD}"))
        self.assertEqual(self.site(), str(self.rel / self.NEW / "apps/platform"))
        self.assertEqual(self.run_runner(), (0, f"KMJ_STAGE_ACTIVATE=ALREADY_ACTIVE sha={self.NEW}"))
        self.assertEqual(os.readlink(self.d / "prod/current"), str(self.d / "prod/releases" / PROD))

    def test_arguments_are_refused(self):
        self.assertBlocked(*self.run_runner("--sha", self.NEW), "ARGUMENTS")

    def test_missing_symlinked_or_loose_approval(self):
        (self.d / "etc/approval.json").unlink()
        self.assertBlocked(*self.run_runner(), "APPROVAL_MISSING")
        self.write_approval()
        real = self.d / "etc/real.json"
        (self.d / "etc/approval.json").rename(real)
        os.symlink(real, self.d / "etc/approval.json")
        self.assertBlocked(*self.run_runner(), "APPROVAL_MISSING")  # O_NOFOLLOW
        (self.d / "etc/approval.json").unlink(); real.rename(self.d / "etc/approval.json")
        os.chmod(self.d / "etc/approval.json", 0o666)
        self.assertBlocked(*self.run_runner(), "APPROVAL_FILE")

    def test_approval_values_are_strict(self):
        for over, why in (({"approvedSha": self.OLD}, "APPROVAL_VALUES"), ({"backupVerified": False}, "APPROVAL_VALUES"),
                          ({"storageVerified": "true"}, "APPROVAL_VALUES"), ({"unitSha256": None}, "APPROVAL_KEYS"),
                          ({"approvedSha": "B" * 40}, "APPROVAL_VALUES")):
            self.write_approval(**over)
            self.assertBlocked(*self.run_runner(), why)

    def test_runner_must_match_attested_digest(self):
        self.write_approval(runnerSha256="d" * 64)
        self.assertBlocked(*self.run_runner(), "RUNNER_DIGEST")

    def test_canonical_relative_production_pointer_is_preserved(self):
        link = self.d / "prod/current"
        link.unlink()
        raw = "releases/" + PROD
        link.symlink_to(raw)
        self.assertEqual(self.run_runner()[0], 0)
        self.assertEqual(os.readlink(link), raw)
        self.assertEqual(self.run_runner(), (0, f"KMJ_STAGE_ACTIVATE=ALREADY_ACTIVE sha={self.NEW}"))

    def test_production_pointer_alias_or_broken_target_is_rejected(self):
        link = self.d / "prod/current"
        link.unlink()
        for raw in ("./releases/" + PROD, "releases/../releases/" + PROD, "releases/missing"):
            link.symlink_to(raw)
            self.assertBlocked(*self.run_runner(), "PRODUCTION_DRIFT")
            link.unlink()
        (self.d / "prod/releases" / PROD).rmdir()
        link.symlink_to("releases/" + PROD)
        self.assertBlocked(*self.run_runner(), "PRODUCTION_DRIFT")

    def test_production_drift_blocks(self):
        os.unlink(self.d / "prod/current")
        (self.d / "prod/releases/platform-other00000000").mkdir()
        os.symlink(self.d / "prod/releases/platform-other00000000", self.d / "prod/current")
        self.assertBlocked(*self.run_runner(), "PRODUCTION_DRIFT")

    def test_staging_baseline_drift_blocks(self):
        os.unlink(self.d / "stage/htdocs/site")
        other = self.make_release()
        os.symlink(self.rel / other / "apps/platform", self.d / "stage/htdocs/site")
        code, out = self.run_runner()
        self.assertEqual((code, out), (2, "KMJ_STAGE_ACTIVATE=BLOCKED_STAGING_BASELINE_DRIFT"))
        self.assertEqual(self.site(), str(self.rel / other / "apps/platform"))

    def approve(self, sha):
        self.NEW = sha
        self.write_approval(approvedSha=sha)
        self.seal(sha)

    def test_candidate_must_be_real_prepared_and_staging_configured(self):
        shutil.rmtree(self.rel / self.NEW)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_MISSING")
        real = self.d / "elsewhere"; real.mkdir()
        os.symlink(real, self.rel / self.NEW)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_MISSING")  # symlinked release dir
        os.unlink(self.rel / self.NEW)
        self.approve(self.make_release(env="APP_ENV=production\nAPP_URL=https://staging.kmjtechno.com\n"))
        self.assertBlocked(*self.run_runner(), "CANDIDATE_NOT_STAGING")
        self.approve(self.make_release(env="APP_ENV=staging\nAPP_URL=https://kmjtechno.com\n"))
        self.assertBlocked(*self.run_runner(), "CANDIDATE_URL")
        self.approve(self.make_release(manifest=""))
        self.assertBlocked(*self.run_runner(), "CANDIDATE_ARTIFACT")

    def test_candidate_git_head_must_equal_approved_sha(self):
        wrong = "f" * 40
        (self.rel / self.NEW).rename(self.rel / wrong)  # directory name no longer equals its git HEAD
        self.approve(wrong)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SHA")

    def test_loose_env_file_mode_is_refused(self):
        os.chmod(self.rel / self.NEW / "apps/platform/.env", 0o644)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_ENV_MODE")

    # ---- review 6540683745 ----
    def lock(self):
        return self.d / "lockdir/deploy.lock"

    def test_lock_symlink_is_never_followed_truncated_or_chmodded(self):
        victim = self.d / "victim.txt"
        victim.write_text("precious")
        os.chmod(victim, 0o640)
        os.symlink(victim, self.lock())
        self.assertBlocked(*self.run_runner(), "LOCK")
        self.assertEqual(victim.read_text(), "precious")
        self.assertEqual(oct(os.stat(victim).st_mode & 0o777), "0o640")

    def test_lock_hardlink_fifo_and_loose_existing_lock(self):
        victim = self.d / "victim2.txt"
        victim.write_text("precious")
        os.chmod(victim, 0o640)
        os.link(victim, self.lock())
        self.assertBlocked(*self.run_runner(), "LOCK")
        self.assertEqual((victim.read_text(), oct(os.stat(victim).st_mode & 0o777)), ("precious", "0o640"))
        os.unlink(self.lock())
        os.mkfifo(self.lock())  # must not hang (O_NONBLOCK) and must be refused
        self.assertBlocked(*self.run_runner(), "LOCK")
        os.unlink(self.lock())
        self.lock().write_text("")
        os.chmod(self.lock(), 0o666)  # existing regular lock: tightened through the SAME fd, run proceeds
        self.assertEqual(self.run_runner()[0], 0)
        self.assertEqual(oct(os.stat(self.lock()).st_mode & 0o777), "0o600")

    def test_substituted_descriptor_nine_cannot_stand_in_for_the_lock(self):
        # Simulates a path/inode substitution: fd 9 already open on a different (victim) file.
        victim = self.d / "victim3.txt"
        victim.write_text("precious")
        os.chmod(victim, 0o644)
        self.lock().write_text("")
        r = subprocess.run(["bash", "-c", f'exec 9<"{victim}"; exec bash "{self.runner}"'], capture_output=True, text=True,
                           env={"PATH": os.environ["PATH"], "HOME": str(self.d)})
        self.assertEqual((r.returncode, r.stdout.strip()), (2, "KMJ_STAGE_ACTIVATE=BLOCKED_LOCK"))
        self.assertEqual((victim.read_text(), oct(os.stat(victim).st_mode & 0o777)), ("precious", "0o644"))
        self.assertEqual(self.site(), str(self.rel / self.OLD / "apps/platform"))

    def test_lock_directory_must_not_be_writable_by_others(self):
        os.chmod(self.d / "lockdir", 0o777)
        self.assertBlocked(*self.run_runner(), "LOCK_CHAIN")

    def test_concurrent_run_is_refused(self):
        import fcntl
        self.lock().write_text("")
        fd = os.open(self.lock(), os.O_RDONLY)
        try:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
            self.assertBlocked(*self.run_runner(), "LOCK_BUSY")
        finally:
            os.close(fd)

    @unittest.skipUnless(os.getuid() == 0, "needs root to chown to a foreign uid")
    def test_lock_with_foreign_owner_is_refused(self):
        self.lock().write_text("")
        os.chown(self.lock(), 54321, 54321)
        self.assertBlocked(*self.run_runner(), "LOCK")

    def test_installed_unit_bytes_must_match_approved_digest(self):
        self.unit.write_text(self.unit.read_text() + "# tampered\n")
        self.assertBlocked(*self.run_runner(), "UNIT_DIGEST")

    def test_unit_dropin_extra_execstart_loose_mode_or_missing(self):
        (self.d / "unitdir/staging.service.d").mkdir()
        self.assertBlocked(*self.run_runner(), "UNIT_DROPIN")
        (self.d / "unitdir/staging.service.d").rmdir()
        os.chmod(self.unit, 0o666)
        self.assertBlocked(*self.run_runner(), "UNIT_FILE")
        os.chmod(self.unit, 0o644)
        self.unit.write_text(self.unit.read_text().replace("ExecStart=/usr/bin/bash", "ExecStart=/usr/bin/sh"))
        self.write_approval()  # digest now matches the tampered bytes, ExecStart still must be the fixed line
        self.assertBlocked(*self.run_runner(), "UNIT_EXEC")
        self.unit.unlink()
        self.assertBlocked(*self.run_runner(), "UNIT_FILE")

    def test_already_active_still_validates_the_selected_release(self):
        self.assertEqual(self.run_runner()[0], 0)  # activate NEW
        self.assertEqual(self.run_runner(), (0, f"KMJ_STAGE_ACTIVATE=ALREADY_ACTIVE sha={self.NEW}"))
        (self.rel / self.NEW / "apps/platform/.env").write_text("APP_ENV=production\nAPP_URL=https://staging.kmjtechno.com\n")
        code, out = self.run_runner()
        self.assertEqual((code, out), (2, "KMJ_STAGE_ACTIVATE=BLOCKED_CANDIDATE_NOT_STAGING"))
        (self.rel / self.NEW / "apps/platform/.env").write_text("APP_ENV=staging\nAPP_URL=https://staging.kmjtechno.com\n")
        shutil.rmtree(self.rel / self.NEW / "apps/platform/public/build")
        self.assertEqual(self.run_runner(), (2, "KMJ_STAGE_ACTIVATE=BLOCKED_CANDIDATE_MISSING"))

    def test_writable_or_linked_candidate_chain_is_refused(self):
        app = self.rel / self.NEW / "apps/platform"
        os.chmod(app, 0o777)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_CHAIN")
        os.chmod(app, 0o755)
        os.chmod(self.rel, 0o777)
        self.assertBlocked(*self.run_runner(), "RELEASES_CHAIN")
        os.chmod(self.rel, 0o755)
        os.chmod(self.d / "stage/htdocs", 0o777)
        self.assertBlocked(*self.run_runner(), "SITE_CHAIN")
        os.chmod(self.d / "stage/htdocs", 0o755)

    def test_symlinked_intermediate_component_is_refused(self):
        real = self.rel / self.NEW
        moved = self.d / "moved"
        real.rename(moved)
        os.symlink(moved, real)  # release dir is now a symlink to a real tree elsewhere
        self.assertBlocked(*self.run_runner(), "CANDIDATE_MISSING")

    def test_nothing_is_modified_outside_the_staging_link(self):
        before = {str(p): p.read_bytes() for p in (self.d / "etc").rglob("*") if p.is_file()}
        self.run_runner()
        after = {str(p): p.read_bytes() for p in (self.d / "etc").rglob("*") if p.is_file()}
        self.assertEqual(before, after)
        self.assertEqual(os.readlink(self.d / "prod/current"), str(self.d / "prod/releases" / PROD))

    # ---- review 6540745467: candidate mutability ----
    def test_missing_wrong_or_loose_seal_blocks(self):
        seal = self.d / "etc" / f"main-platform-staging-seal-{self.NEW}.sha256"
        seal.unlink()
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL_MISSING")
        self.seal(digest="0" * 64)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        self.seal()
        os.chmod(seal, 0o666)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL_MISSING")  # not a protected file

    def test_post_check_file_substitution_is_detected_by_the_seal(self):
        for rel, content in (("artisan", "<?php evil"), ("public/build/manifest.json", '{"evil":1}')):
            app = self.rel / self.NEW / "apps/platform"
            original = (app / rel).read_text()
            (app / rel).write_text(content)
            code, out = self.run_runner()
            self.assertEqual(code, 2, rel)
            self.assertIn(out, ("KMJ_STAGE_ACTIVATE=BLOCKED_CANDIDATE_SEAL", "KMJ_STAGE_ACTIVATE=BLOCKED_CANDIDATE_DIRTY"))
            self.assertEqual(self.site(), str(self.rel / self.OLD / "apps/platform"))
            (app / rel).write_text(original)

    def test_untracked_added_file_changes_the_seal(self):
        app = self.rel / self.NEW / "apps/platform"
        (app / "public/shell.php").write_text("<?php evil")
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_tracked_modification_is_dirty_even_if_reseal_was_forged(self):
        app = self.rel / self.NEW / "apps/platform"
        (app / "artisan").write_text("<?php evil")
        self.seal()  # an attacker who could also rewrite the seal still cannot beat git HEAD
        self.assertBlocked(*self.run_runner(), "CANDIDATE_DIRTY")

    def test_group_or_other_writable_file_in_served_tree_blocks(self):
        app = self.rel / self.NEW / "apps/platform"
        os.chmod(app / "public/build/manifest.json", 0o666)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_WRITABLE")

    # ---- owner immutability regression: no stage-writable ancestors or served artifacts ----
    def test_stage_parent_and_intermediate_apps_cannot_be_writable(self):
        apps = self.rel / self.NEW / "apps"
        os.chmod(apps, 0o777)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_CHAIN")
        os.chmod(apps, 0o755)
        os.chmod(self.d / "stage/htdocs", 0o777)
        self.assertBlocked(*self.run_runner(), "SITE_CHAIN")

    def test_stage_env_requires_read_only_group_access(self):
        env = self.rel / self.NEW / "apps/platform/.env"
        os.chmod(env, 0o600)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_ENV_MODE")
        os.chmod(env, 0o660)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_ENV_MODE")

    def test_served_symlink_and_hardlink_are_not_sealable(self):
        app = self.rel / self.NEW / "apps/platform"
        link = app / "public/foreign.php"
        os.symlink("/etc/passwd", link)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        link.unlink()
        os.link(app / "artisan", link)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    @unittest.skipUnless(os.getuid() == 0, "requires root to simulate a foreign stage writer")
    def test_foreign_stage_owned_candidate_is_refused(self):
        candidate = self.rel / self.NEW
        os.chown(candidate, 65534, 65534)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_CHAIN")

    def test_root_owned_env_changes_invalidate_seal_without_disclosing_secrets(self):
        app = self.rel / self.NEW / "apps/platform"
        env = app / ".env"
        old = env.read_bytes()
        env.write_bytes(old + b"STAGE_PRIVATE_SENTINEL=not-a-live-secret\\n")
        code, out = self.run_runner()
        self.assertEqual((code, out), (2, "KMJ_STAGE_ACTIVATE=BLOCKED_CANDIDATE_SEAL"))
        self.assertNotIn("STAGE_PRIVATE_SENTINEL", out)
        self.assertEqual(self.site(), str(self.rel / self.OLD / "apps/platform"))
        env.write_bytes(old)

    def test_executable_bootstrap_cache_changes_are_not_skipped(self):
        app = self.rel / self.NEW / "apps/platform"
        cache = app / "bootstrap/cache"
        cache.mkdir(parents=True)
        compiled = cache / "config.php"
        compiled.write_text("<?php return ['trusted' => true];")
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        self.seal()
        self.assertEqual(self.run_runner()[0], 0)
        os.symlink(self.rel / self.OLD / "apps/platform", self.d / "stage/htdocs/site.tmp")
        os.replace(self.d / "stage/htdocs/site.tmp", self.d / "stage/htdocs/site")
        compiled.write_text("<?php return ['injected' => true];")
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_bootstrap_cache_link_or_writable_php_is_rejected(self):
        app = self.rel / self.NEW / "apps/platform"
        cache = app / "bootstrap/cache"
        cache.mkdir(parents=True)
        compiled = cache / "packages.php"
        compiled.write_text("<?php return [];")
        os.chmod(compiled, 0o666)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_WRITABLE")
        os.chmod(compiled, 0o644)
        compiled.unlink()
        os.symlink("/etc/passwd", compiled)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_compiled_blade_php_mutation_invalidates_candidate_seal(self):
        app = self.rel / self.NEW / "apps/platform"
        compiled = app / "storage/framework/views/compiled.php"
        compiled.write_text("<?php echo 'attacker controlled code';")
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        self.assertEqual(self.site(), str(self.rel / self.OLD / "apps/platform"))

    def test_mutable_uploads_do_not_invalidate_sealed_compiled_views(self):
        app = self.rel / self.NEW / "apps/platform"
        uploads = app / "storage/app/public"
        uploads.mkdir(parents=True)
        (uploads / "upload.txt").write_text("customer data")
        self.assertEqual(self.run_runner()[0], 0)

    def test_compiled_views_directory_link_or_write_access_blocks(self):
        app = self.rel / self.NEW / "apps/platform"
        views = app / "storage/framework/views"
        os.chmod(views, 0o777)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        os.chmod(views, 0o755)
        file = views / "compiled.php"
        os.chmod(file, 0o666)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        os.chmod(file, 0o644)
        file.unlink()
        os.symlink("/etc/passwd", file)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_missing_compiled_views_fail_closed(self):
        app = self.rel / self.NEW / "apps/platform"
        (app / "storage/framework/views/compiled.php").unlink()
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        (app / "storage/framework/views").rmdir()
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_compiled_views_hardlink_and_unreadable_parent_fail_closed(self):
        app = self.rel / self.NEW / "apps/platform"
        views = app / "storage/framework/views"
        compiled = views / "compiled.php"
        os.link(compiled, views / "copy.php")
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")
        (views / "copy.php").unlink()
        os.chmod(views, 0o700)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_seal_tool_matches_runner_and_is_read_only(self):
        app = self.rel / self.NEW / "apps/platform"
        before = sorted(str(p) for p in self.d.rglob("*"))
        out = subprocess.run(["python3", "-I", str(SEAL), "--tree", str(app), "--runner", str(self.runner)],
                             capture_output=True, text=True, check=True).stdout.strip()
        self.assertRegex(out, r"^[a-f0-9]{64}$")
        self.assertEqual(before, sorted(str(p) for p in self.d.rglob("*")))

    # ---- residual seal gaps: deletions, empty dirs, excluded storage, rollback after swap ----
    def test_deleted_tracked_file_is_refused(self):
        app = self.rel / self.NEW / "apps/platform"
        (app / "artisan").unlink()
        self.assertBlocked(*self.run_runner(), "CANDIDATE_ARTIFACT")

    def test_deleted_sealed_untracked_file_changes_the_seal(self):
        app = self.rel / self.NEW / "apps/platform"
        extra = app / "public/extra.css"
        extra.write_text("a{}")
        os.chmod(extra, 0o644)
        self.seal()
        self.assertEqual(self.run_runner()[0], 0)
        os.symlink(self.rel / self.OLD / "apps/platform", self.d / "stage/htdocs/site.tmp")
        os.replace(self.d / "stage/htdocs/site.tmp", self.d / "stage/htdocs/site")  # reset baseline to OLD
        extra.unlink()
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_added_empty_directory_changes_the_seal(self):
        app = self.rel / self.NEW / "apps/platform"
        (app / "public/hidden").mkdir(mode=0o755)
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_excluded_storage_is_not_a_way_to_hide_a_symlink_in_the_served_tree(self):
        app = self.rel / self.NEW / "apps/platform"
        os.symlink("/etc", app / "public/storage")  # public/ is sealed; only top-level storage/ is excluded
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_excluded_names_only_apply_at_their_exact_path(self):
        app = self.rel / self.NEW / "apps/platform"
        (app / "public/storage").mkdir(mode=0o755)
        (app / "public/storage/x.php").write_text("<?php evil")
        self.assertBlocked(*self.run_runner(), "CANDIDATE_SEAL")

    def test_post_swap_candidate_change_rolls_back_to_previous_target(self):
        # PATH is pinned inside the runner, so simulate a racing writer by injecting one after the swap
        # into the TEST COPY only (the production script is untouched and covered by the digest tests).
        marker = 'if [[ "$(readlink -- "$SITE")" != "$new_target" ]]; then rollback; block READBACK; fi'
        text = self.runner.read_text()
        self.assertEqual(text.count(marker), 1)
        evil = f'printf "<?php evil" > "{self.rel / self.NEW}/apps/platform/public/late.php"\n'
        self.runner.write_text(text.replace(marker, evil + marker))
        self.write_approval()  # re-bind runnerSha256 to the instrumented copy
        self.seal()
        code, out = self.run_runner()
        self.assertEqual((code, out), (2, "KMJ_STAGE_ACTIVATE=BLOCKED_CANDIDATE_CHANGED"))
        self.assertEqual(self.site(), str(self.rel / self.OLD / "apps/platform"))
        self.assertEqual([p.name for p in (self.d / "stage/htdocs").iterdir()], ["site"])  # no temp link left


if __name__ == "__main__":
    unittest.main()
