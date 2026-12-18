"""Offline matrix fixtures; no Elite paths, keys or services."""
import importlib.util
import os
from pathlib import Path
import tempfile
import unittest

SOURCE = Path(__file__).with_name("KMJ_OFFSITE_V3_DUAL_LOCAL_HEALTH_ONEPASS_20261215.py")
spec = importlib.util.spec_from_file_location("kmj_v3_exact_five", SOURCE)
guard = importlib.util.module_from_spec(spec)
spec.loader.exec_module(guard)

LINKS = ("cloudos.kmjtechno.com", "staging.kmjtechno.com",
         "mail.kmjtechno.com", "kmjtechno.com-managed")
REGULAR = "kmjtechno.com"
FILES = ("cert.pem", "chain.pem", "fullchain.pem", "privkey.pem")
# Fixture interface only; production uses the existing SHA-pinned publisher.
PUBLISHER = b"""
import os
CERTBOT_FILES=("cert.pem","chain.pem","fullchain.pem","privkey.pem")
def certbot_link_target(rootfd,fd,relative_dir,name,allowed):
    expected="../../archive/"+relative_dir.split("/")[-1]+"/"+name[:-4]+"1.pem"
    if os.readlink(name,dir_fd=fd)!=expected:
        raise ValueError("FIXTURE_LINK_REJECTED")
"""

class Matrix(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.live = self.root / "live"
        self.live.mkdir(mode=0o700)
        (self.live / "README").write_text("fixture")
        self.previous = guard.CONFIG["letsencrypt"]
        guard.CONFIG["letsencrypt"] = self.root
        self.addCleanup(guard.CONFIG.__setitem__, "letsencrypt", self.previous)
        for lineage in LINKS:
            self.add_lineage(lineage, True)
        self.add_lineage(REGULAR, False)

    def add_lineage(self, name, linked):
        d = self.live / name
        d.mkdir(mode=0o700)
        for file in FILES:
            if linked:
                (d / file).symlink_to("../../archive/"+name+"/"+file[:-4]+"1.pem")
            else:
                (d / file).write_text("fixture")
        return d

    def verify(self):
        return guard.validate_certbot_live_matrix(PUBLISHER, expected_uid=os.getuid())

    def deny(self, code):
        with self.assertRaises(guard.Deny) as ctx:
            self.verify()
        self.assertEqual(str(ctx.exception), code)

    def test_exact_inventory(self):
        self.assertEqual(self.verify(), 20)

    def test_unknown_same_count(self):
        (self.live / LINKS[0]).rename(self.live / "unknown.example")
        self.deny("CERTBOT_UNAPPROVED_LINEAGE")

    def test_sixth_lineage(self):
        self.add_lineage("sixth.example", True)
        self.deny("CERTBOT_UNAPPROVED_LINEAGE")

    def test_old_four_lineages(self):
        d = self.live / LINKS[-1]
        for f in d.iterdir():
            f.unlink()
        d.rmdir()
        self.deny("CERTBOT_MIXED_SOURCE_MATRIX_DRIFT")

    def test_same_count_swapped_types(self):
        for lineage, make_link in ((LINKS[0], False), (REGULAR, True)):
            d = self.live / lineage
            for f in d.iterdir():
                f.unlink()
            d.rmdir()
            self.add_lineage(lineage, make_link)
        self.deny("CERTBOT_LINEAGE_ENTRY_KIND_DRIFT")

    def test_mixed_lineage(self):
        p = self.live / LINKS[0] / "cert.pem"
        p.unlink()
        p.write_text("fixture")
        self.deny("CERTBOT_LINEAGE_ENTRY_KIND_DRIFT")

    def test_group_writable(self):
        (self.live / LINKS[0]).chmod(0o770)
        self.deny("CERTBOT_LIVE_LINEAGE_UNTRUSTED")

    def test_bad_link_propagates(self):
        p = self.live / LINKS[-1] / "cert.pem"
        p.unlink()
        p.symlink_to("../../archive/other.example/cert1.pem")
        with self.assertRaisesRegex(ValueError, "FIXTURE_LINK_REJECTED"):
            self.verify()

if __name__ == "__main__":
    unittest.main()
