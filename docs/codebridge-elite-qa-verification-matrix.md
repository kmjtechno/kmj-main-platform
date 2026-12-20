# KMJ CodeBridge ELITE Control Surface QA Verification Matrix

## Scope

Verifies authorization, tenant isolation, plan/concurrency limits, offline GitHub fail-closed behavior, and signed staging/production release gates across the Customer Control Center and Super Admin Owner Console.

## Verified Test Matrix

| Security / Functional Control | Automated Evidence | Expected Fail-Closed Outcome |
| --- | --- | --- |
| Same-tenant admin pause/resume/revoke | `TenantEliteControlPolicyServiceTest::test_allows_same_tenant_admin_device_pause` | Allowed with `scope=tenant_control`, `audit_required=true`, 64-char SHA-256 `policy_fingerprint`. |
| Cross-tenant customer access denial | `TenantEliteControlPolicyServiceTest::test_blocks_cross_tenant_customer_action` | Denied with `CROSS_TENANT_FORBIDDEN`. |
| Super Admin cross-tenant break-glass | `TenantEliteControlPolicyServiceTest::test_requires_break_glass_reason_for_cross_tenant_super_admin` | Denied (`BREAK_GLASS_REASON_REQUIRED`) if reason `< 12` chars; audited `super_admin_break_glass` when valid. |
| Suspended tenant & owner-locked guard | `TenantEliteControlPolicyServiceTest::test_enforces_suspended_and_owner_locked_policies` | Non-read actions denied (`TENANT_SUSPENDED`), write lanes forced false; resume denied (`OWNER_POLICY_LOCKED`). |
| Audit payload secret redaction | `TenantEliteControlPolicyServiceTest::test_sanitizes_sensitive_keys_in_audit_summary` | Sensitive keys (`token`, `secret`, `authorization`) redacted to `[REDACTED]`. |
| Accessible UI & 44px touch targets | `scripts/check-codebridge-elite-panels.test.mjs` | Enforces `aria-label`, `role="region"`, `min-h-11`, `Owner Policy Locked`, and `Policy Fingerprint`. |
| Offline / unavailable GitHub behavior | Server-side GitHub bridge exact-head gate | Merge and write operations fail closed without bypassing check runs or branch protection. |
| Signed staging/production release gates | `ReleaseCenterTest` + `StagingDeploymentEvidenceTest` | Production activation blocked on `STAGING_BASELINE_DRIFT`, `PRODUCTION_DRIFT`, or missing receipts. |

## Release Gate Invariants

- `ADDITIONAL_COST=ZERO`, `SECURITY_BYPASS=NO`.
- Source merge into `main` never auto-activates production without exact-SHA staging promotion, fresh backup/restore/rollback receipts, and owner-signed release approval.
