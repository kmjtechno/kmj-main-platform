import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parent / "operations/elite-preapproval-disposable-rehearsal.py"
spec = importlib.util.spec_from_file_location("preapproval", SCRIPT)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)

SHA = "a" * 40
LIVE = "platform-" + "b" * 12


class PreapprovalTests(unittest.TestCase):
    def test_sandbox_has_isolation_and_no_hba_mutation(self):
        args = mod.sandbox_argv(Path("/var/lib/kmj-preapproval-rehearsal.test"), SHA, 12345)
        for option in ("DynamicUser=yes", "PrivateNetwork=yes", "PrivateTmp=yes",
                       "ProtectSystem=strict", "ProtectHome=yes", "NoNewPrivileges=yes",
                       "CapabilityBoundingSet=", "SupplementaryGroups=kmjstage"):
            self.assertIn(option, args)
        self.assertEqual(args[-2:], ["--host-netns", "12345"])
        self.assertFalse(any("pg_hba" in a for a in args))
        self.assertFalse(any("production-release" in a for a in args))

    def test_pinned_rehearsal_dependency(self):
        self.assertGreater(len(mod.pinned_runner(SCRIPT.parent / mod.RUNNER_NAME)), 100)
        with tempfile.TemporaryDirectory() as d:
            wrong = Path(d) / "runner.py"
            wrong.write_text("not the reviewed runner")
            with self.assertRaisesRegex(ValueError, "RUNNER_PIN"):
                mod.pinned_runner(wrong)

    def test_requires_exact_stage_approval_not_production_approval(self):
        with tempfile.TemporaryDirectory() as d:
            base = Path(d)
            prod, stage = base / "prod", base / "stage"
            live = prod / "releases" / LIVE
            stage_app = stage / "releases" / SHA / "apps/platform"
            (live / "apps/platform").mkdir(parents=True)
            stage_app.mkdir(parents=True)
            (stage / "htdocs").mkdir()
            (prod / "current").symlink_to(live)
            (stage / "htdocs/staging.kmjtechno.com").symlink_to(stage_app)
            approval = dict(approvedSha=SHA, expectedProductionRelease=LIVE,
                            backupVerified=True, rollbackVerified=True,
                            storageVerified=True, zeroAdditionalCostVerified=True)
            with patch.object(mod, "ROOT", prod), patch.object(mod, "STAGE", stage), \
                 patch.object(mod, "protected_json", return_value=approval) as read:
                self.assertEqual(mod.scope(SHA, LIVE), (live / "apps/platform", stage_app))
                read.assert_called_once_with(Path("/etc/kmj-codebridge/main-platform-staging-approval.json"))
                approval["rollbackVerified"] = False
                with self.assertRaisesRegex(ValueError, "STAGING_APPROVAL"):
                    mod.scope(SHA, LIVE)

    def test_invalid_identity_fails_before_io(self):
        for sha, release in (("../escape", LIVE), (SHA, "wrong"), (SHA, "platform-" + SHA[:12])):
            with self.subTest(sha=sha, release=release):
                with self.assertRaisesRegex(ValueError, "RELEASE_IDENTITY"):
                    mod.scope(sha, release)

    def test_inaccessible_probe(self):
        with tempfile.TemporaryDirectory() as d:
            self.assertFalse(mod.inaccessible(Path(d)))
            self.assertTrue(mod.inaccessible(Path(d) / "missing"))
        with patch.object(Path, "stat", side_effect=PermissionError):
            self.assertTrue(mod.inaccessible(Path("/home/kmjprod/current")))


if __name__ == "__main__":
    unittest.main()
