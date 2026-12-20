# KMJ Main Platform Wave 1–3 Release Readiness Runbook (2026-12-20)

## Cumulative Merged Source Delta (42 PRs on `main`)

- **Current `main` Baseline:** `1e6d044a88068e3289c10fc7e62b4104160481cc`
- **Live Production Pointer (`KMJ-elite`):** `platform-3b0736e621a4` (42 PRs behind `main`; Nginx and PHP-FPM active).

### Shipped Workstreams Included in `main`

1. **Wave 1 — Kristi Phase 4 Mobile Control & PWA Coordination (25 PRs):**
   - Installable PWA manifest + service worker + `app.blade.php` wiring.
   - Bilingual Hinglish/English command parser, WebAuthn/Passkey Tier C/D approval cards, ADR-005 approval receipt cards, native Android/iOS bridge contract, and unified `KristiMobileCommandShell`.
2. **Wave 2 — ModelFabric Zero-Cost Admission & Kristi Governed Kernel (11 PRs):**
   - `GroqNativeAdmissionAdapter`, `PrivateRouteEligibilityAuditor`, `ProviderAutoQualifier`, `KristiGovernedKernel`, and `KristiCapabilityCatalog` with strict zero-cost, no-training, and fail-closed `NO_FREE_ROUTE_AVAILABLE` invariants.
3. **Wave 3 — Customer & Super Admin ELITE Control + Safe Mail Transport + CI Watcher Contract (6 PRs):**
   - `TenantEliteControlPolicyService`, `MailTransportDisabledReasonResolver`, accessible `EliteControlPanels.tsx`, QA verification matrix, and private PR-head CI watcher enrollment contract.

## Observed Release Gate Blockers on `KMJ-elite`

- `STAGING_BASELINE_DRIFT` and `PRODUCTION_DRIFT`
- `PROTECTED_EXPECTED_CURRENT_RELEASE_MISMATCH` (stored approval expects `platform-b5ab4e1f0d03`, while live production is `platform-3b0736e621a4`)
- All 6 protected receipts (`staging-origin`, `public-qa`, `backup-witness`, `disposable-restore`, `rollback-rehearsal`, `migration-storage`) currently `MISSING_OR_UNTRUSTED`.

## Owner-Controlled Promotion Sequence (`ADDITIONAL_COST=ZERO`, `SECURITY_BYPASS=NO`)

1. Set exact `KMJ_STAGING_PROMOTION_APPROVED_SHA` to the chosen green `main` SHA and run `Staging Promotion Gate` to fast-forward `staging-approved`.
2. Run the reviewed root-owned `RELEASE-START-HERE` staging preparation helper on `KMJ-elite` targeting the exact observed predecessor `platform-3b0736e621a4` (never edit or replay consumed approvals).
3. Refresh and verify all 6 protected public & recovery receipts (backup witness, isolated PG18 restore/rollback rehearsal, staging HTTPS identity, public QA).
4. Execute guarded production activation only after `readyToActivate=true` with zero blockers.
