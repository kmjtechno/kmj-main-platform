"""Behavioral + contract tests: exact recovery script and read-only readiness doctor."""
from __future__ import annotations

import hashlib
import importlib.util
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
from pathlib import Path

REPO = Path(__file__).resolve().parents[1]
DOCTOR = REPO / "scripts/operations/main-platform-release-readiness-doctor.py"
RECOVERY = REPO / "scripts/operations/prepare-main-platform-local-recovery-exact.sh"

spec = importlib.util.spec_from_file_location("kmj_release_readiness_doctor", DOCTOR)
doctor = importlib.util.module_from_spec(spec)
sys.modules["kmj_release_readiness_doctor"] = doctor
spec.loader.exec_module(doctor)


def git(cwd: Path, *args: str) -> str:
    env = {"PATH": "/usr/bin:/bin", "HOME": str(cwd), "GIT_CONFIG_NOSYSTEM": "1"}
    return subprocess.run(["git", "-C", str(cwd), *args], check=True,
                          capture_output=True, text=True, env=env).stdout.strip()


class ReadinessDoctorTest(unittest.TestCase):
    def setUp(self) -> None:
        self.tmp = tempfile.TemporaryDirectory()
        base = Path(self.tmp.name)
        self.paths = doctor.Paths(
            root=base / "home",
            approval=base / "etc/approval.json",
            backups=base / "backups",
            controller=base / "libexec/activate.py",
            unit=base / "systemd/release.service",
        )
        releases = self.paths.root / "releases"
        (releases / "platform-aaaaaaaaaaaa").mkdir(parents=True)
        os.symlink("releases/platform-aaaaaaaaaaaa", self.paths.root / "current")
        # Real git candidate with the required built artifacts committed.
        work = base / "work"
        work.mkdir()
        git(work, "init", "-q")
        git(work, "config", "user.email", "t@example.invalid")
        git(work, "config", "user.name", "t")
        for item in (*doctor.ARTIFACTS, *doctor.UI_BUNDLE_FILES):
            file = work / item
            file.parent.mkdir(parents=True, exist_ok=True)
            file.write_text("x")
        build = work / "apps/platform/public/build"
        (build / "assets").mkdir(parents=True, exist_ok=True)
        (build / "assets/codebridge-workspace-test.js").write_text("/* built */")
        (build / "manifest.json").write_text(json.dumps({
            doctor.UI_BUNDLE_PAGE: {"file": "assets/codebridge-workspace-test.js"}
        }))
        (work / ".gitignore").write_text("apps/platform/.env\n")
        git(work, "add", "-A")
        git(work, "commit", "-q", "-m", "c")
        self.sha = git(work, "rev-parse", "HEAD")
        self.candidate = releases / f"platform-{self.sha[:12]}"
        os.rename(work, self.candidate)
        for path in (self.paths.approval, self.paths.controller, self.paths.unit):
            path.parent.mkdir(parents=True, exist_ok=True)
        self.paths.backups.mkdir()
        self.paths.controller.write_text("#")
        self.env = self.candidate / "apps/platform/.env"
        self.paths.unit.write_text("[Unit]")
        # Logic fixtures use harmless local Git; production's real credential
        # resolver is covered separately without loosening its root guard.
        def fixture_git(tree, *args):
            try:
                return git(tree, *args)
            except subprocess.SubprocessError:
                return None
        self.git_patch = patch.object(doctor, "_git", side_effect=fixture_git)
        self.git_patch.start()

    def tearDown(self) -> None:
        self.git_patch.stop()
        self.tmp.cleanup()

    def write_backup(self, current="platform-aaaaaaaaaaaa", corrupt=False) -> None:
        archive = self.paths.backups / f"pre-deploy-{self.sha[:12]}.tar.gz"
        archive.write_bytes(b"bundle")
        digest = hashlib.sha256(b"bundle" if not corrupt else b"other").hexdigest()
        (self.paths.backups / f"pre-deploy-{self.sha[:12]}.json").write_text(json.dumps(
            {"approvedSha": self.sha, "currentRelease": current, "backupSha256": digest}))
        for item in self.paths.backups.iterdir():
            item.chmod(0o600)

    def write_approval(self, **overrides) -> None:
        data = {"approvedSha": self.sha, "expectedCurrentRelease": "platform-aaaaaaaaaaaa",
                "backupVerified": True, "rollbackVerified": True, **overrides}
        self.paths.approval.write_text(json.dumps(data))
        self.paths.approval.chmod(0o600)

    def materialize(self) -> None:
        self.env.write_text("APP_KEY=test")
        self.env.chmod(0o600)

    def run_doctor(self):
        return doctor.evaluate(self.sha, self.paths, require_root=False)

    def test_missing_workspace_source_is_not_ui_release_ready(self) -> None:
        target = self.candidate / doctor.UI_BUNDLE_FILES[0]
        target.unlink()
        self.assertEqual(doctor._ui_bundle_state(self.candidate), "SOURCE_MISSING")

    def test_workspace_chunk_missing_or_untrusted_manifest_fails_closed(self) -> None:
        build = self.candidate / "apps/platform/public/build"
        payload = json.loads((build / "manifest.json").read_text())
        asset = build / payload[doctor.UI_BUNDLE_PAGE]["file"]
        asset.unlink()
        self.assertEqual(doctor._ui_bundle_state(self.candidate), "CHUNK_MISSING")
        asset.write_text("/* built */")
        (build / "manifest.json").write_text("{}")
        self.assertEqual(doctor._ui_bundle_state(self.candidate), "CHUNK_NOT_IN_MANIFEST")
        (build / "manifest.json").write_text(json.dumps({
            doctor.UI_BUNDLE_PAGE: {"file": "../../etc/passwd"}
        }))
        self.assertEqual(doctor._ui_bundle_state(self.candidate), "CHUNK_PATH_UNSAFE")

    def test_bundle_auditor_detects_old_ui_without_crediting_compilation(self) -> None:
        self.assertEqual(doctor._ui_bundle_state(self.candidate), "PASS")
        (self.candidate / doctor.UI_BUNDLE_FILES[2]).unlink()
        self.assertNotEqual(doctor._ui_bundle_state(self.candidate), "PASS")

    def test_symlinked_compilation_directory_fails_closed(self) -> None:
        public = self.candidate / "apps/platform/public"
        build = public / "build"
        real = public / "outside-build"
        build.rename(real)
        build.symlink_to(real, target_is_directory=True)
        self.assertEqual(doctor._ui_bundle_state(self.candidate), "BUILD_PATH_UNSAFE")

    def test_symlinked_ui_source_parent_fails_closed(self) -> None:
        services = self.candidate / "apps/platform/resources/js/pages/services"
        saved = services.with_name("services-real")
        services.rename(saved)
        services.symlink_to(saved, target_is_directory=True)
        self.assertEqual(doctor._ui_bundle_state(self.candidate), "SOURCE_UNSAFE")

    def test_fully_prepared_release_is_ready(self) -> None:
        self.materialize()
        self.write_backup()
        self.write_approval()
        lines, blockers = self.run_doctor()
        self.assertEqual(blockers, [], lines)
        self.assertIn("RELEASE_READINESS=READY_TO_ACTIVATE", lines)
        self.assertIn("PRODUCTION_CHANGED=NO", lines)

    def test_stale_approval_like_live_kmj_elite_is_reported(self) -> None:
        self.materialize()
        self.write_backup()
        self.write_approval(expectedCurrentRelease="platform-bbbbbbbbbbbb")
        _, blockers = self.run_doctor()
        self.assertEqual(blockers, ["APPROVAL_STALE_EXPECTED_CURRENT"])

    def test_missing_owner_artifacts_are_all_listed(self) -> None:
        _, blockers = self.run_doctor()
        self.assertIn("BACKUP_WITNESS_MISSING", blockers)
        self.assertIn("APPROVAL_MISSING", blockers)

    def test_flags_false_and_checksum_mismatch_block(self) -> None:
        self.materialize()
        self.write_backup(corrupt=True)
        self.write_approval(rollbackVerified=False)
        _, blockers = self.run_doctor()
        self.assertIn("BACKUP_CHECKSUM_MISMATCH", blockers)
        self.assertIn("APPROVAL_FLAGS_NOT_TRUE", blockers)

    def test_witness_for_other_current_release_blocks(self) -> None:
        self.materialize()
        self.write_backup(current="platform-cccccccccccc")
        self.write_approval()
        _, blockers = self.run_doctor()
        self.assertEqual(blockers, ["BACKUP_WITNESS_MISMATCH"])

    def test_dirty_candidate_blocks(self) -> None:
        self.materialize()
        self.write_backup()
        self.write_approval()
        (self.candidate / "apps/platform/untracked.txt").write_text("x")
        _, blockers = self.run_doctor()
        self.assertEqual(blockers, ["CANDIDATE_DIRTY"])

    def prepare_tracked_shared_storage_fixture(self) -> Path:
        # Reproduce the real KMJ b07 layout: tracked .gitignore files under a
        # mutable storage directory that must become one exact shared symlink.
        storage = self.candidate / "apps/platform/storage"
        tracked = storage / "app/.gitignore"
        tracked.parent.mkdir(parents=True)
        tracked.write_text("# tracked placeholder\n")
        git(self.candidate, "add", "apps/platform/storage/app/.gitignore")
        git(self.candidate, "commit", "-q", "-m", "tracked storage placeholder")
        self.sha = git(self.candidate, "rev-parse", "HEAD")
        target = self.candidate.parent / f"platform-{self.sha[:12]}"
        self.candidate.rename(target)
        self.candidate = target
        self.env = target / "apps/platform/.env"
        storage = target / "apps/platform/storage"
        shared = self.paths.root / "shared/storage"
        shared.parent.mkdir()
        shutil.copytree(storage, shared)
        shutil.rmtree(storage)
        storage.symlink_to(shared, target_is_directory=True)
        live = self.paths.root / "releases/platform-aaaaaaaaaaaa/apps/platform/storage"
        live.parent.mkdir(parents=True)
        live.symlink_to(shared, target_is_directory=True)
        self.assertIn("D apps/platform/storage/app/.gitignore",
                      git(self.candidate, "status", "--porcelain"))
        return live

    def test_exact_attested_storage_symlink_preserves_clean_source(self) -> None:
        self.prepare_tracked_shared_storage_fixture()
        self.materialize()
        self.write_backup()
        self.write_approval()
        lines, blockers = self.run_doctor()
        self.assertEqual(blockers, [], lines)
        self.assertIn("CANDIDATE=PASS", lines)

    def test_unverified_live_storage_symlink_never_gets_git_exemption(self) -> None:
        live = self.prepare_tracked_shared_storage_fixture()
        live.unlink()
        live.symlink_to(self.paths.root / "releases/platform-aaaaaaaaaaaa")
        self.materialize()
        self.write_backup()
        self.write_approval()
        lines, blockers = self.run_doctor()
        self.assertIn("CANDIDATE_STORAGE_LINK_UNVERIFIED", blockers)
        self.assertNotIn("RELEASE_READINESS=READY_TO_ACTIVATE", lines)

    def test_unverified_preserved_storage_snapshot_blocks(self) -> None:
        self.prepare_tracked_shared_storage_fixture()
        snapshot = self.candidate / "apps/platform/storage.pre-shared-20261105T091800Z"
        (snapshot / "app").mkdir(parents=True)
        (snapshot / "app/.gitignore").write_text("*\n!.gitignore\n")
        self.assertEqual(doctor._candidate_git_state(self.candidate, self.paths), "SNAPSHOT_ATTESTATION_BLOCKED")

    def test_snapshot_source_helper_replaces_all_preceding_git(self) -> None:
        self.prepare_tracked_shared_storage_fixture()
        (self.candidate / "apps/platform/storage.pre-shared-20261105T091800Z").mkdir()
        self.materialize()
        self.write_backup()
        self.write_approval()
        with patch.object(doctor, "_snapshot_source_state", return_value="PASS") as helper, \
             patch.object(doctor, "_git", side_effect=AssertionError("root Git must not precede helper")):
            lines, blockers = self.run_doctor()
        helper.assert_called_once_with(self.candidate, self.paths, self.sha)
        self.assertEqual(blockers, [], lines)

    def test_snapshot_helper_dependency_missing_blocks(self) -> None:
        self.prepare_tracked_shared_storage_fixture()
        (self.candidate / "apps/platform/storage.pre-shared-20261105T091800Z").mkdir()
        with patch.object(doctor.os, "geteuid", return_value=0), \
             patch.object(doctor, "_protected_snapshot_code", side_effect=FileNotFoundError("not installed")):
            self.assertEqual(doctor._candidate_git_state(self.candidate, self.paths, self.sha), "SNAPSHOT_ATTESTATION_BLOCKED")

    def test_snapshot_delegates_exact_values_to_pinned_helper(self) -> None:
        self.prepare_tracked_shared_storage_fixture()
        name = "storage.pre-shared-20261105T091800Z"
        (self.candidate / "apps/platform" / name).mkdir()
        expected = dict(release_root=str(self.candidate), app_dir=str(self.candidate / "apps/platform"),
                        expected_sha=self.sha, shared_dir=str(self.paths.root / "shared/storage"), snapshot_name=name,
                        state_dir=str(self.paths.snapshot_state), scanner_path=str(self.paths.snapshot_scanner))
        raw = ("def check_source(**kw):\n    assert kw == " + repr(expected) +
               "\n    return " + repr("apps/platform/" + name + "/") + "\n").encode()
        with patch.object(doctor.os, "geteuid", return_value=0), \
             patch.object(doctor, "_protected_snapshot_code", side_effect=[raw, b"scanner"]) as read:
            self.assertEqual(doctor._candidate_git_state(self.candidate, self.paths, self.sha), "PASS")
        self.assertEqual(read.call_args_list[0].args, (self.paths.snapshot_helper, doctor.SNAPSHOT_HELPER_SHA256))
        self.assertEqual(read.call_args_list[1].args, (self.paths.snapshot_scanner, doctor.SNAPSHOT_SCANNER_SHA256))

    def test_snapshot_helper_block_preserves_readiness_block(self) -> None:
        self.prepare_tracked_shared_storage_fixture()
        (self.candidate / "apps/platform/storage.pre-shared-20261105T091800Z").mkdir()
        self.materialize()
        self.write_backup()
        self.write_approval()
        with patch.object(doctor, "_snapshot_source_state", return_value="SNAPSHOT_ATTESTATION_BLOCKED"):
            lines, blockers = self.run_doctor()
        self.assertIn("CANDIDATE_SNAPSHOT_ATTESTATION_BLOCKED", blockers)
        self.assertNotIn("RELEASE_READINESS=READY_TO_ACTIVATE", lines)

    def test_production_plain_candidate_still_requires_protected_helper(self) -> None:
        with patch.object(doctor, "_snapshot_source_state", return_value="PASS") as helper, \
             patch.object(doctor, "_git", side_effect=AssertionError("production Git belongs to helper")):
            self.assertEqual(doctor._candidate_git_state(self.candidate, self.paths, self.sha, require_protected=True), "PASS")
        helper.assert_called_once_with(self.candidate, self.paths, self.sha)

    def test_advisory_ignored_snapshot_cannot_skip_head_check_for_physical_storage(self) -> None:
        (self.candidate / "apps/platform/storage").mkdir()
        name = "storage.pre-shared-20261105T091800Z"
        (self.candidate / "apps/platform" / name).mkdir()
        (self.candidate / ".git/info/exclude").write_text("apps/platform/" + name + "/\n")
        original = self.sha
        git(self.candidate, "commit", "--allow-empty", "-qm", "different actual HEAD")
        self.assertNotEqual(git(self.candidate, "rev-parse", "HEAD"), original)
        self.assertEqual(git(self.candidate, "status", "--porcelain"), "")
        self.materialize()
        self.write_backup()
        self.write_approval()
        lines, blockers = self.run_doctor()
        self.assertIn("CANDIDATE=SHA_MISMATCH", lines)
        self.assertIn("CANDIDATE_SHA_MISMATCH", blockers)
        self.assertNotIn("CANDIDATE=PASS", lines)

    def test_plain_candidate_protected_helper_checks_all_source(self) -> None:
        # Compile only this test stub; verify the consumer delegates identity and
        # source bytes without adding any snapshot exemption for ordinary trees.
        raw = b'''
from pathlib import Path
import os
def canonical(p): return Path(p)
def open_dir(p): return os.open(p, os.O_RDONLY | os.O_DIRECTORY)
def git_identity(candidate, sha):
    assert len(sha) == 40
def git_read(candidate, *args, **kw):
    assert args == ("status", "--porcelain=v1", "-z", "--untracked-files=all")
    assert kw == {"text": False}
    return b"?? unrelated\\0"
'''
        with patch.object(doctor.os, "geteuid", return_value=0), \
             patch.object(doctor, "_protected_snapshot_code", side_effect=[raw, b"scanner"]):
            self.assertEqual(doctor._snapshot_source_state(self.candidate, self.paths, self.sha), "DIRTY")

    def test_root_git_fallback_drops_all_privileges(self) -> None:
        from types import SimpleNamespace
        from unittest.mock import MagicMock
        tree = MagicMock()
        tree.stat.return_value = SimpleNamespace(st_uid=12345)
        account = SimpleNamespace(pw_uid=12345, pw_gid=12346)
        self.git_patch.stop()
        with patch.object(doctor.os, "geteuid", return_value=0), \
             patch.object(doctor.pwd, "getpwnam", return_value=account), \
             patch.object(doctor.subprocess, "run", return_value=SimpleNamespace(returncode=0, stdout="")) as run:
            self.assertEqual(doctor._git(tree, "status", "--porcelain"), "")
        self.assertEqual(run.call_args.kwargs["user"], 12345)
        self.assertEqual(run.call_args.kwargs["group"], 12346)
        self.assertEqual(run.call_args.kwargs["extra_groups"], [])
        self.assertIs(run.call_args.kwargs["preexec_fn"], doctor._no_new_privileges)

    def test_root_git_rejects_missing_service_account(self) -> None:
        self.git_patch.stop()
        with patch.object(doctor.os, "geteuid", return_value=0), \
             patch.object(doctor.pwd, "getpwnam", side_effect=KeyError("kmjprod")), \
             patch.object(doctor.subprocess, "run", side_effect=AssertionError("must not run Git")):
            self.assertIsNone(doctor._git(self.candidate, "status"))

    def test_unrelated_dirty_file_blocks_even_with_attested_storage(self) -> None:
        self.prepare_tracked_shared_storage_fixture()
        self.materialize()
        self.write_backup()
        self.write_approval()
        (self.candidate / "apps/platform/extra-source").write_text("untracked")
        _, blockers = self.run_doctor()
        self.assertIn("CANDIDATE_DIRTY", blockers)

    def test_unmaterialized_candidate_blocks_before_health_rollback(self) -> None:
        self.write_backup()
        self.write_approval()
        _, blockers = self.run_doctor()
        self.assertEqual(blockers, ["CANDIDATE_RUNTIME_ENV_MISSING"])

    def test_writable_approval_blocks(self) -> None:
        self.materialize()
        self.write_backup()
        self.write_approval()
        self.paths.approval.chmod(0o666)
        _, blockers = self.run_doctor()
        self.assertEqual(blockers, ["APPROVAL_GROUP_OR_WORLD_WRITABLE"])

    def test_duplicate_protected_backup_witness_fails_closed(self) -> None:
        self.materialize()
        self.write_backup()
        self.write_approval()
        witness = self.paths.backups / f"pre-deploy-{self.sha[:12]}.json"
        data = witness.read_text()
        witness.write_text(data.replace('"approvedSha":', '"approvedSha": "forged", "approvedSha":', 1))
        witness.chmod(0o600)
        lines, blockers = self.run_doctor()
        self.assertIn("BACKUP_WITNESS_MISMATCH", blockers)
        self.assertNotIn("RELEASE_READINESS=READY_TO_ACTIVATE", lines)

    def test_duplicate_or_nonfinite_approval_fails_closed(self) -> None:
        self.materialize()
        self.write_backup()
        self.write_approval()
        valid = self.paths.approval.read_text()
        cases = (
            valid.replace('"backupVerified":', '"backupVerified": false, "backupVerified":', 1),
            valid.replace('"rollbackVerified": true', '"rollbackVerified": NaN'),
            valid.replace('"rollbackVerified": true', '"rollbackVerified": Infinity'),
        )
        for payload in cases:
            with self.subTest(payload=payload):
                self.paths.approval.write_text(payload)
                self.paths.approval.chmod(0o600)
                lines, blockers = self.run_doctor()
                self.assertIn("APPROVAL_SCHEMA_INVALID", blockers)
                self.assertNotIn("RELEASE_READINESS=READY_TO_ACTIVATE", lines)

    def test_protected_json_overflow_exponents_fail_closed(self) -> None:
        self.write_approval()
        for payload in ('{"number":1e999}', '{"number":-1e999}',
                        '{"nested":{"number":1e999}}'):
            with self.subTest(payload=payload):
                self.paths.approval.write_text(payload)
                self.paths.approval.chmod(0o600)
                self.assertIsNone(doctor._load_protected_json(
                    self.paths.approval, False))

    def test_protected_json_symlink_swap_after_precheck_is_denied(self) -> None:
        from unittest.mock import patch

        self.write_approval()
        self.assertIsNone(doctor._protected(self.paths.approval, False))
        replacement = self.paths.approval.with_name("swapped.json")
        original_open = os.open

        def swap_at_open(path, *args, **kwargs):
            if Path(path) == self.paths.approval:
                os.rename(self.paths.approval, replacement)
                os.symlink(replacement, self.paths.approval)
            return original_open(path, *args, **kwargs)

        with patch.object(doctor.os, "open", side_effect=swap_at_open):
            self.assertIsNone(doctor._load_protected_json(self.paths.approval, False))

    def test_protected_json_same_inode_change_after_fd_stat_is_denied(self) -> None:
        from unittest.mock import patch

        self.write_approval()
        original_lstat = os.lstat
        calls = 0

        def mutate_before_final_lstat(path, *args, **kwargs):
            nonlocal calls
            if Path(path) == self.paths.approval:
                calls += 1
                if calls == 2:
                    # The file remains the same inode but changes after
                    # fstat(fd); checking only dev/inode at the path misses it.
                    current = self.paths.approval.read_text()
                    self.assertIn('"rollbackVerified": true', current)
                    self.paths.approval.write_text(
                        current.replace('"rollbackVerified": true',
                                        '"rollbackVerified": false'))
            return original_lstat(path, *args, **kwargs)

        with patch.object(doctor.os, "lstat", side_effect=mutate_before_final_lstat):
            self.assertIsNone(doctor._load_protected_json(self.paths.approval, False))
        self.assertEqual(calls, 2)

    def test_nginx_unreadable_public_blocks_like_live_rollback(self) -> None:
        self.materialize()
        self.write_backup()
        self.write_approval()
        _, blockers = doctor.evaluate(self.sha, self.paths, False, web_read=lambda p: False)
        self.assertEqual(blockers, ["CANDIDATE_NGINX_UNREADABLE"])
        _, blockers = doctor.evaluate(self.sha, self.paths, False, web_read=lambda p: True)
        self.assertEqual(blockers, ["CANDIDATE_NGINX_ENV_EXPOSED"])
        lines, blockers = doctor.evaluate(
            self.sha, self.paths, False, web_read=lambda p: not str(p).endswith(".env"))
        self.assertEqual(blockers, [])
        self.assertIn("CANDIDATE_NGINX_ACCESS=PASS", lines)

    def test_already_live_and_invalid_target(self) -> None:
        os.unlink(self.paths.root / "current")
        os.symlink(f"releases/platform-{self.sha[:12]}", self.paths.root / "current")
        lines, blockers = self.run_doctor()
        self.assertEqual(blockers, [])
        self.assertIn("RELEASE_READINESS=ALREADY_LIVE", lines)
        self.assertEqual(doctor.evaluate("nope", self.paths, False)[1], ["TARGET_SHA_INVALID"])

    def test_doctor_source_never_mutates_production(self) -> None:
        source = DOCTOR.read_text()
        for forbidden in ("os.replace", "os.symlink", "systemctl", ".write_text", "open(\"w",
                          "unlink", "rmtree", "chmod", "chown"):
            self.assertNotIn(forbidden, source, forbidden)


