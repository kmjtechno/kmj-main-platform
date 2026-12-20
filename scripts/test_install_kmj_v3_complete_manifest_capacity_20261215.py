"""Offline regression tests for both actual manifest capacity anchors."""
import importlib.util
from pathlib import Path
import unittest
from unittest.mock import Mock, patch
from types import SimpleNamespace

spec=importlib.util.spec_from_file_location("complete",Path(__file__).with_name("install_kmj_v3_complete_manifest_capacity_20261215.py"))
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

PUB=b'''def snapshot_manifest(fd,uid):
    f,st=regular(fd,"SHA256SUMS",{uid},restricted=True)
    try:
        if not 80<=st.st_size<=65536:
            raise Deny("SNAPSHOT_MANIFEST_SIZE_UNEXPECTED")
        raw=os.read(f,65537)
        if len(raw)!=st.st_size:
            raise Deny("SNAPSHOT_MANIFEST_CHANGED")
        return raw
    finally:os.close(f)

def pgdump_and_manifest(mf,mstat):
    if not 80<=mstat.st_size<=16777216:
        raise Deny("MANIFEST_SIZE_UNEXPECTED")
    return os.read(mf,16777217)
'''
GUARD=(f'''BASE="{m.BASE}"
ROOT="{m.OLD_RUNTIME}"
PIN="{m.PINS[m.PUB]}"
def append(mf,fresh):
    if len(fresh)>16777216:raise Deny("DAILY_MANIFEST_OVERSIZE_AFTER_APPEND")
    return os.read(mf,16777217)
''').encode()

class CompleteManifest(unittest.TestCase):
    def test_two_readers_consistent(self):
        pub,guard=m.expected_sources(PUB,GUARD)
        self.assertEqual(pub,PUB.replace(b"80<=st.st_size<=65536",b"80<=st.st_size<=16777216").replace(b"os.read(f,65537)",b"os.read(f,16777217)"))
        self.assertIn(m.digest(pub).encode(),guard)
        self.assertIn(str(m.NEW_BASE).encode(),guard)
        self.assertIn(str(m.NEW_RUNTIME).encode(),guard)
    def test_physical_size_accepted_both_readers(self):
        pub,_=m.expected_sources(PUB,GUARD)
        body=b"x"*94843
        meta=SimpleNamespace(st_size=len(body))
        fake=SimpleNamespace(read=Mock(return_value=body),close=Mock())
        ns={"os":fake,"Deny":ValueError,"regular":Mock(return_value=(7,meta))}
        exec(pub,ns)
        self.assertEqual(ns["snapshot_manifest"](1,0),body)
        self.assertEqual(ns["pgdump_and_manifest"](7,meta),body)
        self.assertEqual(fake.read.call_count,2)
        fake.read.assert_called_with(7,16777217)
    def test_upper_bound_rejected(self):
        pub,_=m.expected_sources(PUB,GUARD)
        meta=SimpleNamespace(st_size=16777217)
        fake=SimpleNamespace(read=Mock(),close=Mock())
        ns={"os":fake,"Deny":ValueError,"regular":Mock(return_value=(7,meta))}
        exec(pub,ns)
        with self.assertRaisesRegex(ValueError,"SNAPSHOT_MANIFEST_SIZE_UNEXPECTED"):
            ns["snapshot_manifest"](1,0)
        with self.assertRaisesRegex(ValueError,"MANIFEST_SIZE_UNEXPECTED"):
            ns["pgdump_and_manifest"](7,meta)
        fake.read.assert_not_called()
    def test_truncated_manifest_rejected(self):
        pub,_=m.expected_sources(PUB,GUARD)
        ns={"os":SimpleNamespace(read=Mock(return_value=b"x"),close=Mock()),
            "Deny":ValueError,"regular":Mock(return_value=(7,SimpleNamespace(st_size=94843)))}
        exec(pub,ns)
        with self.assertRaisesRegex(ValueError,"SNAPSHOT_MANIFEST_CHANGED"):
            ns["snapshot_manifest"](1,0)
    def test_legacy_anchor_drift_denied(self):
        with self.assertRaisesRegex(ValueError,"EXACT_SOURCE_ANCHOR_DRIFT"):
            m.expected_sources(PUB.replace(b"65537",b"65538"),GUARD)
    def test_remaining_old_limit_denied(self):
        with self.assertRaisesRegex(ValueError,"LEGACY_MANIFEST_LIMIT_REMAINS"):
            m.expected_sources(PUB.replace(b"return raw",b"if len(raw)>65536:raise Deny('old')\n        return raw"),GUARD)
    def test_first_validator_not_repaired_denied(self):
        with self.assertRaisesRegex(ValueError,"FIRST_VALIDATOR_NOT_REPAIRED"):
            m.expected_sources(PUB.replace(b"80<=mstat.st_size<=16777216",b"80<=mstat.st_size<=65536"),GUARD)
    def test_confirmation_before_mutation(self):
        with patch.object(m.os,"open") as op:
            with self.assertRaisesRegex(ValueError,"EXPLICIT_OWNER_CONFIRMATION_REQUIRED"):
                m.apply("wrong",None,None)
            op.assert_not_called()

if __name__=="__main__":unittest.main()
