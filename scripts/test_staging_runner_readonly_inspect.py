"""Owner-stage runner inspector regression: NO ROOT, NO HOST NETWORK, NO FILE WRITES.

Only synthetic installed runner + remote-pinned bytes and mocked systemd probes.
No staging/production pointer, unit, backup or root directory is accessed.
"""
from __future__ import annotations

import ast
from contextlib import redirect_stdout
import importlib.util
import io
from pathlib import Path
import stat
import subprocess
import sys
from types import SimpleNamespace
import unittest
from unittest.mock import patch, call

SOURCE = Path(__file__).resolve().parent / "operations/upgrade-elite-staging-runner-relative-link-20261128.py"
spec = importlib.util.spec_from_file_location("staging_runner_owner_inspect", SOURCE)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


class StagingRunnerInspectionTests(unittest.TestCase):
    def run_inspect(self, *, already=False, source_valid=True, drift=False, inactive=True):
        installed = b"#!/usr/bin/env bash\\necho old-pinned-synthetic\\n"
        candidate = b"#!/usr/bin/env bash\\necho reviewed-new-synthetic\\n"
        old = candidate if already else installed
        source = candidate if source_valid else candidate + b"# changed\\n"
        pinned = (old, 0o700, 0)
        later = (installed + b"# changed\\n", 0o700, 0)
        fake_root = SimpleNamespace(st_mode=stat.S_IFDIR | 0o700, st_uid=0)
        stream = io.StringIO()
        with (
            patch.object(mod, "OLD", mod.blob(installed)),
            patch.object(mod, "NEW", mod.blob(candidate)),
            patch.object(mod.os, "geteuid", return_value=0),
            patch.object(mod.socket, "gethostname", return_value="KMJ-elite"),
            patch.object(mod.Path, "lstat", return_value=fake_root),
            patch.object(mod.os, "open",
                         side_effect=AssertionError("inspect tried to create/open a root lock")) as opened,
            patch.object(mod, "quiet", side_effect=None if inactive else ValueError("UNIT_NOT_QUIESCENT")) as quiet,
            patch.object(mod, "protected", side_effect=[pinned, later if drift else pinned]) as protected,
            patch.object(mod.urllib.request, "urlopen",
                         return_value=io.BytesIO(source)) as downloaded,
            patch.object(mod.subprocess, "run",
                         return_value=subprocess.CompletedProcess(["bash", "-n"], 0)) as bash,
            patch.object(sys, "argv", ["inspector", "--inspect"]),
            redirect_stdout(stream),
        ):
            result = mod.main()
        self.assertEqual(opened.call_count, 0)
        self.assertNotIn("INSTALL_BACKUP=", stream.getvalue())
        self.assertIn("PRODUCTION_POINTER_CHANGED=NO", stream.getvalue())
        self.assertIn("APPROVAL_UPDATED=NO", stream.getvalue())
        return result, stream.getvalue(), (quiet.call_count, protected.call_count,
                                           downloaded.call_count, bash.call_count)

    def test_inspect_old_runner_pass_is_source_only_and_zero_write(self):
        result, out, counts = self.run_inspect()
        self.assertEqual(result, 0, out)
        self.assertIn("STAGING_RUNNER_UPGRADE=INSPECT_PASS", out)
        self.assertEqual(counts, (2, 2, 1, 1))
        self.assertNotIn("PASS_PINNED", out)

    def test_inspect_already_pinned_never_changes_the_unit(self):
        result, out, counts = self.run_inspect(already=True)
        self.assertEqual(result, 0, out)
        self.assertIn("STAGING_RUNNER_UPGRADE=ALREADY_PINNED", out)
        self.assertEqual(counts, (2, 2, 1, 1))

    def test_refuse_source_hash_drift_without_writing(self):
        result, out, counts = self.run_inspect(source_valid=False)
        self.assertEqual(result, 2)
        self.assertIn("BLOCKED:SOURCE_PIN", out)
        self.assertEqual(counts, (1, 1, 1, 0))

    def test_refuse_installed_runner_drift_during_inspection(self):
        result, out, counts = self.run_inspect(drift=True)
        self.assertEqual(result, 2)
        self.assertIn("BLOCKED:INSPECTION_DRIFT", out)
        self.assertEqual(counts, (2, 2, 1, 1))

    def test_refuse_active_or_untrusted_systemd_service(self):
        result, out, counts = self.run_inspect(inactive=False)
        self.assertEqual(result, 2)
        self.assertIn("BLOCKED:UNIT_NOT_QUIESCENT", out)
        self.assertEqual(counts, (1, 0, 0, 0))

    def test_apply_without_exact_owner_confirmation_does_not_open_lock(self):
        out = io.StringIO()
        with (
            patch.object(mod.os, "geteuid", return_value=0),
            patch.object(mod.socket, "gethostname", return_value="KMJ-elite"),
            patch.object(mod.os, "open",
                         side_effect=AssertionError("unapproved apply opened lock")) as opened,
            patch.object(sys, "argv", ["stage-upgrade", "--apply"]),
            redirect_stdout(out),
        ):
            result = mod.main()
        self.assertEqual(result, 2)
        self.assertIn("STAGING_RUNNER_UPGRADE=BLOCKED:CONFIRMATION", out.getvalue())
        opened.assert_not_called()

    def test_program_source_keeps_mutations_exclusive_to_owner_apply(self):
        raw = SOURCE.read_text(encoding="utf-8")
        ast.parse(raw)
        self.assertLess(raw.index("if a.inspect:"), raw.index("lock = os.open("))
        self.assertIn("os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW", raw)
        self.assertIn("fcntl.flock(f, fcntl.LOCK_EX | fcntl.LOCK_NB)", raw)
        self.assertIn("OWNER_APPROVES_STAGING_RUNNER_RELATIVE_LINK_UPGRADE", raw)
        self.assertIn("check(protected(RUNNER) == (old, mode, gid), \"INSTALL_DRIFT\")", raw)
        self.assertIn("STAGING_RUNNER_UPGRADE=ROLLBACK_COMPLETE", raw)
        self.assertNotIn("unit_start", raw)
        self.assertNotIn("approvalVerified", raw)


if __name__ == "__main__":
    unittest.main()