MATERIALIZE = REPO / "scripts/operations/materialize-main-platform-candidate-runtime.sh"


class MaterializeContractTest(unittest.TestCase):
    source = MATERIALIZE.read_text()

    def test_privileged_bootstrap_rejects_inherited_shell_hooks(self) -> None:
        self.assertTrue(self.source.startswith("#!/bin/bash -p\n"))
        self.assertIn("export PATH=/usr/sbin:/usr/bin:/sbin:/bin", self.source)
        self.assertIn("unset BASH_ENV ENV CDPATH", self.source)
        self.assertIn("fail PRIVILEGED_BASH_REQUIRED", self.source)
        with tempfile.TemporaryDirectory() as tmp:
            marker = Path(tmp) / "injected"
            hook = Path(tmp) / "hook.sh"
            hook.write_text(f"touch {marker}\n")
            fake_bash = Path(tmp) / "bash"
            fake_bash.write_text(f"#!/bin/sh\ntouch {marker}\nexit 99\n")
            fake_bash.chmod(0o755)
            env = os.environ.copy()
            env.update({"PATH": f"{tmp}:/usr/bin:/bin", "BASH_ENV": str(hook)})
            direct = subprocess.run([str(MATERIALIZE)], env=env,
                                    capture_output=True, text=True)
            self.assertEqual(direct.returncode, 2, direct.stderr)
            self.assertIn("EXACT_SHA_AND_CURRENT_RELEASE_REQUIRED", direct.stdout)
            self.assertFalse(marker.exists(), "privileged shebang must ignore PATH and BASH_ENV")
            plain = subprocess.run(["/bin/bash", str(MATERIALIZE)],
                                   env={"PATH": "/usr/bin:/bin"},
                                   capture_output=True, text=True)
            self.assertEqual(plain.returncode, 2)
            self.assertIn("PRIVILEGED_BASH_REQUIRED", plain.stdout)


    def test_argument_guards_run_before_host_access(self) -> None:
        sha = "8e1a4973204e58050c794eec1ec3b8178b15dd33"
        for args, code in {
            (): "EXACT_SHA_AND_CURRENT_RELEASE_REQUIRED",
            ("x", "platform-8070dad72c55"): "EXACT_SHA_REQUIRED",
            (sha, "live"): "EXPECTED_CURRENT_RELEASE_INVALID",
            (sha, "platform-8e1a4973204e"): "TARGET_ALREADY_CURRENT",
            (sha, "platform-8070dad72c55"): "WRONG_HOST",
        }.items():
            result = subprocess.run(["/bin/bash", "-p", str(MATERIALIZE), *args], capture_output=True, text=True)
            self.assertEqual(result.returncode, 2)
            self.assertIn("KMJ_MATERIALIZE=BLOCKED " + code, result.stdout)

    def test_materializer_requires_real_shared_storage_not_copy(self) -> None:
        # The CodeBridge production controller accepts only one persistent
        # storage path OUTSIDE release dirs and byte-identical runtime config.
        required = (
            'readonly SHARED="$ROOT/shared/storage"',
            'fail LIVE_STORAGE_NOT_SHARED',
            'fail CANDIDATE_STORAGE_NOT_SHARED',
            'fail SHARED_STORAGE_MOVING_TARGET',
            'status STORAGE_MODE VERIFIED_SHARED',
            "KMJ_MATERIALIZE_SHARED=PASS",
            "STORAGE_WRITER_QUIESCENCE NOT_ATTESTED",
            'status RUNTIME_ENV BYTE_IDENTICAL',
            'fail ENV_SHA_MISMATCH',
            'install -o kmjprod -g kmjprod -m 0600 "$LIVE_APP/.env" "$CAND_APP/.env"',
            'setfacl -R -m \'u:www-data:rX\'',
            "NGINX_PRIVATE_ENV_EXPOSED",
            "PRODUCTION_SWITCH NOT_ATTEMPTED",
            "CANDIDATE_DIRTY_AFTER",
            "flock -n 9",
        )
        for token in required:
            self.assertIn(token, self.source, token)
        forbidden = (
            'cp -a --no-clobber',
            'PINNED_IN_CANDIDATE_ONLY',
            '>>"$CAND_APP/.env"',
            'STORAGE_PARITY_MISMATCH',
            'SOURCE_STORAGE_CHANGED_DURING_COPY',
            "artisan migrate",
            "systemctl",
            "mv ",
            "rm -",
            "ln -sfn",
            '>>"$LIVE_APP',
            'main-platform-production-release.json',
            "backupVerified",
            "psql",
            "pg_dump",
            "sed -i",
        )
        for token in forbidden:
            self.assertNotIn(token, self.source, token)

    def test_no_upload_copy_and_explicit_preflight_before_sandbox(self) -> None:
        self.assertLess(self.source.index('fail LIVE_STORAGE_NOT_SHARED'),
                        self.source.index('systemd-run --quiet'))
        self.assertLess(self.source.index('fail CANDIDATE_STORAGE_NOT_SHARED'),
                        self.source.index('systemd-run --quiet'))
        self.assertNotIn('cp -a --no-clobber', self.source)
        self.assertIn(":(literal,exclude)apps/platform/storage", self.source)


