"""Offline installer safety fixtures; no privileged host access."""
import hashlib
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec=importlib.util.spec_from_file_location("installer",Path(__file__).with_name("install_kmj_v3_manifest_capacity_20261215.py"))
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

def unit(path):
    return ("[Service]\nExecStartPre=/usr/bin/sha256sum --check --status "+str(path.with_suffix(".sha256"))+
            "\nExecStart=/usr/bin/python3 -I -B "+str(path)+" --run-once-local\nUser=root\n").encode()

class Installer(unittest.TestCase):
    def test_exact_unit_transition(self):
        raw=unit(m.OLD)
        self.assertEqual(m.rewrite_unit(raw),unit(m.NEW))
    def test_duplicate_exec_denied(self):
        with self.assertRaisesRegex(ValueError,"UNIT_COMMAND_DRIFT"):
            m.rewrite_unit(unit(m.OLD)+b"ExecStart=/bin/false\n")
    def test_original_unit_digest_bound(self):
        raw=unit(m.ORIGINAL)
        with patch.object(m,"ORIGINAL_UNIT_PIN",hashlib.sha256(raw).hexdigest()):
            self.assertEqual(m.incumbent_unit(raw),unit(m.OLD))
            with self.assertRaisesRegex(ValueError,"ORIGINAL_UNIT_PIN_DRIFT"):
                m.incumbent_unit(raw+b"#changed\n")
    def test_missing_confirmation_no_lock(self):
        with patch.object(m.os,"open") as op:
            with self.assertRaisesRegex(ValueError,"EXPLICIT_OWNER_CONFIRMATION_REQUIRED"):
                m.apply("wrong")
            op.assert_not_called()
    def test_active_timer_denied(self):
        with patch.object(m,"systemctl",return_value="active"):
            with self.assertRaisesRegex(ValueError,"OWNER_TIMER_QUIESCENCE_REQUIRED"):
                m.quiesced()
    def test_create_only_preserves_existing(self):
        with tempfile.TemporaryDirectory() as tmp:
            p=Path(tmp)/"existing"
            m.create_only(p,b"original")
            with self.assertRaises(FileExistsError):
                m.create_only(p,b"replacement")
            self.assertEqual(p.read_bytes(),b"original")
    def test_anchor_drift_denied(self):
        with self.assertRaisesRegex(ValueError,"EXACT_SOURCE_ANCHOR_DRIFT"):
            m.replace_once(b"x x",b"x",b"y")
    def test_candidate_digests_required(self):
        raw=b"80<=mstat.st_size<=65536\nos.read(mf,65537)"
        with self.assertRaisesRegex(ValueError,"EXPECTED_PUBLISHER_DIGEST_DRIFT"):
            m.expected_sources(raw,b"guard")

if __name__=="__main__":unittest.main()
