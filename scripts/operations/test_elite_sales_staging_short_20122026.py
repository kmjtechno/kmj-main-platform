"""Owner confirmation, recovery checks and duplicate prevention for staging."""
import os
import hashlib
import importlib.util
import sys
import tempfile
import unittest
from contextlib import ExitStack, redirect_stdout
from io import StringIO
from pathlib import Path
from unittest.mock import patch

spec = importlib.util.spec_from_file_location(
    "review", Path(__file__).with_name("elite-sales-staging-owner-20122026.py"))
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)


class Console(StringIO):
    def isatty(self):
        return True


class TestReview(unittest.TestCase):
    def setUp(self):
        self.ctx = ExitStack()
        self.addCleanup(self.ctx.close)
        self.terminal = self.ctx.enter_context(redirect_stdout(Console()))
        self.ctx.enter_context(patch.object(sys, "stdin", Console()))

    def test_short_word_only_for_terminal(self):
        with patch.object(sys, "stdin", StringIO("APPROVE\n")):
            with self.assertRaisesRegex(m.Blocked, "OWNER_TERMINAL"):
                m.owner_choice()
        with self.assertRaises(m.Blocked):
            m.main(["APPROVE"])

    def test_directory_path(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaisesRegex(m.Blocked, "DIR_MISSING"):
                m.root_dir(Path(d)/"absent")
            linked = Path(d)/"linked"
            linked.symlink_to("/")
            with self.assertRaisesRegex(m.Blocked, "DIR_UNSAFE"):
                m.root_dir(linked)

    def test_backup_integrity(self):
        temp = self.ctx.enter_context(tempfile.TemporaryDirectory())
        self.ctx.enter_context(patch.object(m, "BACKUP_DIR", temp))
        # Exercise the real directory, file and digest checks on a non-root test host.
        # Substitute only the uid of our own temporary fixture files.
        def owned_by_root(func):
            def stat(*args, **kwargs):
                info = func(*args, **kwargs)
                fields = list(info)
                fields[4] = 0
                return os.stat_result(fields)
            return stat
        for name in ("fstat", "lstat"):
            self.ctx.enter_context(patch.object(m.os, name, owned_by_root(getattr(os, name))))
        prefix = "kmj-stage-backup-" + m.SHORT + "-"
        (Path(temp)/(prefix+"partial")).mkdir(mode=0o700)
        with self.assertRaisesRegex(m.Blocked, "MISSING_OR_AMBIGUOUS"):
            m.verify_stage_dump()
        complete = Path(temp)/(prefix+"complete")
        complete.mkdir(mode=0o700)
        archive = complete/"staging.pgdump"
        archive.write_bytes(b"PGDMPtest")
        archive.chmod(0o600)
        digest = hashlib.sha256(archive.read_bytes()).hexdigest()
        (complete/"SHA256SUMS").write_text(digest+"  staging.pgdump\n")
        (complete/"SHA256SUMS").chmod(0o600)
        self.assertEqual(m.verify_stage_dump(), digest)
        archive.chmod(0o640)
        with self.assertRaisesRegex(m.Blocked, "FILE_UNSAFE"):
            m.verify_stage_dump()
        archive.chmod(0o600)
        archive.write_bytes(b"altered")
        with self.assertRaisesRegex(m.Blocked, "STAGE_BACKUP_DIGEST"):
            m.verify_stage_dump()

    def review(self, word, *, second_digest="same", phase="PRESENT"):
        mock = self.ctx.enter_context
        mock(patch.object(m, "guard", return_value="seal"))
        mock(patch.object(m.subprocess, "run"))
        mock(patch.object(m, "verify_stage_dump", side_effect=["same", second_digest]))
        storage = mock(patch.object(m, "storage"))
        backup = mock(patch.object(m, "stage_backup"))
        php = mock(patch.object(m, "php", side_effect=lambda mode:
                         b"FORM_OK" if mode=="smoke" else phase.encode()))
        write = mock(patch.object(m, "write_approval", return_value="SYNTHETIC"))
        mock(patch.object(m, "root_regular", return_value=("hash",
                   m.render(m.build_approval(m.EXPECTED_STAGE, True)))))
        question = mock(patch("builtins.input", side_effect=[word]))
        try:
            m.gate(None, "hash")
        finally:
            backup.assert_not_called()
            self.assertFalse(any(c.kwargs.get("attach") for c in storage.call_args_list))
            self.assertNotIn(("apply",), [c.args for c in php.call_args_list])
            if second_digest != "same" or word != "APPROVE":
                write.assert_not_called()
        return question, write

    def test_ready_once(self):
        question, write = self.review("APPROVE")
        question.assert_called_once()
        write.assert_called_once_with(m.render(m.build_approval(m.EXPECTED_STAGE, True)))
        for item in [m.APPROVED, m.EXPECTED_STAGE, "backup", "rollback", "upload", "cost"]:
            self.assertIn(item, self.terminal.getvalue())

    def test_empty(self):
        self.review("")

    def test_not_general_approval(self):
        with self.assertRaisesRegex(m.Blocked, "OWNER_SCOPE"):
            self.review("APPROVE other-release")

    def test_backup_changed_during_review(self):
        with self.assertRaisesRegex(m.Blocked, "STAGE_BACKUP_CHANGED"):
            self.review("APPROVE", second_digest="changed")


if __name__ == "__main__":
    unittest.main()
