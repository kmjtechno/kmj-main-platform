"""Offline transformation fixtures. Never access Elite, live backup or keys."""
import importlib.util
from pathlib import Path
import unittest

spec=importlib.util.spec_from_file_location("candidate",Path(__file__).with_name("prepare_kmj_v3_manifest_capacity_20261215.py"))
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

PUBLISHER=b'''def certbot_link_target(*args):
    return None
def read(mf,mstat):
    if not 80<=mstat.st_size<=65536:
        raise ValueError("MANIFEST_SIZE_UNEXPECTED")
    return os.read(mf,65537)
'''
GUARD=(f'''BASE="{m.BASE}"
ROOT="{m.OLD_RUNTIME}"
PIN="{m.PINS[m.PUB]}"
def append(mf,mstat,fd,builder,fresh):
    try:
        if mstat.st_size>64000:raise Deny("DAILY_MANIFEST_OVERSIZE")
        body=os.read(mf,64001)
    finally:
        os.close(mf)
    if body:
        builder.new_private_file(fd,"SHA256SUMS.new",fresh)
''').encode()

class Capacity(unittest.TestCase):
    def test_exact_publisher_transform(self):
        self.assertEqual(m.patch_publisher(PUBLISHER),PUBLISHER.replace(
            b"80<=mstat.st_size<=65536",b"80<=mstat.st_size<=16777216").replace(
            b"os.read(mf,65537)",b"os.read(mf,16777217)"))

    def test_observed_manifest_and_upper_bound(self):
        from types import SimpleNamespace
        from unittest.mock import Mock
        reader=Mock(return_value=b"x")
        ns={"os":SimpleNamespace(read=reader)}
        exec(m.patch_publisher(PUBLISHER),ns)
        ns["read"](1,SimpleNamespace(st_size=94843))
        reader.assert_called_once_with(1,16777217)
        with self.assertRaisesRegex(ValueError,"MANIFEST_SIZE_UNEXPECTED"):
            ns["read"](1,SimpleNamespace(st_size=16777217))

    def test_ambiguous_anchor_denied(self):
        with self.assertRaisesRegex(m.Deny,"MANIFEST_SOURCE_ANCHOR_DRIFT"):
            m.patch_publisher(PUBLISHER+b"# os.read(mf,65537)\n")

    def test_missing_certbot_denied(self):
        with self.assertRaisesRegex(m.Deny,"CERTBOT_PUBLISHER_CONTRACT_REQUIRED"):
            m.patch_publisher(PUBLISHER.replace(b"certbot_link_target",b"other"))

    def test_guard_uses_separate_paths_and_new_pin(self):
        raw=m.patch_guard(GUARD,"a"*64)
        self.assertIn(str(m.NEW_BASE).encode(),raw)
        self.assertIn(str(m.NEW_RUNTIME).encode(),raw)
        self.assertIn(b"a"*64,raw)
        self.assertIn(b"if len(fresh)>16777216",raw)
        self.assertIn(b"os.read(mf,16777217)",raw)
        self.assertNotIn(b"64001",raw)

    def test_missing_guard_anchor_denied(self):
        with self.assertRaisesRegex(m.Deny,"MANIFEST_SOURCE_ANCHOR_DRIFT"):
            m.patch_guard(GUARD.replace(b"64001",b"64002"),"a"*64)

if __name__=="__main__":unittest.main()