class SnapshotMaterializerBoundaryTest(unittest.TestCase):
    def setUp(self):
        self.source = (REPO / "scripts/operations/materialize-main-platform-candidate-runtime.sh").read_text()
        self.parser = re.search(r"/usr/bin/python3 -I -B -c '\n(.*?)\n' \"\$ATTESTED_SNAPSHOT\"", self.source, re.S).group(1)
        self.allowed = "apps/platform/storage.pre-shared-20261105T091800Z/"

    def parse(self, raw, allowed=None):
        return subprocess.run([sys.executable, "-I", "-B", "-c", self.parser,
                               self.allowed if allowed is None else allowed], input=raw, capture_output=True).returncode

    def test_child_allows_only_exact_attested_untracked_directory(self):
        self.assertEqual(self.parse(b"?? " + self.allowed.encode() + b"app/file\0"), 0)
        self.assertEqual(self.parse(b""), 0)
        for raw in (b" M source.py\0", b"?? other\0", b"?? " + self.allowed[:-1].encode() + b"-other/x\0",
                    b" M " + self.allowed.encode() + b"file\0", b"?? " + self.allowed.encode() + b"../source.py\0"):
            self.assertNotEqual(self.parse(raw), 0, raw)

    def test_no_snapshot_argument_never_grants_untracked_exemption(self):
        self.assertEqual(self.parse(b"", allowed=""), 0)
        self.assertNotEqual(self.parse(b"?? source.py\0", allowed=""), 0)
        self.assertNotEqual(self.parse(b"?? " + self.allowed.encode() + b"file\0", allowed=""), 0)

    def test_newline_and_rename_records_cannot_bypass_child(self):
        for raw in (b"?? other\n?? " + self.allowed.encode() + b"file\0",
                    b"R  destination\0?? " + self.allowed.encode() + b"file\0", b"?? file", b"R  destination\0"):
            self.assertNotEqual(self.parse(raw), 0, raw)

    def test_root_attestation_brackets_child_and_is_not_readonly_assignment(self):
        before = self.source.index('ATTESTED_SNAPSHOT="$(root_source_attestation)" || fail')
        child = self.source.index('systemd-run --quiet')
        child_end = self.source.index('\nKMJ_UNPRIVILEGED_MATERIALIZE\n')
        after = self.source.index('snapshot_after="$(root_source_attestation)" || fail')
        self.assertLess(before, child)
        self.assertLess(child_end, after)
        self.assertLess(after, self.source.index('echo "KMJ_MATERIALIZE=PASS"'))
        self.assertNotIn('readonly ATTESTED_SNAPSHOT="$(' , self.source)
        self.assertIn('"$ORIGIN_LINE" "$ATTESTED_SNAPSHOT"', self.source)

    def test_root_dependencies_are_exact_private_bytes_and_no_root_git(self):
        outer = self.source.split("<<'KMJ_UNPRIVILEGED_MATERIALIZE'", 1)[0]
        self.assertNotIn("git_as", outer)
        for token in (doctor.SNAPSHOT_HELPER_SHA256, doctor.SNAPSHOT_SCANNER_SHA256,
                      "os.O_NOFOLLOW", "s.st_nlink != 1", "s.st_uid != 0", "s.st_mode & 0o022",
                      "exec(compile(raw", 'module.check_source(', 'module.git_identity(candidate, sha)',
                      'module.git_read(candidate, "status"', '/usr/bin/python3 -I -B -'):
            self.assertIn(token, outer)


