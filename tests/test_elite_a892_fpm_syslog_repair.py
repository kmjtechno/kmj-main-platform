import hashlib
import importlib.util
from pathlib import Path
import unittest
from unittest.mock import patch

ROOT=Path(__file__).resolve().parents[1]
def load(name,path):
    spec=importlib.util.spec_from_file_location(name,ROOT/path)
    m=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(m)
    return m

repair=load("repair","scripts/operations/repair-elite-a892-fpm-syslog-20261129.py")
prepare=load("prepare","scripts/operations/prepare-elite-a892-dedicated-fpm-20261128.py")

class SyslogRepairTests(unittest.TestCase):
    def test_exact_old_to_new_config(self):
        new=prepare.config_bytes()
        old=new.replace(repair.NEW_LINES,repair.OLD_LINE,1)
        self.assertEqual(hashlib.sha256(old).hexdigest(),repair.OLD_CONFIG)
        self.assertEqual(repair.proposal(old),new)

    def test_refuses_drift(self):
        with self.assertRaisesRegex(ValueError,"OLD_CONFIG_PIN"):
            repair.proposal(b"unexpected\n")

    def test_refuses_duplicate_log_setting_even_if_hash_matches(self):
        old=repair.OLD_LINE*2
        with patch.object(repair,"OLD_CONFIG",hashlib.sha256(old).hexdigest()):
            with self.assertRaisesRegex(ValueError,"OLD_CONFIG_PIN"):
                repair.proposal(old)

    def test_unit_unchanged(self):
        self.assertEqual(hashlib.sha256(prepare.unit_bytes()).hexdigest(),repair.UNIT_SHA)

if __name__=="__main__":
    unittest.main()
