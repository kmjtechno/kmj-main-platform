from __future__ import annotations

import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
DEPLOY_WORKFLOW = ROOT / ".github" / "workflows" / "staging-vps-deploy-fixed.yml"
RECOVERY_WORKFLOW = ROOT / ".github" / "workflows" / "staging-deploy-recovery.yml"
AUTH_SMOKE_WORKFLOW = ROOT / ".github" / "workflows" / "staging-authenticated-smoke.yml"
DELIVERY_FINALIZER_WORKFLOW = ROOT / ".github" / "workflows" / "delivery-status-finalizer.yml"
BOOTSTRAP = ROOT / "apps" / "platform" / "bootstrap" / "app.php"
SERVER_BOOTSTRAP = ROOT / "infra" / "server" / "KMJ_SERVER_BOOTSTRAP.sh"


class StagingMonitorContractTests(unittest.TestCase):
    def test_public_monitoring_routes_are_not_registered_on_live_surface(self):
        bootstrap = BOOTSTRAP.read_text(encoding="utf-8")
        self.assertNotIn("routes/staging-monitoring.php", bootstrap)

    def test_staging_deploy_uses_public_exact_sha_evidence_without_ssh(self):
        workflow = DEPLOY_WORKFLOW.read_text(encoding="utf-8")

        self.assertIn("x-kmj-deploy-sha", workflow.lower())
        self.assertIn("VPS systemd auto-deploy timer", workflow)
        self.assertIn("https://staging.kmjtechno.com/products", workflow)
        self.assertIn(
            "https://staging.kmjtechno.com/products/kmj-calibration-pro",
            workflow,
        )
        self.assertIn("assert_dom 'root' 'Explore KMJ products'", workflow)
        self.assertIn("assert_dom 'products' 'Explore product'", workflow)
        self.assertIn("Staging UI assertion failed", workflow)
        self.assertNotIn("STAGING_SSH_PRIVATE_KEY", workflow)
        self.assertNotIn("ssh -i", workflow)
        self.assertLess(
            workflow.index("      - name: Verify staging TLS identity"),
            workflow.index("      - name: Prepare staging browser"),
            "Certificate identity must fail before browser prep or expensive QA",
        )
        self.assertIn("DNS:$host", workflow)
        self.assertNotIn("curl -k", workflow)
        self.assertNotIn("ops/staging/verify-monitor.py", workflow)
        health = workflow.split(
            "      - name: Verify staging HTTP health", 1
        )[1].split("      - name: Verify native Main Platform root", 1)[0]
        self.assertNotIn("--location", health)
        self.assertIn("never follow a redirect into production", health)
        self.assertNotIn("https://staging.kmjtechno.com/info", workflow)

    def test_staging_readback_requires_strict_same_origin_sha_and_http_200(self):
        workflow = DEPLOY_WORKFLOW.read_text(encoding="utf-8")
        step = workflow.split(
            "      - name: Wait for VPS auto-deploy exact commit", 1
        )[1].split("      - name: Verify staging HTTP health", 1)[0]

        # All decisions must be made on the exact final staging response,
        # never on a redirected production host or the last of two SHA headers.
        self.assertIn("scripts/operations/check-staging-readback.py", step)
        self.assertIn("--expected \"$DEPLOY_SHA\"", step)
        self.assertIn("--headers \"$headers\"", step)
        self.assertIn("--status \"$http_status\"", step)
        self.assertIn("--write-out '%{http_code}'", step)
        self.assertNotIn("--location", step)
        self.assertNotIn("awk -F", step)
        self.assertIn('if [ "$curl_status" -eq 60 ]', step)
        self.assertIn('echo "actual_sha=$DEPLOY_SHA"', step)

    def test_external_staging_tls_sha_diagnosis_is_read_only_and_fail_closed(self):
        workflow = (
            ROOT / ".github" / "workflows" / "staging-external-tls-sha-evidence.yml"
        ).read_text(encoding="utf-8")
        self.assertIn("  workflow_dispatch:", workflow)
        self.assertNotIn("  workflow_run:", workflow)
        self.assertNotIn("workflows: ['Staging Promotion Gate']", workflow)
        self.assertNotIn("github.event.workflow_run", workflow)
        self.assertIn("printf -- '- Approved SHA:", workflow)
        self.assertIn("persist-credentials: false", workflow)
        self.assertIn("ref: staging-approved", workflow)
        self.assertNotIn("APPROVED_SHA_DRIFT", workflow)
        self.assertIn("103.212.136.154", workflow)
        self.assertIn("TLS_SAN_MISMATCH", workflow)
        self.assertIn("TLS_CHAIN_OR_HOST_INVALID", workflow)
        self.assertIn("check-staging-readback.py", workflow)
        self.assertIn('--expected "$EXPECTED_STAGING_SHA"', workflow)
        self.assertIn("--proto '=https'", workflow)
        self.assertIn("--write-out '%{http_code}'", workflow)
        self.assertIn("PRODUCTION_DEPLOYMENT=NOT_ATTEMPTED", workflow)
        self.assertNotIn("environment: staging", workflow)
        self.assertNotIn("secrets.", workflow)
        self.assertNotIn("--location", workflow)
        self.assertNotIn("curl -k", workflow)
        self.assertNotIn("sudo ", workflow)
        self.assertNotIn("git push", workflow)

    def test_server_bootstrap_remains_the_staging_deploy_authority(self):
        bootstrap = SERVER_BOOTSTRAP.read_text(encoding="utf-8")

        self.assertIn('DEPLOY_BRANCH="${KMJ_DEPLOY_BRANCH:-staging-approved}"', bootstrap)
        self.assertIn("kmj-stage-deploy.timer", bootstrap)
        self.assertIn("OnUnitActiveSec=2min", bootstrap)
        self.assertIn(r'SUCCESS_FILE="\$HOME/.kmj-stage-last-success"', bootstrap)
        self.assertIn(r'git -C "\$REPO_DIR" reset --hard "origin/\$BRANCH"', bootstrap)

    def test_authenticated_surface_smoke_no_longer_depends_on_vps_ssh(self):
        workflow = AUTH_SMOKE_WORKFLOW.read_text(encoding="utf-8")

        self.assertIn("runs-on: ubuntu-latest", workflow)
        self.assertIn("staging:smoke-authenticated-surfaces", workflow)
        self.assertIn("DB_CONNECTION: sqlite", workflow)
        self.assertNotIn("STAGING_SSH_PRIVATE_KEY", workflow)
        self.assertNotIn("ssh -i", workflow)

    def test_staging_recovery_no_longer_depends_on_offline_runner(self):
        workflow = RECOVERY_WORKFLOW.read_text(encoding="utf-8")

        self.assertIn("runs-on: ubuntu-latest", workflow)
        self.assertNotIn("kmj-main-platform-ci", workflow)
        self.assertIn("rerun-failed-jobs", workflow)

    def test_staging_recovery_blocks_terminal_tls_and_defers_to_pinned_repair(self):
        workflow = RECOVERY_WORKFLOW.read_text(encoding="utf-8")
        fixed_repair = (
            ROOT / ".github" / "workflows" / "staging-tls-repair-execute.yml"
        ).read_text(encoding="utf-8")

        self.assertIn("environment: staging", workflow)
        self.assertIn(r"Certificate does not cover staging\.kmjtechno\.com", workflow)
        self.assertIn("STAGING_RECOVERY=BLOCKED TLS_CERTIFICATE_IDENTITY_MISMATCH", workflow)
        self.assertIn("STAGING_RETRY=SKIPPED TERMINAL_TLS_ERROR", workflow)
        self.assertIn(
            "exit 1",
            workflow.split("name: Preserve TLS blocker", 1)[1].split(
                "name: Re-run failed staging deployment jobs", 1
            )[0],
        )
        self.assertIn("steps.classify.outputs.tls_repair == 'false'", workflow)
        self.assertIn("steps.classify.outputs.owner_sha_mismatch == 'false'", workflow)
        self.assertIn("STAGING_RECOVERY=BLOCKED UNAPPROVED_OWNER_SHA", workflow)
        self.assertIn("STAGING_RETRY=SKIPPED UNAPPROVED_OWNER_SHA", workflow)
        self.assertIn("steps.classify.outputs.owner_sha_mismatch == 'true'", workflow)
        self.assertNotIn("STAGING_SSH_PRIVATE_KEY", workflow)
        self.assertNotIn("ssh-keyscan -", workflow)
        self.assertNotIn("sudo -n /root/KMJ_STAGE_TLS_REPAIR.sh", workflow)
        self.assertNotIn("KMJ_STAGE_DOMAIN=", workflow)
        self.assertNotIn("KMJ_PRODUCTION_DOMAIN=", workflow)
        self.assertIn("/root/KMJ_STAGE_TLS_REPAIR.sh", fixed_repair)
        self.assertIn("StrictHostKeyChecking=yes", fixed_repair)
        self.assertIn("SCRIPT_SHA_MISMATCH", fixed_repair)

    def test_worker_completion_has_delivery_status_finalizer(self):
        workflow = DELIVERY_FINALIZER_WORKFLOW.read_text(encoding="utf-8")

        self.assertIn("workflow_run:", workflow)
        self.assertIn('workflows: ["Autonomous Execution Worker"]', workflow)
        self.assertIn("types: [completed]", workflow)
        self.assertIn("scripts/delivery_control_bridge.py", workflow)
        self.assertIn(
            "runs-on: [self-hosted, linux, x64, kmj-main-platform-ci]",
            workflow,
        )


if __name__ == "__main__":
    unittest.main()