class ExactRecoveryContractTest(unittest.TestCase):
    source = RECOVERY.read_text()

    def run_script(self, *args: str) -> subprocess.CompletedProcess:
        return subprocess.run(["bash", str(RECOVERY), *args], capture_output=True, text=True)

    def test_requires_exact_owner_inputs_before_any_host_action(self) -> None:
        sha = "8e1a4973204e58050c794eec1ec3b8178b15dd33"
        cases = {
            (): "EXACT_SHA_AND_CURRENT_RELEASE_REQUIRED",
            ("main", "platform-8070dad72c55"): "EXACT_SHA_REQUIRED",
            (sha, "current"): "EXPECTED_CURRENT_RELEASE_INVALID",
            (sha, "platform-8e1a4973204e"): "TARGET_ALREADY_CURRENT",
        }
        for args, code in cases.items():
            result = self.run_script(*args)
            self.assertEqual(result.returncode, 2)
            self.assertIn("KMJ_LOCAL_RECOVERY=BLOCKED " + code, result.stdout)

    def test_no_hardcoded_release_and_same_safety_contract(self) -> None:
        for stale in ("8070dad72c55", "54142f844c0b"):
            self.assertNotIn(stale, self.source)
        for token in ('[[ "$OLD_NAME" == "$EXPECTED_CURRENT" ]]', "--auth-host=reject",
                      "listen_addresses=''", "--exit-on-error", "O_EXCL", "O_NOFOLLOW",
                      "OFFSITE_INDEPENDENT_RESTORE NOT_VERIFIED", "ROLLBACK_DRILL NOT_VERIFIED",
                      "PRODUCTION_SWITCH NOT_ATTEMPTED", "APPROVAL_UPDATED NO"):
            self.assertIn(token, self.source)
        for forbidden in ("systemctl restart", "systemctl reload", "artisan migrate", "ln -s",
                          "git reset", "backupVerified", "rollbackVerified",
                          "/etc/kmj-codebridge/main-platform-production-release.json"):
            self.assertNotIn(forbidden, self.source)
        # Scratch-only upload restores may create O_EXCL files *before* the
        # PostgreSQL drill; the immutable backup WITNESS must publish later.
        self.assertLess(self.source.index("LOCAL_DISPOSABLE_POSTGRES_RESTORE PASS"),
                        self.source.index("fd = os.open(archive, os.O_WRONLY | os.O_CREAT | os.O_EXCL"))
        self.assertIn("LOCAL_STORAGE_SCRATCH_RESTORE=PASS_PRIVATE_ONLY", self.source)



