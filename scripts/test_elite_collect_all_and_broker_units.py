import os
import pathlib
import sys
import tempfile
import unittest
from contextlib import contextmanager
from unittest.mock import patch

ROOT = pathlib.Path(__file__).resolve().parents[1]
OPS = ROOT / "scripts" / "operations"
sys.path.insert(0, str(OPS))
import elite_admission_broker as br  # noqa: E402
import elite_collect_all_receipts as allc  # noqa: E402

SHA = "a" * 40
PREV = "platform-" + "b" * 12
APPROVAL = {"approvedSha": SHA, "expectedCurrentRelease": PREV,
            "backupVerified": True, "rollbackVerified": True}
UNITS = ROOT / "infra" / "server" / "systemd"


class CollectAllTests(unittest.TestCase):
    def test_runs_fixed_steps_in_order_with_approval_identity_only(self):
        calls = []
        rc = allc.main(lambda s, m, sha, exp: (calls.append((s, m, sha, exp)), True)[1], APPROVAL)
        self.assertEqual(rc, 0)
        self.assertEqual([(c[0], c[1]) for c in calls], [(s, m) for _, s, m in allc.STEPS])
        self.assertTrue(all(c[2:] == (SHA, PREV) for c in calls))
        modes = [m for _, _, m in allc.STEPS]
        self.assertLess(modes.index("--cleanup"), len(modes))
        labels = [l for l, _, _ in allc.STEPS]
        self.assertLess(labels.index("REHEARSAL_WORKSPACE"), labels.index("ROLLBACK_REHEARSAL"))
        self.assertLess(labels.index("ROLLBACK_REHEARSAL"), labels.index("REHEARSAL_CLEANUP"))

    def test_failing_step_does_not_stop_others_and_exit_nonzero(self):
        calls = []

        def runner(script, mode, sha, exp):
            calls.append(script)
            return script != "elite_collect_public_qa_receipt.py"
        self.assertEqual(allc.main(runner, APPROVAL), 1)
        self.assertEqual(len(calls), len(allc.STEPS))

    def test_failed_workspace_never_runs_rehearsal_cleanup_or_derivation(self):
        calls = []
        def runner(script, mode, sha, exp):
            calls.append((script, mode))
            return script != "elite_prepare_rehearsal.py"
        self.assertEqual(allc.main(runner, APPROVAL), 1)
        self.assertIn(("elite_prepare_rehearsal.py", "--write"), calls)
        self.assertNotIn(("elite_prepare_rehearsal.py", "--cleanup"), calls)
        self.assertNotIn(("elite_collect_rollback_rehearsal_receipt.py", "--write"), calls)
        self.assertNotIn(("elite_derive_migration_storage_receipt.py", "--write"), calls)

    def test_failed_rehearsal_still_cleans_its_own_workspace_but_never_derives(self):
        calls = []
        def runner(script, mode, sha, exp):
            calls.append((script, mode))
            return script != "elite_collect_rollback_rehearsal_receipt.py"
        self.assertEqual(allc.main(runner, APPROVAL), 1)
        self.assertIn(("elite_prepare_rehearsal.py", "--cleanup"), calls)
        self.assertNotIn(("elite_derive_migration_storage_receipt.py", "--write"), calls)

    def test_identity_drift_before_first_step_blocks_every_operation(self):
        calls = []
        self.assertEqual(allc.collect(lambda *a: calls.append(a) or True,
                                      APPROVAL, lambda: False), 2)
        self.assertEqual(calls, [])

    def test_drift_during_rehearsal_fences_cleanup_and_derivation(self):
        calls = []
        current = True

        def runner(script, mode, sha, exp):
            nonlocal current
            calls.append((script, mode))
            if script == "elite_collect_rollback_rehearsal_receipt.py":
                current = False
            return True

        self.assertEqual(allc.collect(runner, APPROVAL, lambda: current), 2)
        self.assertIn(("elite_collect_rollback_rehearsal_receipt.py", "--write"), calls)
        self.assertNotIn(("elite_prepare_rehearsal.py", "--cleanup"), calls)
        self.assertNotIn(("elite_derive_migration_storage_receipt.py", "--write"), calls)

    def test_final_step_identity_drift_never_reports_complete(self):
        # Even when the last collector returned success, a concurrent
        # protected-approval or live-pointer change must not publish PASS.
        calls = []

        def runner(script, mode, sha, expected):
            calls.append((script, mode))
            return True

        stable = lambda: len(calls) < len(allc.STEPS)
        self.assertEqual(allc.collect(runner, APPROVAL, stable), 2)
        self.assertEqual(len(calls), len(allc.STEPS))

    def test_cli_refuses_live_predecessor_mismatch_before_any_step(self):
        calls = []

        @contextmanager
        def trusted_lock():
            yield lambda: True

        with (patch.object(allc.os, "geteuid", return_value=0),
              patch.object(allc.socket, "gethostname", return_value="KMJ-elite"),
              patch.object(allc, "collection_lock", trusted_lock),
              patch.object(allc.gate, "protected_json", return_value=APPROVAL),
              patch.object(allc.gate, "live_release",
                           return_value="platform-" + "c" * 12)):
            self.assertEqual(allc.main(lambda *args: calls.append(args) or True), 2)
        self.assertEqual(calls, [])

    def test_cli_approval_drift_after_first_step_stops_next_operation(self):
        calls = []

        @contextmanager
        def trusted_lock():
            yield lambda: True

        changed = dict(APPROVAL, approvedSha="c" * 40)
        with (patch.object(allc.os, "geteuid", return_value=0),
              patch.object(allc.socket, "gethostname", return_value="KMJ-elite"),
              patch.object(allc, "collection_lock", trusted_lock),
              patch.object(allc.gate, "protected_json",
                           side_effect=[APPROVAL, APPROVAL, changed]),
              patch.object(allc.gate, "live_release", return_value=PREV)):
            self.assertEqual(allc.main(lambda *args: calls.append(args) or True), 2)
        self.assertEqual(len(calls), 1)
        self.assertEqual(calls[0][0], allc.STEPS[0][1])

    def test_untrusted_writable_receipt_parent_blocks_before_collection(self):
        # A writable parent permits replacement of a protected receipt
        # directory. Fail closed without creating a lock file or any receipt.
        with tempfile.TemporaryDirectory() as temp:
            parent = pathlib.Path(temp)
            receipts = parent / "receipts"
            receipts.mkdir(mode=0o700)
            parent.chmod(0o777)
            before = tuple(receipts.iterdir())
            with self.assertRaisesRegex(ValueError, "BLOCKED_RECEIPT_PARENT"):
                with allc.collection_lock(receipts, uid=os.getuid()):
                    self.fail("insecure parent must never acquire a collection lock")
            self.assertEqual(tuple(receipts.iterdir()), before)

    def test_cli_untrusted_receipt_lock_never_executes_steps(self):
        calls = []
        with (patch.object(allc.os, "geteuid", return_value=0),
              patch.object(allc.socket, "gethostname", return_value="KMJ-elite"),
              patch.object(allc, "collection_lock",
                           side_effect=ValueError("BLOCKED_RECEIPT_DIRECTORY"))):
            self.assertEqual(allc.main(lambda *args: calls.append(args) or True), 2)
        self.assertEqual(calls, [])

    def test_bad_approval_runs_nothing(self):
        for bad in (None, {}, dict(APPROVAL, backupVerified=False),
                    dict(APPROVAL, approvedSha="zz"), dict(APPROVAL, extra=1)):
            calls = []
            self.assertEqual(allc.main(lambda *a: calls.append(a) or True, bad if bad is not None else "x"), 2)
            self.assertEqual(calls, [])

    def test_refuses_off_elite_when_no_approval_injected(self):
        if os.geteuid() != 0:
            self.assertEqual(allc.main(), 2)

    def test_source_takes_no_arguments_and_no_shell(self):
        src = (OPS / "elite_collect_all_receipts.py").read_text()
        for bad in ("shell=True", "os.system", "sys.argv", "systemctl"):
            self.assertNotIn(bad, src)


