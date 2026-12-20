"""Offline installer contract tests; never touches real unit or root paths."""
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

src=Path(__file__).with_name("install_kmj_v3_exact_five_lineage_20261215.py")
spec=importlib.util.spec_from_file_location("five_install",src)
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

PRE=("ExecStartPre=/usr/bin/sha256sum --check --status "+str(m.OLD.with_suffix(".sha256"))+"\n").encode()
RUN=("ExecStart=/usr/bin/python3 -I -B "+str(m.OLD)+" --run-once-local\n").encode()
UNIT=b"[Unit]\nDescription=fixture\n[Service]\nType=oneshot\n"+PRE+RUN+b"UMask=0077\n"

class Install(unittest.TestCase):
    def test_exact_rewrite_only(self):
        expected=UNIT.replace(PRE,PRE.replace(str(m.OLD.with_suffix(".sha256")).encode(),str(m.NEW.with_suffix(".sha256")).encode())).replace(RUN,RUN.replace(str(m.OLD).encode(),str(m.NEW).encode()))
        self.assertEqual(m.rewrite_unit(UNIT),expected)

    def test_duplicate_command_rejected(self):
        with self.assertRaisesRegex(ValueError,"UNIT_COMMAND_DRIFT"):
            m.rewrite_unit(UNIT+RUN)

    def test_wrong_command_rejected(self):
        with self.assertRaisesRegex(ValueError,"UNIT_COMMAND_DRIFT"):
            m.rewrite_unit(UNIT.replace(b"--run-once-local",b"--run-once"))

    def test_confirmation_before_any_lock(self):
        with patch.object(m.os,"open") as op:
            with self.assertRaisesRegex(ValueError,"EXPLICIT_OWNER_CONFIRMATION_REQUIRED"):
                m.apply(Path("/nonexistent"),None,None)
            op.assert_not_called()

    def test_active_timer_rejected(self):
        with patch.object(m,"systemctl",return_value="active"):
            with self.assertRaisesRegex(ValueError,"OWNER_TIMER_QUIESCENCE_REQUIRED"):
                m.quiesced()

    def test_active_service_rejected(self):
        with patch.object(m,"systemctl",return_value="inactive"),patch.object(m,"unit_state",return_value={"ActiveState":"active","MainPID":"123"}):
            with self.assertRaisesRegex(ValueError,"BACKUP_SERVICE_NOT_QUIESCENT"):
                m.quiesced()

    def test_no_overwrite(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d)/"receipt"
            m.create_only(p,b"first")
            with self.assertRaises(FileExistsError):
                m.create_only(p,b"second")
            self.assertEqual(p.read_bytes(),b"first")

if __name__=="__main__":
    unittest.main()