STORAGE_VERIFIER = REPO / "scripts/operations/verify-main-platform-storage-manifest.py"
storage_spec = importlib.util.spec_from_file_location("kmj_storage_manifest", STORAGE_VERIFIER)
storage_manifest = importlib.util.module_from_spec(storage_spec)
sys.modules["kmj_storage_manifest"] = storage_manifest
storage_spec.loader.exec_module(storage_manifest)


class StorageContentParityTest(unittest.TestCase):
    def setUp(self) -> None:
        self.tmp = tempfile.TemporaryDirectory()
        root = Path(self.tmp.name)
        self.source = root / "source"
        self.copy = root / "copy"
        self.source.mkdir()
        (self.source / "artwork.bin").write_bytes(b"ABCD")
        (self.source / "sub").mkdir()
        (self.source / "sub/data.txt").write_bytes(b"one")
        (self.source / ".gitignore").write_text("old placeholder")
        os.symlink("../artwork.bin", self.source / "sub/artwork-link")
        shutil.copytree(self.source, self.copy, symlinks=True, copy_function=shutil.copy2)

    def tearDown(self) -> None:
        self.tmp.cleanup()

    def manifests(self):
        return storage_manifest.inventory(self.source), storage_manifest.inventory(self.copy)

    def test_identical_file_bytes_metadata_and_raw_symlinks_match(self) -> None:
        left, right = self.manifests()
        self.assertEqual(left, right)
        self.assertEqual(left["regular"], 2)
        self.assertEqual(left["symlinks"], 1)
        self.assertEqual(len(left["sha256"]), 64)

    def test_equal_size_different_content_is_rejected(self) -> None:
        (self.copy / "artwork.bin").write_bytes(b"WXYZ")
        left, right = self.manifests()
        self.assertNotEqual(left["sha256"], right["sha256"])

    def test_raw_symlink_retarget_is_rejected_without_following_it(self) -> None:
        link = self.copy / "sub/artwork-link"
        link.unlink()
        os.symlink("/etc/passwd", link)
        left, right = self.manifests()
        self.assertNotEqual(left["sha256"], right["sha256"])

    def test_metadata_drift_is_rejected(self) -> None:
        (self.copy / "artwork.bin").chmod(0o600)
        self.assertNotEqual(*self.manifests())

    def test_regular_gitignore_placeholder_is_excluded(self) -> None:
        (self.copy / ".gitignore").write_text("new placeholder")
        self.assertEqual(*self.manifests())

    def test_special_files_and_symlinked_roots_fail_closed(self) -> None:
        os.mkfifo(self.source / "unexpected.pipe")
        with self.assertRaisesRegex(ValueError, "UNSUPPORTED_STORAGE_ENTRY"):
            storage_manifest.inventory(self.source)
        with self.assertRaisesRegex(ValueError, "STORAGE_ROOT_NOT_REAL_DIRECTORY"):
            storage_manifest.inventory(self.copy / "sub/artwork-link")

    def test_materialize_uses_stable_shared_storage_with_no_quiescence_claim(self) -> None:
        source = MATERIALIZE.read_text()
        for token in ("source_before=", "source_after=",
                      "SHARED_STORAGE_MOVING_TARGET",
                      "STORAGE_MODE VERIFIED_SHARED",
                      "STORAGE_WRITER_QUIESCENCE NOT_ATTESTED"):
            self.assertIn(token, source)
        self.assertNotIn("candidate_after=", source)
        self.assertNotIn("STORAGE_PARITY_MISMATCH", source)
        self.assertNotIn("cp -a --no-clobber", source)
        self.assertNotIn("find . -type f ! -name .gitignore", source)



