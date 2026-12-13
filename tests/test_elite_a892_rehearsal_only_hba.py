import importlib.util
from pathlib import Path
import hashlib
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
P = ROOT/"scripts/operations/prepare-elite-a892-rehearsal-only-hba-20261129.py"
spec = importlib.util.spec_from_file_location("a892_rehearsal_hba", P)
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)


class RehearsalOnlyHbaTest(unittest.TestCase):
    def test_preserves_complete_original_bytes(self):
        old = b"# previous isolation\nlocal all postgres peer\n"
        with patch.object(m, "BASELINE", hashlib.sha256(old).hexdigest()):
            new = m.proposed(old)
        self.assertEqual(new, m.h.prefix(m.NAME)+old)
        self.assertIn(b"host all kmj_rehearsal_a892b0d5d851 all reject", new)
        self.assertIn(b"127.0.0.1/32 scram-sha-256", new)

    def test_rejects_drift_and_duplicate(self):
        with self.assertRaisesRegex(ValueError, "HBA_BASELINE_DRIFT"):
            m.proposed(b"unexpected")
        old = m.h.prefix(m.NAME)
        with patch.object(m, "BASELINE", hashlib.sha256(old).hexdigest()):
            with self.assertRaisesRegex(ValueError, "REHEARSAL_HBA_ALREADY_REFERENCED"):
                m.proposed(old)

    def test_production_approval_is_not_rewritten(self):
        source = P.read_text()
        self.assertIn("PRODUCTION_APPROVAL_DRIFT", source)
        self.assertIn("OWNER_APPROVES_A892_REHEARSAL_ONLY_HBA", source)
        self.assertIn('h.atomic_replace(path, new, old, path.lstat())', source)
        self.assertIn('h.verify(NAME)', source)
        self.assertNotIn("APPROVAL.write", source)

if __name__ == "__main__":
    unittest.main()
