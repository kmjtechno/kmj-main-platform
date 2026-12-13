import importlib.util
from pathlib import Path
import unittest

P=Path(__file__).resolve().parents[1]/"scripts/operations/activate-elite-a892-stage-route-only-20261129.py"
spec=importlib.util.spec_from_file_location("stage_route_only",P)
m=importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class StageRouteOnlyTest(unittest.TestCase):
    def headers(self):
        return {
            "strict-transport-security":["max-age=15552000"],
            "content-security-policy":["frame-ancestors 'self'; base-uri 'self'; object-src 'none'"],
            "referrer-policy":["strict-origin-when-cross-origin"],
            "x-content-type-options":["nosniff","nosniff"],
            "x-frame-options":["SAMEORIGIN"],
            "x-robots-tag":["noindex, nofollow"],
            "x-kmj-deploy-sha":[m.SHA],
            "cache-control":["no-cache, private, no-store"]
        }

    def test_accept_exact_identity_and_preserved_security(self):
        h=self.headers()
        m.validate_new(200,h,m.security(h))

    def test_reject_duplicate_sha_and_conflicting_security(self):
        h=self.headers()
        baseline=m.security(h)
        h["x-kmj-deploy-sha"].append(m.SHA)
        with self.assertRaisesRegex(ValueError,"DEPLOY_HEADER"):
            m.validate_new(200,h,baseline)
        h=self.headers()
        h["x-frame-options"].append("DENY")
        with self.assertRaisesRegex(ValueError,"SECURITY_CONFLICT"):
            m.validate_new(200,h,baseline)

    def test_reject_cache_hit_missing_no_store_and_public_cache(self):
        for change,reason in [
            ({"cache-control":["private"]},"NO_STORE"),
            ({"cache-control":["no-store, public"]},"PUBLIC_CACHE"),
            ({"cf-cache-status":["HIT"]},"CACHE_HIT")
        ]:
            h=self.headers()
            baseline=m.security(h)
            h.update(change)
            with self.assertRaisesRegex(ValueError,reason):
                m.validate_new(200,h,baseline)

    def test_effective_scope(self):
        stage=str(m.CONF).encode()
        a=b"# configuration file /etc/nginx/nginx.conf:\nhttp {}\n# configuration file "+stage+b":\nold\n"
        b=a.replace(b"\nold\n",b"\nnew\n")
        self.assertEqual(m.compare(a,b)[stage],b"new\n")
        with self.assertRaisesRegex(ValueError,"NGINX_SCOPE"):
            m.compare(a,b.replace(b"http {}",b"http {changed;}"))

if __name__=="__main__":
    unittest.main()