class TrustedMaterializeVerifierTest(unittest.TestCase):
    def test_root_verifier_ignores_candidate_and_python_path_code(self):
        source = MATERIALIZE.read_text()
        self.assertNotIn('"$STORAGE_VERIFIER"', source)
        self.assertIn('/usr/bin/python3 -I -S - "$1"', source)
        begin = source.index("storage_manifest() {")
        marker = "KMJ_STORAGE_MANIFEST_PY\n}"
        end = source.index(marker, begin) + len(marker)
        function = source[begin:end]
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root / "data").mkdir()
            (root / "data/payload").write_bytes(b"actual bytes")
            (root / "hashlib.py").write_text("raise RuntimeError('UNTRUSTED_IMPORT')")
            (root / "sitecustomize.py").write_text("raise RuntimeError('UNTRUSTED_SITE')")
            run = subprocess.run(
                ["/bin/bash", "-c", function + '\n storage_manifest "$1"', "test", str(root / "data")],
                cwd=root, env={**os.environ, "PYTHONPATH": directory},
                capture_output=True, text=True, timeout=15,
            )
            self.assertEqual(run.returncode, 0, run.stderr)
            self.assertEqual(json.loads(run.stdout)["regular"], 1)


class MaterializeWriteBoundaryTest(unittest.TestCase):
    def test_runtime_writes_require_nonroot_private_mount_namespace(self):
        source = MATERIALIZE.read_text()
        boundary = source.index("KMJ_UNPRIVILEGED_MATERIALIZE'")
        self.assertLess(source.index("flock -n 9"), boundary)
        for token in ("-p User=kmjprod", "-p ProtectSystem=strict",
                      '-p "ReadWritePaths=$CAND"', '-p "ReadOnlyPaths=$LIVE_APP"',
                      "-p NoNewPrivileges=yes", "-p PrivateTmp=yes",
                      "SANDBOX_USER_MISMATCH", "export GIT_OPTIONAL_LOCKS=0"):
            self.assertIn(token, source)
        self.assertGreater(source.index('install -o kmjprod'), boundary)
        # Runtime upload copying is forbidden; only byte-identical .env copy and
        # ACL preparation remain inside the nonroot sandbox.
        self.assertNotIn('cp -a --no-clobber', source)
        self.assertGreater(source.index('status STORAGE_MODE VERIFIED_SHARED'), boundary)
        self.assertLess(source.index("KMJ_UNPRIVILEGED_MATERIALIZE\n"), source.index("runuser -u www-data -- test"))
        self.assertNotIn("--system", source)
        self.assertNotIn("sudo", source)


