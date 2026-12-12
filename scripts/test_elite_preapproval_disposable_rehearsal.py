import hashlib
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
from types import SimpleNamespace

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

    def test_prestage_scope_accepts_sealed_inactive_candidate_without_approval(self):
        with tempfile.TemporaryDirectory() as d:
            base = Path(d)
            prod, stage = base / "prod", base / "stage"
            live = prod / "releases" / LIVE
            old_sha = "c" * 40
            old = stage / "releases" / old_sha / "apps/platform"
            new = stage / "releases" / SHA / "apps/platform"
            for app in (live / "apps/platform", old, new):
                app.mkdir(parents=True)
            (stage / "htdocs").mkdir()
            (prod / "current").symlink_to(live)
            pointer = stage / "htdocs/staging.kmjtechno.com"
            pointer.symlink_to(old)
            with patch.object(mod, "ROOT", prod), patch.object(mod, "STAGE", stage), \
                 patch.object(mod, "prestage_seal", return_value="d" * 64) as seal, \
                 patch.object(mod, "protected_json") as approval:
                self.assertEqual(mod.prestage_scope(SHA, LIVE, old_sha),
                                 (live / "apps/platform", new, "d" * 64))
                approval.assert_not_called()
                seal.assert_called_once_with(SHA, stage / "releases" / SHA)
                pointer.unlink()
                pointer.symlink_to(new)
                with self.assertRaisesRegex(ValueError, "STAGING_DRIFT"):
                    mod.prestage_scope(SHA, LIVE, old_sha)

    def test_prestage_seal_requires_exact_refs_and_pinned_digest_program(self):
        runner = b"<<'DIGEST_PY'\nprint('test')\nDIGEST_PY\n"
        pin = hashlib.sha1(b"blob " + str(len(runner)).encode() + b"\0" + runner).hexdigest()
        seal = "d" * 64
        refs = SHA + "\trefs/heads/main\n" + SHA + "\trefs/heads/staging-approved"
        release = Path("/home/kmjstage/releases") / SHA
        with patch.object(mod, "trusted_directory"), \
             patch.object(mod, "STAGE_RUNNER_BLOB", pin), \
             patch.object(mod, "protected_bytes", side_effect=[runner, seal.encode()]), \
             patch.object(mod, "git_output", side_effect=[SHA, "", refs]), \
             patch.object(mod.subprocess, "run", return_value=SimpleNamespace(stdout="OK " + seal)):
            self.assertEqual(mod.prestage_seal(SHA, release), seal)
        with patch.object(mod, "trusted_directory"), \
             patch.object(mod, "git_output", side_effect=[SHA, "", SHA + "\trefs/heads/main"]):
            with self.assertRaisesRegex(ValueError, "PRESTAGE_REMOTE_REF"):
                mod.prestage_seal(SHA, release)
        with patch.object(mod, "trusted_directory"), \
             patch.object(mod, "STAGE_RUNNER_BLOB", pin), \
             patch.object(mod, "protected_bytes", side_effect=[runner, seal.encode()]), \
             patch.object(mod, "git_output", side_effect=[SHA, "", refs]), \
             patch.object(mod.subprocess, "run", return_value=SimpleNamespace(stdout="OK " + "e" * 64)):
            with self.assertRaisesRegex(ValueError, "PRESTAGE_SEAL_MISMATCH"):
                mod.prestage_seal(SHA, release)

    def test_prestage_rejects_same_sha_before_io(self):
        with self.assertRaisesRegex(ValueError, "RELEASE_IDENTITY"):
            mod.prestage_scope(SHA, LIVE, SHA)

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
