import importlib.util
from pathlib import Path
import unittest

path = Path(__file__).resolve().parent / "operations/elite_collect_isolated_rollback_receipt.py"
spec = importlib.util.spec_from_file_location("isolated_receipt", path)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


def sample(**overrides):
    rows = {key: "PASS" for key in mod.PASS}
    rows.update(REHEARSAL_DATABASE="DISPOSABLE_ATTESTED", FAILURES="NONE",
                PRODUCTION_DATABASE_TOUCHED="NO",
                PRODUCTION_APPROVAL="NOT_GRANTED PRODUCTION_POINTER=UNCHANGED",
                NEW_MIGRATIONS="5", CANDIDATE_HAS_WORKSPACE_ROUTES="YES",
                CANDIDATE_HTTP_WORKSPACE_REQUIRES_LOGIN="PASS",
                SCHEMA_ROLLBACK_RESTORES_BASELINE_EXACTLY="PASS",
                SCHEMA_REAPPLY_MATCHES_FORWARD_EXACTLY="PASS")
    rows.update(overrides)
    return ("\n".join(f"{k}={v}" for k, v in rows.items()) + "\n").encode()


class IsolatedReceiptTests(unittest.TestCase):
    def test_real_contract(self):
        self.assertEqual(mod.validate_output(sample(), 5)["NEW_MIGRATIONS"], "5")

    def test_partial_output_rejected(self):
        with self.assertRaises(ValueError):
            mod.validate_output(b"PREAPPROVAL_REHEARSAL=PASS\n", 5)

    def test_duplicate_rejected(self):
        with self.assertRaisesRegex(ValueError, "DUPLICATE_MARKER"):
            mod.validate_output(sample() + b"FAILURES=NONE\n", 5)

    def test_wrong_migration_count(self):
        with self.assertRaisesRegex(ValueError, "MIGRATION_COUNT"):
            mod.validate_output(sample(), 4)

    def test_schema_or_code_rollback_failure(self):
        for key in ("SCHEMA_ROLLBACK_RESTORES_BASELINE_EXACTLY",
                    "CODE_ROLLBACK_ON_MIGRATED_SCHEMA",
                    "CANDIDATE_HTTP_WORKSPACE_REQUIRES_LOGIN"):
            with self.subTest(key=key), self.assertRaises(ValueError):
                mod.validate_output(sample(**{key: "FAIL"}), 5)

    def test_production_mutation_rejected(self):
        with self.assertRaisesRegex(ValueError, "ISOLATION_MARKER"):
            mod.validate_output(sample(PRODUCTION_DATABASE_TOUCHED="YES"), 5)

    def test_extra_failure_rejected(self):
        with self.assertRaisesRegex(ValueError, "FAILURE_MARKER"):
            mod.validate_output(sample(UNKNOWN_CHECK="FAIL:HTTP_500"), 5)


if __name__ == "__main__":
    unittest.main()