class MaterializePublicLinkTest(unittest.TestCase):
    def test_public_link_creation_works_without_nested_privilege_switch(self):
        source = MATERIALIZE.read_text()
        self.assertNotIn("runuser -u kmjprod -- ln", source)
        command = next(line.strip() for line in source.splitlines() if line.strip().startswith("ln -s "))
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root / "public").mkdir()
            run = subprocess.run(["/bin/bash", "-c", command], env={**os.environ, "CAND_APP": directory}, capture_output=True, text=True)
            self.assertEqual(run.returncode, 0, run.stderr)
            self.assertEqual(os.readlink(root / "public/storage"), "../storage/app/public")


class StorageDirectoryBoundaryTest(unittest.TestCase):
    def test_directory_and_root_access_metadata_changes_digest(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            a = root / "a"
            a.mkdir()
            (a / "sub").mkdir()
            b = root / "b"
            shutil.copytree(a, b, copy_function=shutil.copy2)
            self.assertEqual(storage_manifest.inventory(a), storage_manifest.inventory(b))
            original = (a / "sub").stat().st_mode & 0o777
            (b / "sub").chmod(original ^ 0o077)
            self.assertNotEqual(storage_manifest.inventory(a), storage_manifest.inventory(b))
            (b / "sub").chmod(original)
            b.chmod((a.stat().st_mode & 0o777) ^ 0o077)
            self.assertNotEqual(storage_manifest.inventory(a), storage_manifest.inventory(b))

    def test_directory_swap_to_symlink_is_rejected(self):
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            a = root / "a"
            a.mkdir()
            (a / "sub").mkdir()
            outside = root / "outside"
            outside.mkdir()
            original_open = os.open
            swapped = False
            def racing_open(name, flags, *args, **kwargs):
                nonlocal swapped
                if name == "sub" and kwargs.get("dir_fd") is not None and not swapped:
                    swapped = True
                    (a / "sub").rename(a / "original-sub")
                    (a / "sub").symlink_to(outside, target_is_directory=True)
                return original_open(name, flags, *args, **kwargs)
            with patch.object(storage_manifest.os, "open", side_effect=racing_open):
                with self.assertRaises((OSError, ValueError)):
                    storage_manifest.inventory(a)
            self.assertTrue(swapped)

if __name__ == "__main__":
    unittest.main()
