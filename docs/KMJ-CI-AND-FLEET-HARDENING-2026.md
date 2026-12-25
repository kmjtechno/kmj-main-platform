# KMJ Main Platform — 2026 Zero-Budget CI & Fleet Hardening Runbook

## Audited Findings (CodeBridge `free_first_audit` & `connection_overview`)
1. **Staging Polling Cron Waste**: `.github/workflows/staging-vps-deploy-fixed.yml` polls every 15 minutes (`*/15 * * * *` = 96 runs/day) despite already triggering via `workflow_run` on `Staging Promotion Gate` and `workflow_dispatch`.
   - **Recommended Change**: Switch schedule to `0 */6 * * *` (4 runs/day — 95.8% reduction in idle polling).
2. **Supersedable CI Concurrency**: Add branch-scoped `concurrency` (`cancel-in-progress: true`) to PR-only verification workflows (`server-infra-ci.yml`, `bootstrap-runtime.yml`, `locked-ui-responsive-qa.yml`) while preserving non-cancellable production/recovery workflows.
3. **CloudOS `google-vps` Offline Node**: `connection_overview` reports `GATEWAY_REGISTRATION_MISSING` (`nextAction: RUN_VM_CONNECTION_DOCTOR`). Re-enroll the agent on `google-vps` without rotating unrelated tenants.
4. **Zero-Cost Policy**: Maintain `ADDITIONAL_COST=ZERO`, `SECURITY_BYPASS=NO`, and never merge red or pending CI.