class ConsumeIntentTests(unittest.TestCase):
    def test_consume_removes_regular_file_and_refuses_open_parent(self):
        with tempfile.TemporaryDirectory() as d:
            os.chmod(d, 0o700)
            p = pathlib.Path(d) / "i.json"
            p.write_text("x")
            self.assertTrue(br.consume_intent(p, os.getuid()))
            self.assertFalse(p.exists())
            p.write_text("x")
            os.chmod(d, 0o777)
            self.assertFalse(br.consume_intent(p, os.getuid()))
            self.assertTrue(p.exists())
            os.chmod(d, 0o700)
            self.assertFalse(br.consume_intent(p, os.getuid() + 1))


class UnitSafetyTests(unittest.TestCase):
    def test_service_is_fixed_and_cannot_start_a_release(self):
        s = (UNITS / "kmj-elite-release-admission-broker.service").read_text()
        self.assertIn("elite_admission_broker.py --execute", s)
        for needed in ("NoNewPrivileges=true", "ProtectSystem=strict", "UMask=0077",
                       "ConditionPathExists=/home/kmjprod/shared/storage/app/private/ops/release-admission-request.json"):
            self.assertIn(needed, s)
        for bad in ("production-release", "systemctl", "ExecStartPre", "EnvironmentFile"):
            self.assertNotIn(bad, s)

    def test_timer_points_at_the_service(self):
        t = (UNITS / "kmj-elite-release-admission-broker.timer").read_text()
        self.assertIn("Unit=kmj-elite-release-admission-broker.service", t)


if __name__ == "__main__":
    unittest.main()
