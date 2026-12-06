"""Offline adversarial checks for the root-only, read-only one-pass diagnostics."""
import importlib.util
from pathlib import Path
import json
import os
import subprocess
import sys
import unittest
from unittest.mock import patch

SOURCE = Path(__file__).resolve().parents[1] / "scripts/operations/owner-production-gates-onepass-20261103.py"
spec = importlib.util.spec_from_file_location("onepass_owner_release_audit", SOURCE)
audit = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = audit
spec.loader.exec_module(audit)


class OnepassOwnerAuditTests(unittest.TestCase):
    def test_compiles_without_site_path_or_import_side_effects(self):
        p = subprocess.run(
            [sys.executable, "-I", "-S", "-m", "py_compile", str(SOURCE)],
            capture_output=True, text=True, timeout=10,
        )
        self.assertEqual(p.returncode, 0, p.stderr)

    def test_pointer_parsers_reject_unsafe_aliases(self):
        self.assertEqual(
            audit.classify_pointer("releases/platform-574e443a2c75", "production"),
            "platform-574e443a2c75",
        )
        self.assertEqual(
            audit.classify_pointer("/home/kmjprod/releases/platform-574e443a2c75", "production"),
            "platform-574e443a2c75",
        )
        self.assertEqual(
            audit.classify_pointer("../releases/" + "a" * 40 + "/apps/platform", "staging"),
            "a" * 40,
        )
        for value in (
            "../../releases/platform-574e443a2c75",
            "releases/../releases/platform-574e443a2c75",
            "/home/kmjprod/current",
            "releases/platform-574e443a2c75/.",
            "releases/platform-574e443a2c75\nTOKEN=SECRET",
        ):
            with self.subTest(value=value):
                self.assertEqual(audit.classify_pointer(value, "production"),
                                 "NONCANONICAL_LINK")

    def test_approval_fails_closed_on_missing_wrong_schema_and_false_flags(self):
        self.assertEqual(audit.approval_status(None, "production", "platform-574e443a2c75"),
                         "MISSING_OR_UNTRUSTED")
        baseline = {
            "approvedSha": "a" * 40,
            "expectedCurrentRelease": "platform-8070dad72c55",
            "backupVerified": True,
            "rollbackVerified": True,
        }
        self.assertEqual(audit.approval_status(baseline, "production",
                                               "platform-574e443a2c75"), "STALE_CURRENT")
        baseline["expectedCurrentRelease"] = "platform-574e443a2c75"
        baseline["rollbackVerified"] = False
        self.assertEqual(audit.approval_status(baseline, "production",
                                               "platform-574e443a2c75"),
                         "BACKUP_OR_ROLLBACK_FLAGS_FALSE")
        baseline["rollbackVerified"] = "yes"
        self.assertEqual(audit.approval_status(baseline, "production",
                                               "platform-574e443a2c75"),
                         "SCHEMA_INVALID")
        baseline["rollbackVerified"] = True
        baseline["command"] = "systemctl start anything"
        self.assertEqual(audit.approval_status(baseline, "production",
                                               "platform-574e443a2c75"),
                         "SCHEMA_INVALID")

    def test_old_live_target_does_not_reenable_stale_protected_approval(self):
        previous = "platform-72e7c9ada190"
        live = "platform-457481eb652f"
        old_target = {
            "approvedSha": "457481eb652f92cfa016aee022f43fe64c4396b3",
            "expectedCurrentRelease": previous,
            "backupVerified": True, "rollbackVerified": True,
        }
        self.assertEqual(audit.approval_status(old_target, "production", live),
                         "STALE_CURRENT")
        self.assertEqual(audit.approved_target_relation(old_target, live),
                         "APPROVED_SHA_PREFIX_ALREADY_LIVE_HINT_ONLY")
        self.assertEqual(audit.approved_target_relation(
            {**old_target, "approvedSha": "e" * 40}, live),
            "APPROVED_SHA_PREFIX_DIFFERS_HINT_ONLY")
        # The 12-char prefix is a diagnostic hint, never a signed witness
        # permitting a subsequent deployment or claiming restored backups.
        self.assertNotEqual(audit.approval_status(old_target, "production", live),
                            "PASS")

    def test_target_relation_rejects_missing_bad_schema_and_invalid_pointer(self):
        live = "platform-457481eb652f"
        record = {
            "approvedSha": "457481eb652f92cfa016aee022f43fe64c4396b3",
            "expectedCurrentRelease": "platform-72e7c9ada190",
            "backupVerified": True, "rollbackVerified": True,
        }
        self.assertEqual(audit.approved_target_relation(None, live),
                         "APPROVAL_MISSING_OR_UNTRUSTED")
        self.assertEqual(audit.approved_target_relation(
            {**record, "bad": "injection"}, live), "APPROVAL_MISSING_OR_UNTRUSTED")
        self.assertEqual(audit.approved_target_relation(
            {**record, "backupVerified": "yes"}, live),
            "APPROVAL_MISSING_OR_UNTRUSTED")
        self.assertEqual(audit.approved_target_relation(record, "NONCANONICAL_LINK"),
                         "LIVE_POINTER_UNVERIFIED")
        self.assertEqual(audit.approved_target_relation(record, ""),
                         "LIVE_POINTER_UNVERIFIED")

    def test_onepass_report_target_advisory_does_not_change_protected_gate(self):
        record = {
            "approvedSha": "457481eb652f92cfa016aee022f43fe64c4396b3",
            "expectedCurrentRelease": "platform-72e7c9ada190",
            "backupVerified": True, "rollbackVerified": True,
        }
        with patch.object(audit, "pointer",
                          side_effect=["platform-457481eb652f", "a" * 40]), \
             patch.object(audit, "protected_json", side_effect=[record, None]), \
             patch.object(audit, "property", return_value=None), \
             patch.object(audit, "offsite_status",
                          return_value=("NOT_EXIT_255", "NOT_APPLICABLE")), \
             patch.object(audit, "offsite_timer_state", return_value="TIMER_INACTIVE"), \
             patch.object(audit, "offsite_unit_source_hint",
                          return_value="EXECSTART_NOT_PROVEN"), \
             patch.object(audit, "quarantine_root_readonly_hints",
                          return_value=("UNVERIFIED", "UNVERIFIED")):
            result = audit.report()
        self.assertEqual(result["PRODUCTION_TARGET_RELATION"],
                         "APPROVED_SHA_PREFIX_ALREADY_LIVE_HINT_ONLY")
        self.assertEqual(result["PRODUCTION_APPROVAL"], "STALE_CURRENT")
        self.assertEqual(result["BACKUP_RESTORE"], "NOT_ATTESTED_BY_READONLY_AUDIT")
        self.assertEqual(result["PRODUCTION_MUTATION"], "NONE")

    def test_staging_approval_must_have_all_signed_provenance(self):
        record = {
            "schema": "kmj.main-platform.staging-approval.v1",
            "approvedSha": "b" * 40, "expectedCurrentSha": "a" * 40,
            "expectedProductionRelease": "platform-574e443a2c75",
            "runnerSha256": "c" * 64, "unitSha256": "d" * 64,
            "backupVerified": True, "rollbackVerified": True,
            "storageVerified": True, "zeroAdditionalCostVerified": True,
        }
        self.assertEqual(audit.approval_status(record, "staging",
                                               "platform-574e443a2c75"), "PASS")
        for key, change in (("backupVerified", False),
                            ("zeroAdditionalCostVerified", False)):
            changed = {**record, key: change}
            self.assertEqual(audit.approval_status(changed, "staging",
                                                   "platform-574e443a2c75"),
                             "OWNER_FLAGS_FALSE")
        forged = {**record, "runnerSha256": "z" * 64}
        self.assertEqual(audit.approval_status(forged, "staging",
                                               "platform-574e443a2c75"),
                         "SCHEMA_INVALID")

    def test_stale_staging_approval_reports_historical_pin_without_current_attestation(self):
        import hashlib
        old, current = "platform-574e443a2c75", "platform-457481eb652f"
        runner = b"reviewed runner"
        unit = b"old unit"
        record = {
            "schema": "kmj.main-platform.staging-approval.v1",
            "approvedSha": "b" * 40, "expectedCurrentSha": "a" * 40,
            "expectedProductionRelease": old,
            "runnerSha256": hashlib.sha256(runner).hexdigest(),
            "unitSha256": hashlib.sha256(unit).hexdigest(),
            "backupVerified": True, "rollbackVerified": True,
            "storageVerified": True, "zeroAdditionalCostVerified": True,
        }
        with patch.object(audit, "protected_bytes", side_effect=lambda path, _limit:
                          runner if path == audit.RUNNER else b"changed unit"), \
             patch.object(audit, "pointer", side_effect=[current, "a" * 40]), \
             patch.object(audit, "protected_json", side_effect=[None, record]), \
             patch.object(audit, "property", return_value=None), \
             patch.object(audit, "offsite_status", return_value=("NOT_EXIT_255", "NOT_APPLICABLE")), \
             patch.object(audit, "offsite_unit_source_hint", return_value="EXECSTART_NOT_PROVEN"), \
             patch.object(audit, "quarantine_root_readonly_hints", return_value=("UNVERIFIED", "UNVERIFIED")):
            result = audit.report()
        self.assertEqual(result["STAGING_APPROVAL"], "STALE_PRODUCTION")
        self.assertEqual(result["STAGING_RUNNER"], "UNVERIFIABLE_APPROVAL")
        self.assertEqual(result["STAGING_UNIT_FILE"], "UNVERIFIABLE_APPROVAL")
        self.assertEqual(result["STAGING_POINTER_MATCH"], "UNVERIFIABLE_APPROVAL")
        self.assertEqual(result["STAGING_RUNNER_HISTORICAL_PIN"], "MATCH_HISTORICAL_PIN_ONLY")
        self.assertEqual(result["STAGING_UNIT_HISTORICAL_PIN"], "DIFFERS_FROM_HISTORICAL_PIN")
        self.assertEqual(result["BACKUP_RESTORE"], "NOT_ATTESTED_BY_READONLY_AUDIT")
        self.assertEqual(result["PRODUCTION_MUTATION"], "NONE")
        with patch.object(audit, "installed_digest_state", side_effect=AssertionError("invalid pin")):
            for bad in (None, {**record, "backupVerified": False},
                        {**record, "runnerSha256": "z" * 64}, {**record, "extra": True}):
                self.assertEqual(audit.historical_staging_pin_state(
                    audit.RUNNER, bad, "runnerSha256", current), "NOT_APPLICABLE")
            self.assertEqual(audit.historical_staging_pin_state(
                audit.RUNNER, record, "runnerSha256", old), "NOT_APPLICABLE")
        with patch.object(audit, "protected_bytes", return_value=None):
            self.assertEqual(audit.historical_staging_pin_state(
                audit.RUNNER, record, "runnerSha256", current), "MISSING_OR_UNTRUSTED")

    def test_protected_file_open_is_nonblocking_before_inode_validation(self):
        # A FIFO at a protected path must not block before fstat can reject it.
        from types import SimpleNamespace
        import stat
        parent = SimpleNamespace(st_mode=stat.S_IFDIR | 0o755, st_uid=0)
        with patch.object(audit.os, "lstat", return_value=parent), \
             patch.object(audit.os, "open", return_value=42) as opened, \
             patch.object(audit.os, "fstat", return_value=SimpleNamespace(st_mode=stat.S_IFIFO)), \
             patch.object(audit.os, "close") as closed:
            self.assertIsNone(audit.protected_bytes(audit.RUNNER))
        self.assertTrue(opened.call_args.args[1] & os.O_NONBLOCK)
        closed.assert_called_once_with(42)

    def test_duplicate_protected_json_rejected(self):
        with self.assertRaises(ValueError):
            json.loads('{"a":1,"a":2}', object_pairs_hook=audit.unique_pairs)
        with self.assertRaises(ValueError):
            json.loads('{"state":NaN}', parse_constant=audit.reject_constant)

    def test_offsite_timer_inactive_is_visible_even_when_one_shot_succeeded(self):
        cases = (
            ({"LoadState": "loaded", "ActiveState": "inactive", "UnitFileState": "enabled"},
             "TIMER_INACTIVE"),
            ({"LoadState": "loaded", "ActiveState": "active", "UnitFileState": "disabled"},
             "TIMER_ENABLE_NOT_PROVEN"),
            ({"LoadState": "loaded", "ActiveState": "active", "UnitFileState": "enabled-runtime"},
             "TIMER_ENABLE_NOT_PROVEN"),
            ({"LoadState": "loaded", "ActiveState": "active", "UnitFileState": "enabled"},
             "SCHEDULE_ACTIVE_NOT_REMOTE_VERIFIED"),
            ({"LoadState": "not-found", "ActiveState": "active", "UnitFileState": "enabled"},
             "TIMER_MISSING_OR_UNVERIFIED"),
            ({"LoadState": "loaded", "ActiveState": "ACTIVE\\nLEAK=SECRET",
              "UnitFileState": "enabled"}, "TIMER_ACTIVE_NOT_PROVEN"),
        )
        for properties, expected in cases:
            with self.subTest(expected=expected), patch.object(
                audit, "property",
                side_effect=lambda unit, key: properties.get(key)
                if unit == audit.OFFSITE_TIMER_UNIT else None,
            ):
                self.assertEqual(audit.offsite_timer_state(), expected)
                self.assertNotIn("SECRET", audit.offsite_timer_state())

    def test_fixed_timer_property_cannot_read_arbitrary_unit_or_secret_key(self):
        with patch.object(audit.subprocess, "run",
                          side_effect=AssertionError("no unknown units or keys")):
            self.assertIsNone(audit.property("/tmp/caller-controlled.timer", "ActiveState"))
            self.assertIsNone(audit.property(audit.OFFSITE_TIMER_UNIT, "ExecStart"))
            self.assertIsNone(audit.property(audit.OFFSITE_TIMER_UNIT, "Environment"))
            self.assertIsNone(audit.property(audit.OFFSITE_UNIT, "UnitFileState"))

    def test_report_does_not_confuse_timer_with_remote_restore_attestation(self):
        with patch.object(audit, "pointer", return_value="MISSING_OR_NOT_LINK"), \
             patch.object(audit, "protected_json", return_value=None), \
             patch.object(audit, "property", return_value=None), \
             patch.object(audit, "offsite_status", return_value=("NOT_EXIT_255", "NOT_APPLICABLE")), \
             patch.object(audit, "offsite_timer_state", return_value="TIMER_INACTIVE"), \
             patch.object(audit, "offsite_unit_source_hint", return_value="EXECSTART_NOT_PROVEN"), \
             patch.object(audit, "quarantine_root_readonly_hints", return_value=("UNVERIFIED", "UNVERIFIED")):
            report = audit.report()
        self.assertEqual(report["OFFSITE_TIMER_SCHEDULE"], "TIMER_INACTIVE")
        self.assertEqual(report["BACKUP_RESTORE"], "NOT_ATTESTED_BY_READONLY_AUDIT")
        self.assertEqual(report["PRODUCTION_MUTATION"], "NONE")

    def test_runtime_ssh_diagnostics_never_emit_journal_raw_values(self):
        payload = "Access denied! TOKEN=SECRET Permission denied (publickey)"
        self.assertEqual(audit.classify_ssh_failure(payload), "PUBLICKEY_AUTH_DENIED")
        self.assertEqual(audit.classify_ssh_failure("Host key verification failed"),
                         "HOSTKEY_MISMATCH")
        with patch.object(audit, "property", side_effect=lambda _u, key: {
            "ExecMainStatus": "255",
            "Result": "exit-code",
            "InvocationID": "a" * 32,
        }.get(key)), patch.object(audit.subprocess, "run", return_value=type("R", (), {
            "returncode": 0, "stdout": payload.encode(),
        })()):
            self.assertEqual(audit.offsite_status(), ("EXIT_255", "PUBLICKEY_AUTH_DENIED"))

    def test_effective_unit_source_hint_distinguishes_reference_not_identity(self):
        fixtures = [
            ("{ path=/usr/local/libexec/kmj-offsite.sh ; argv[]=/usr/local/libexec/kmj-offsite.sh ; }",
             b"#!/bin/sh\n# /etc/kmj-codebridge/offsite-sftp.conf\n",
             "CONFIG_PATH_REFERENCED_ONLY"),
            ("{ path=/usr/local/libexec/kmj-offsite.sh ; argv[]=/usr/local/libexec/kmj-offsite.sh ; }",
             b"#!/bin/sh\nexec rsync remote:backup\n",
             "PINNED_CONFIG_NOT_REFERENCED"),
            ("{ path=/usr/local/libexec/kmj-offsite.sh ; argv[]=/usr/local/libexec/kmj-offsite.sh ; }",
             None, "EXECUTABLE_NOT_ATTESTED"),
        ]
        for raw, content, expected in fixtures:
            with self.subTest(expected=expected), \
                 patch.object(audit, "property", return_value=raw), \
                 patch.object(audit, "protected_bytes", return_value=content) as reader:
                self.assertEqual(audit.offsite_unit_source_hint(), expected)
                reader.assert_called_once_with(
                    Path("/usr/local/libexec/kmj-offsite.sh"), 1 << 20
                )

    def test_effective_unit_source_rejects_ambiguous_or_traversal(self):
        for bad in (
            None,
            "foo",
            "{ path=/usr/bin/bash ; path=/usr/bin/env ; }",
            "{ path=/usr/bin/../tmp/malicious.sh ; }",
            "{ path=/tmp/a\\nLEAK=SECRET ; }",
        ):
            with self.subTest(raw=bad), \
                 patch.object(audit, "property", return_value=bad), \
                 patch.object(audit, "protected_bytes",
                              side_effect=AssertionError("must not read arbitrary path")):
                self.assertEqual(audit.offsite_unit_source_hint(),
                                 "EXECSTART_NOT_PROVEN")
        self.assertNotIn("SSH_AUTHENTICATED", audit.offsite_unit_source_hint.__doc__ or "")
        self.assertIn("OFFSITE_EFFECTIVE_SSH_IDENTITY", SOURCE.read_text())
        self.assertIn('"NOT_PROVEN"', SOURCE.read_text())

    def test_quarantine_hints_never_credit_release_or_actual_candidate_mount(self):
        from types import SimpleNamespace
        import stat

        root = Path("/")
        var = Path("/var")
        qparent = audit.QUARANTINE_PARENT
        releases = audit.RELEASES_PARENT

        def directory(uid=0, mode=0o755, dev=90):
            return SimpleNamespace(st_uid=uid,
                                   st_mode=stat.S_IFDIR | mode,
                                   st_dev=dev)

        fixture = {
            root: directory(),
            var: directory(),
            qparent: directory(),
            Path("/home"): directory(),
            Path("/home/kmjprod"): directory(uid=1000, mode=0o750),
            releases: directory(uid=1000, mode=0o700),
        }

        def lstat_fixed(path):
            p = Path(path)
            if p not in fixture:
                raise FileNotFoundError(str(p))
            return fixture[p]

        with patch.object(audit.os, "lstat", side_effect=lstat_fixed):
            self.assertEqual(audit.quarantine_root_readonly_hints(),
                             ("PRIVATE_DIRECTORY_NOT_INSTALLED",
                              "SAME_FILESYSTEM_PARENT_HINT_ONLY"))
            fixture[audit.QUARANTINE_DIR] = directory(mode=0o700)
            self.assertEqual(audit.quarantine_root_readonly_hints(),
                             ("EXISTING_PRIVATE_0700",
                              "SAME_FILESYSTEM_PARENT_HINT_ONLY"))
            fixture[releases] = directory(uid=1000, mode=0o700, dev=91)
            self.assertEqual(audit.quarantine_root_readonly_hints(),
                             ("EXISTING_PRIVATE_0700",
                              "DIFFERENT_FILESYSTEM_PARENT"))
            fixture[releases] = directory(uid=1000, mode=0o700)
            fixture[audit.QUARANTINE_DIR] = directory(mode=0o777)
            self.assertEqual(audit.quarantine_root_readonly_hints(),
                             ("QUARANTINE_UNTRUSTED", "UNVERIFIED"))
            fixture.pop(audit.QUARANTINE_DIR)
            fixture[var] = directory(mode=0o777)
            self.assertEqual(audit.quarantine_root_readonly_hints(),
                             ("ROOT_PARENT_UNTRUSTED", "UNVERIFIED"))
            fixture[var] = directory()
            fixture[releases] = SimpleNamespace(st_uid=1000,
                                                st_mode=stat.S_IFLNK | 0o777,
                                                st_dev=90)
            self.assertEqual(audit.quarantine_root_readonly_hints(),
                             ("PRIVATE_DIRECTORY_NOT_INSTALLED",
                              "RELEASES_PARENT_UNVERIFIED"))

        # Even a YES parent filesystem hint cannot prove a per-release mount,
        # backup or restore. Never set protected approval from diagnostics.
        source = SOURCE.read_text()
        self.assertIn("SAME_FILESYSTEM_PARENT_HINT_ONLY", source)
        self.assertIn("BACKUP_RESTORE", source)
        self.assertIn("NOT_ATTESTED_BY_READONLY_AUDIT", source)
        self.assertNotIn("ROOT_QUARANTINE_READY_TO_ACTIVATE", source)

    def test_onepass_does_not_perform_mutations_or_claim_restore(self):
        source = SOURCE.read_text()
        self.assertIn("BACKUP_RESTORE", source)
        self.assertIn("NOT_ATTESTED_BY_READONLY_AUDIT", source)
        self.assertIn("PRODUCTION_MUTATION", source)
        self.assertIn("NONE", source)
        for forbidden in ("subprocess.Popen", "systemctl start", "systemctl restart",
                          "systemctl enable", "systemctl daemon-reload", "os.unlink(",
                          "os.rename(", "os.replace(", "os.chmod(", "os.chown(",
                          "os.symlink(", "os.mkdir(", "write_text(", "write_bytes(",
                          "open(path, \"w", "rm -rf", "sudo "):
            self.assertNotIn(forbidden, source)

    def test_host_and_root_fail_closed_before_inspection(self):
        with patch.object(audit.os, "geteuid", return_value=1000), \
             patch.object(audit.socket, "gethostname", return_value="kmj-elite"), \
             patch.object(audit, "report", side_effect=AssertionError("must not inspect")):
            self.assertEqual(audit.main(["script"]), 2)
        with patch.object(audit.os, "geteuid", return_value=0), \
             patch.object(audit.socket, "gethostname", return_value="wrong-host"), \
             patch.object(audit, "report", side_effect=AssertionError("must not inspect")):
            self.assertEqual(audit.main(["script"]), 2)


if __name__ == "__main__":
    unittest.main()
