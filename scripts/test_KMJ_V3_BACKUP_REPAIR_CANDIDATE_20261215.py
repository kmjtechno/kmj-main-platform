"""No-root repair transformation regression tests."""
import hashlib
import importlib.util
from pathlib import Path
import tempfile
import os
import unittest
from unittest.mock import patch

HERE=Path(__file__).parent
spec=importlib.util.spec_from_file_location("repair",HERE/"KMJ_V3_BACKUP_REPAIR_CANDIDATE_20261215.py")
r=importlib.util.module_from_spec(spec)
spec.loader.exec_module(r)

class RepairTests(unittest.TestCase):
    def test_runner_exact_transform_and_matrix(self):
        for name in ("KMJ_OFFSITE_V3_DUAL_LOCAL_HEALTH_ONEPASS_20261117.py",
                     "KMJ_OFFSITE_V3_DUAL_LOCAL_HEALTH_ONEPASS_20261126.py"):
            raw=(HERE/name).read_bytes()
            # Repository fixtures may differ from the installed owner-pinned bytes.
            # Only the test injects the fixture digest; production pins stay fixed.
            with patch.dict(r.RUNNERS,{Path("/fixture.py"):r.sha(raw)}):
                candidate=r.patch_runner(raw,"e"*64)
            self.assertIn(b"lineages!=5 or count!=20 or links!=16",candidate)
            self.assertIn(b"CERTBOT_LINEAGE_NOT_PINNED",candidate)
            self.assertEqual(candidate.count(b"CERTBOT_LINEAGE_TYPE_DRIFT"),2)
            self.assertIn(b"if len(fresh)>262144",candidate)
            self.assertIn(b'body=os.read(mf,262145)',candidate)
            self.assertNotIn(str(r.OLD_RUNTIME).encode(),candidate)
            self.assertIn(b"e"*64,candidate)

    def test_exact_matrix_real_files(self):
        raw=(HERE/"KMJ_OFFSITE_V3_DUAL_LOCAL_HEALTH_ONEPASS_20261126.py").read_bytes()
        with patch.dict(r.RUNNERS,{Path("/fixture.py"):r.sha(raw)}):
            code=r.patch_runner(raw,"e"*64)
        scope={"__name__":"fixture","__file__":str(HERE/"fixture.py")}
        exec(compile(code,"fixture.py","exec"),scope)
        publisher=b"""CERTBOT_FILES=("cert.pem","chain.pem","fullchain.pem","privkey.pem")
def certbot_link_target(*args): return ("target","digest")
"""
        with tempfile.TemporaryDirectory() as t:
            root=Path(t)
            live=root/"live";live.mkdir(mode=0o700)
            for lineage,typ in r.MATRIX.items():
                d=live/lineage;d.mkdir(mode=0o700)
                for name in ("cert.pem","chain.pem","fullchain.pem","privkey.pem"):
                    if typ=="link":
                        os.symlink("../../archive/"+lineage+"/"+name,d/name)
                    else:
                        (d/name).write_bytes(b"fixture")
            scope["CONFIG"]["letsencrypt"]=root
            self.assertEqual(scope["validate_certbot_live_matrix"](publisher,expected_uid=os.getuid()),20)
            (live/"mail.kmjtechno.com").rename(live/"foreign.kmjtechno.com")
            with self.assertRaisesRegex(scope["Deny"],"CERTBOT_LINEAGE_NOT_PINNED"):
                scope["validate_certbot_live_matrix"](publisher,expected_uid=os.getuid())
            (live/"foreign.kmjtechno.com").rename(live/"mail.kmjtechno.com")
            f=live/"mail.kmjtechno.com"/"cert.pem"
            f.unlink();f.write_bytes(b"fixture")
            with self.assertRaisesRegex(scope["Deny"],"CERTBOT_LINEAGE_TYPE_DRIFT"):
                scope["validate_certbot_live_matrix"](publisher,expected_uid=os.getuid())

    def test_publisher_two_bounded_read_sites(self):
        # Shape fixture for the installed, independently pinned publisher.
        raw=b"""def check(st,f,mstat,mf):
    if not 80<=st.st_size<=65536: raise ValueError()
    raw=os.read(f,65537)
    if not 80<=mstat.st_size<=65536: raise ValueError()
    data=os.read(mf,65537)
    return raw,data
"""
        with patch.dict(r.PINS,{r.PUBLISHER:r.sha(raw)}):
            new=r.patch_publisher(raw)
        self.assertEqual(new.count(b"st_size<=262144"),2)
        self.assertEqual(new.count(b",262145)"),2)
        self.assertNotIn(b"65536",new)

    def test_fail_closed_pins_and_anchors(self):
        with self.assertRaisesRegex(r.Deny,"PUBLISHER_PIN_DRIFT"):
            r.patch_publisher(b"bad")
        with self.assertRaisesRegex(r.Deny,"RUNNER_PIN_DRIFT"):
            r.patch_runner(b"bad","e"*64)
        with self.assertRaisesRegex(r.Deny,"REVIEW_SOURCE_ANCHOR_DRIFT"):
            r.once("aa","a","b")
        with self.assertRaisesRegex(r.Deny,"REVIEW_SOURCE_ANCHOR_DRIFT"):
            r.once("a","x","b")

if __name__=="__main__":
    unittest.main()
