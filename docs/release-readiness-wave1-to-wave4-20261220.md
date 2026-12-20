# Release Readiness Runbook — Wave 1 to Wave 4 (50 PRs Merged)

Date: 2026-12-20
Baseline `main` HEAD: `76d341534d76c938efe1fa1eeb26f88ffd01d87c`
Policy: `ADDITIONAL_COST=ZERO`, `SECURITY_BYPASS=NO`

## Wave Summary
- **Wave 1 (25 PRs)**: Kristi Mobile Control PWA foundation (`#1483`, `#1487`, mobile navigation, passkey flows, and responsive guards).
- **Wave 2 (4 PRs)**: Native Groq admission adapter, ModelFabric private-route recovery & auto-qualification, Kristi Phase 4 governed kernel + capability catalog (`#1488`, `#1493`, `#1494`, `#1495`).
- **Wave 3 (15 PRs)**: Customer & Super Admin ELITE Control 4-stage mission (`#1496`, `#1498`, `#1500`, `#1501`), safe mail transport disabled reason (`#1497`, `#1498`, `#1503`), private PR-head CI watcher contract (`#1499`), and Wave 1–3 cumulative readiness (`#1502`).
- **Wave 4 (6 PRs merged so far)**:
  - `#1504` (`dfbf1288`): `ProviderQualificationAuditCard.tsx` + contract test (9/9 green)
  - `#1505` (`916cb11f`): `KristiRiskTierAuditPanel.tsx` + contract test (9/9 green)
  - `#1506` (`496892ed`): `KristiCapabilityCatalogDrawer.tsx` + contract test (9/9 green)
  - `#1507` (`bdc414a1`): `PrivateRouteGuardBanner.tsx` + contract test (9/9 green)
  - `#1508` (`130f74a4`): `KristiApprovalReceiptTimeline.tsx` + contract test (9/9 green)
  - `#1509` (`76d34153`): `ModelFabricQuotaCooldownMeter.tsx` + contract test (9/9 green)

## Production Promotion Preconditions (`KMJ-elite`)
1. Current live release (`platform-3b0736e621a4`) is **50 PRs behind `main`**.
2. Staging deploy, recovery receipt refresh, and public receipt refresh must run via the owner-installed root supervisor units before production activation.
3. No paid fallback, no relaxed branch protection, and no manual symlink edits are permitted.
