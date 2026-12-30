"""Static + negative tests for the nonproduction PG18 Laravel rehearsal."""
from __future__ import annotations

import os
from pathlib import Path
import subprocess
import unittest

ROOT = Path(__file__).resolve().parents[1]
SCRIPT = ROOT / "scripts/ci/verify-postgres18-laravel.sh"
WORKFLOW = ROOT / ".github/workflows/disposable-postgres18-laravel.yml"
UPGRADE = ROOT / "scripts/ci/verify-postgres18-populated-upgrade.sh"


class PG18Contract(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.script = SCRIPT.read_text(encoding="utf-8")
        cls.workflow = WORKFLOW.read_text(encoding="utf-8")
        cls.upgrade = UPGRADE.read_text(encoding="utf-8")

    def test_bash_syntax(self):
        p = subprocess.run(["bash", "-n", str(SCRIPT)], capture_output=True, text=True)
        self.assertEqual(p.returncode, 0, p.stderr)

    def test_refuses_invalid_sha_without_running_docker(self):
        env = dict(os.environ, GITHUB_ACTIONS="true", RUNNER_TEMP="/tmp")
        p = subprocess.run(["bash", str(SCRIPT), "not-a-commit"],
                           cwd=ROOT, env=env, capture_output=True, text=True)
        self.assertNotEqual(p.returncode, 0)
        self.assertIn("invalid source SHA", p.stdout)
        self.assertNotIn("docker pull", p.stdout)

    def test_requires_github_actions_context(self):
        env = dict(os.environ, GITHUB_ACTIONS="false", RUNNER_TEMP="/tmp")
        p = subprocess.run(["bash", str(SCRIPT), "a" * 40],
                           cwd=ROOT, env=env, capture_output=True, text=True)
        self.assertNotEqual(p.returncode, 0)
        self.assertIn("GitHub-hosted CI context required", p.stdout)

    def test_strict_network_and_actual_pg18_are_checked(self):
        for marker in ("--network none", "listen_addresses=''",
                       "unix_socket_directories=/var/run/postgresql",
                       "PG18_PDO_PRIVATE_SOCKET=PASS",
                       "server_version", "server_version_num",
                       "pg_uid=", "sudo chown"):
            self.assertIn(marker, self.script, marker)

    def test_full_application_and_rollback_are_required(self):
        for marker in ("php artisan migrate --force",
                       "php artisan test --testsuite=Feature",
                       "php artisan migrate:rollback",
                       "PG18_LARAVEL_ISOLATED_ACCEPTANCE=PASS",
                       "PG18_FULL_LARAVEL_FEATURE_SUITE=PASS",
                       "PG18_LARAVEL_ROLLBACK=PASS"):
            self.assertIn(marker, self.script, marker)

    def test_no_production_deploy_or_credentials(self):
        for prohibited in ("systemctl ", "ln -sfn ", "pg_dump ", "psql -h kmjtechno.com",
                           "artisan db:wipe", "DB_HOST=kmjtechno.com",
                           "POSTGRES_HOST_AUTH_METHOD=trust"):
            self.assertNotIn(prohibited, self.script)
        self.assertIn("PRODUCTION_DATABASE_TOUCHED=NO", self.script)
        self.assertEqual(self.script.count("psql -h /var/run/postgresql"), 3)
        self.assertNotIn("psql -h 127.0.0.1", self.script)

    def test_populated_upgrade_script_syntax_and_isolation(self):
        self.assertEqual(subprocess.run(["bash", "-n", str(UPGRADE)],
                                        capture_output=True).returncode, 0)
        for marker in (
            "kmj_upgrade_qa", "kmj-pg18-laravel-ci",
            "GITHUB_ACTIONS", "NetworkMode",
            "2026_12_20_161500_create_sales_enquiries_table",
            "PG18_SALES_INITIAL_ROLLBACK=PASS",
            "PG18_SALES_POPULATED_UPGRADE=PASS",
            "PG18_SALES_FINAL_ROLLBACK=PASS",
            "2026_12_22_090000_create_omnidesk_desktop_link_grants",
            "PG18_DESKTOP_LINK_INITIAL_ROLLBACK=PASS",
            "PG18_DESKTOP_LINK_POPULATED_UPGRADE=PASS",
            "PG18_DESKTOP_LINK_FINAL_ROLLBACK=PASS",
            "migrate:rollback --step=19",
            "2026_12_29_181000_create_platform_support_cases",
            "PG18_SUPPORT_INITIAL_ROLLBACK=PASS",
            "PG18_SUPPORT_POPULATED_UPGRADE=PASS",
            "PG18_SUPPORT_FINAL_ROLLBACK=PASS",
            "PG18_SUPPORT_PREDECESSOR=FAIL",
            "check_support_schema",
            "check_support_removed",
            "UNIQUE (case_id, revision)",
            "2026_12_30_103000_create_sales_conversion_records_table",
            "PG18_CONVERSION_INITIAL_ROLLBACK=PASS",
            "PG18_CONVERSION_POPULATED_UPGRADE=PASS",
            "PG18_CONVERSION_FINAL_ROLLBACK_PRESERVED_PARENT=PASS",
            "PG18_CONVERSION_PREDECESSOR=FAIL",
            "check_conversion_schema",
            "check_conversion_removed",
            "UNIQUE (invoice_reference)",
            "2026_12_29_190400_create_platform_staff_pay_statements",
            "PG18_PAYROLL_INITIAL_ROLLBACK=PASS",
            "PG18_PAYROLL_POPULATED_UPGRADE=PASS",
            "PG18_PAYROLL_FINAL_ROLLBACK_PRESERVED_WORKFORCE=PASS",
            "PG18_PAYROLL_PREDECESSOR=FAIL",
            "check_payroll_schema",
            "check_payroll_removed",
            "2026_12_29_190200_create_platform_staff_workforce_records",
            "PG18_WORKFORCE_INITIAL_ROLLBACK=PASS",
            "PG18_WORKFORCE_POPULATED_UPGRADE=PASS",
            "PG18_WORKFORCE_FINAL_ROLLBACK_PRESERVED_STAFF=PASS",
            "PG18_WORKFORCE_PREDECESSOR=FAIL",
            "check_workforce_schema",
            "check_workforce_removed",
            "2026_12_29_180000_create_platform_staff_directory",
            "PG18_STAFF_POPULATED_UPGRADE=PASS",
            "PG18_STAFF_FINAL_ROLLBACK=PASS",
            "PG18_STAFF_PREDECESSOR=FAIL",
            "check_staff_schema",
            "check_staff_removed",
            "check_desktop_link_schema",
            "check_desktop_link_removed",
            "PG18_UPGRADE_BLOCKED=UNREVIEWED_NEW_MIGRATION",
            "PG18_UPGRADE_PRESERVED_LICENSE_TENANTS=PASS",
            "PG18_UPGRADE_ROLLBACK_PRESERVED_TENANTS=PASS",
            "PG18_POPULATED_PRIOR_SCHEMA_UPGRADE=PASS",
            "VENDOR.PREUPGRADE.A", "VENDOR.PREUPGRADE.B",
            "latest", "expected", "LIMIT 10", "migrate:rollback --step=10",
            "2026_12_06_203000_add_kmj_mail_attachment_manifest",
            "2026_12_06_201500_add_native_dispatch_fence_to_ai_model_device_consents",
            "PG18_UPGRADE_NATIVE_DISPATCH_FENCE=PASS",
            "2026_12_06_193000_create_ai_model_device_token_bindings",
            "PG18_UPGRADE_DEVICE_BINDINGS_EMPTY=PASS",
            "PG18_UPGRADE_LEGACY_ATTACHMENT_MANIFEST=PASS",
            "2026_12_06_200000_create_kmj_mail_draft_attachments",
            "PG18_UPGRADE_PRIVATE_ATTACHMENT_TABLE_EMPTY=PASS",
            "2026_12_06_190000_add_external_mail_recipient_extras",
            "PG18_UPGRADE_PRESERVED_LEGACY_MAIL=PASS",
            "PG18_UPGRADE_ROLLBACK_PRESERVED_LEGACY_MAIL=PASS",
        ):
            self.assertIn(marker, self.upgrade, marker)
        self.assertIn("--network none", self.script)
        self.assertIn("apps/platform/app/Support/IndiaDateDisplay.php", self.workflow)
        self.assertIn("apps/platform/tests/Feature/IndiaDateDisplayTest.php", self.workflow)
        self.assertIn("verify-postgres18-populated-upgrade.sh", self.script)
        self.assertIn("PG18_POPULATED_UPGRADE_ISOLATED=PASS", self.script)
        self.assertNotIn("MAIL_HOST=", self.upgrade)
        self.assertNotIn("DB_HOST=kmjtechno.com", self.upgrade)

    def test_populated_upgrade_refuses_invalid_identity_before_docker(self):
        env = dict(os.environ, GITHUB_ACTIONS="true", RUNNER_TEMP="/tmp",
                   DB_CONNECTION="pgsql", DB_DATABASE="kmj_release_qa",
                   DB_HOST="/tmp/not-a-valid-socket", DB_URL="")
        p = subprocess.run(["bash", str(UPGRADE), "bad-sha",
                            "kmj-pg18-laravel-ci", "/tmp/not-a-valid-socket"],
                           cwd=ROOT, env=env, capture_output=True, text=True)
        self.assertNotEqual(p.returncode, 0)
        self.assertIn("INVALID_SOURCE_SHA", p.stdout)
        self.assertNotIn("docker", p.stdout)
        p = subprocess.run(["bash", str(UPGRADE), "a" * 40,
                            "kmj-pg18-laravel-ci", "/tmp/not-a-valid-socket"],
                           cwd=ROOT, env=env, capture_output=True, text=True)
        self.assertNotEqual(p.returncode, 0)
        self.assertIn("UNTRUSTED_SOCKET", p.stdout)

    def test_workflow_is_read_only_and_exact_head(self):
        self.assertIn("contents: read", self.workflow)
        self.assertIn("persist-credentials: false", self.workflow)
        self.assertIn("pull_request:", self.workflow)
        self.assertIn("  push:", self.workflow)
        self.assertIn("      - integration/main-platform-all-features-20261205", self.workflow)
        # A single source feature branch may trigger missing PR-sync tests;
        # protected main and production remain outside the push fallback.
        self.assertNotIn("      - main\n", self.workflow)
        self.assertNotIn("pull_request_target:", self.workflow)
        self.assertIn("timeout-minutes: 30", self.workflow)
        self.assertIn("SOURCE_SHA:", self.workflow)
        self.assertIn("verify-postgres18-laravel.sh", self.workflow)


if __name__ == "__main__":
    unittest.main()
