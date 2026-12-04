"""Pure offline regression of the P0 read-only critical-table row-count witness.

Real PostgreSQL, Laravel credentials and production data are NEVER used.
Only synthetic count records are supplied to the exact embedded verifier.
"""
from __future__ import annotations

import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

SCRIPT = Path(__file__).resolve().parent / "operations/prepare-main-platform-local-recovery-exact.sh"
SOURCE = SCRIPT.read_text()
BEGIN = """python3 - "$scratch/restore/source-counts.json" "$restored_counts" <<'ROWCOUNT_VERIFY'
"""
END = """
ROWCOUNT_VERIFY
"""
assert SOURCE.count(BEGIN) == 1
VERIFY = SOURCE.split(BEGIN, 1)[1].split(END, 1)[0]
PROD_COUNTS = ("users", "organizations", "entitlements")
GOOD = {"users": 5, "organizations": 4, "entitlements": 3}


class RowCountParityTest(unittest.TestCase):
    def check(self, source, restored, okay):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / "source-counts.json"
            if source is not None:
                path.write_text(source)
            result = subprocess.run(
                [sys.executable, "-", str(path), restored],
                input=VERIFY,
                capture_output=True, text=True, timeout=5, check=False,
            )
            self.assertEqual(result.returncode == 0, okay,
                             result.stdout + result.stderr)
            if okay:
                self.assertEqual(result.stdout.strip(),
                                 "LOCAL_CRITICAL_ROWCOUNT_PARITY=PASS_COUNTS_ONLY")
            else:
                self.assertIn("LOCAL_CRITICAL_ROWCOUNT_PARITY=BLOCKED", result.stderr)
                self.assertNotIn("PARITY=PASS", result.stdout)
            self.assertNotIn("PRIVATE-DATA-SENTINEL", result.stdout + result.stderr)

    def test_exact_counts_pass_without_customer_rows(self):
        self.check(json.dumps(GOOD), "5,4,3", True)

    def test_empty_critical_table_can_be_legitimate_when_exact(self):
        self.check(json.dumps({"users": 0, "organizations": 0, "entitlements": 0}),
                   "0,0,0", True)

    def test_discarded_customer_rows_are_detected(self):
        self.check(json.dumps(GOOD), "4,4,3", False)

    def test_unexpected_rows_are_detected(self):
        self.check(json.dumps(GOOD), "5,5,3", False)

    def test_missing_source_witness_fails_closed(self):
        self.check(None, "5,4,3", False)

    def test_duplicate_keys_cannot_hide_mismatched_count(self):
        self.check('{"users":999,"users":5,"organizations":4,"entitlements":3}',
                   "5,4,3", False)

    def test_false_or_float_rowcount_is_not_an_integer(self):
        for value in ('true', '5.0', '"5"', '-1', 'null'):
            with self.subTest(value=value):
                self.check('{"users":' + value +
                           ',"organizations":4,"entitlements":3}', "5,4,3", False)

    def test_missing_or_extra_table_fails(self):
        for record in ({"users": 5, "organizations": 4},
                       {**GOOD, "licenses": 7}):
            with self.subTest(record=record):
                self.check(json.dumps(record), "5,4,3", False)

    def test_restored_csv_must_be_strict_three_unsigned_numbers(self):
        for csv in ("5,4", "5,4,3\n", "5,4,3;drop", "5,4,3 ", "-1,4,3",
                    "5,,3", "5|4|3", "PRIVATE-DATA-SENTINEL"):
            with self.subTest(csv=repr(csv)):
                self.check(json.dumps(GOOD), csv, False)

    def test_oversized_or_invalid_json_fails_without_leaking_input(self):
        self.check(json.dumps(GOOD) + " " * 600, "5,4,3", False)
        self.check("PRIVATE-DATA-SENTINEL", "5,4,3", False)

    def test_critical_source_capture_is_read_only_and_witness_after_restore(self):
        for table in PROD_COUNTS:
            self.assertIn("'"+table+"'", SOURCE)
            self.assertIn("public."+table, SOURCE)
        self.assertIn("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY", SOURCE)
        self.assertIn("@fopen($countsPath, 'x')", SOURCE)
        self.assertLess(SOURCE.index("pg_restore\" --exit-on-error"),
                        SOURCE.index(BEGIN))
        self.assertLess(SOURCE.index("LOCAL_CRITICAL_ROWCOUNT_PARITY=PASS_COUNTS_ONLY"),
                        SOURCE.index("LOCAL_DISPOSABLE_POSTGRES_RESTORE PASS"))
        self.assertLess(SOURCE.index("LOCAL_DISPOSABLE_POSTGRES_RESTORE PASS"),
                        SOURCE.index("fd = os.open(archive, os.O_WRONLY | os.O_CREAT | os.O_EXCL"))


if __name__ == "__main__":
    unittest.main()
