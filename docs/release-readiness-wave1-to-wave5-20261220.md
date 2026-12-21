# Wave 1–5 Cumulative Release Readiness Runbook (2026-12-20)

- **Repository**: `kmjtechno/kmj-main-platform`
- **Verified `main` HEAD**: `29d50ceb3e0b6e35d3d19213bffc4aa0419ed738`
- **Live Production Pointer (`KMJ-elite`)**: `platform-3b0736e621a4` (55 merged PRs behind `main`)
- **Constraints**: `ADDITIONAL_COST=ZERO`, `SECURITY_BYPASS=NO`, exact-SHA release promotion only.

## Wave Summary (55 PRs Merged Today)

1. **Wave 1 (25 PRs)**: Kristi Mobile Control PWA foundation, responsive guards, and passkey flows.
2. **Wave 2 (4 PRs)**: Native Groq admission adapter, ModelFabric private-route recovery, and Kristi Phase 4 governed kernel (`#1488`, `#1493`–`#1495`).
3. **Wave 3 (15 PRs)**: Customer and Super Admin ELITE Control 4-stage mission, safe mail transport disabled reason, and private PR-head CI watcher contract (`#1496`–`#1503`).
4. **Wave 4 (9 PRs)**: ModelFabric and Kristi Phase 4 operator UI panels, contract tests, and Wave 1–4 runbook (`#1504`–`#1512`).
5. **Wave 5 (In Progress — 2 Merged)**:
   - `#1514`: `RevenueSettlementReconciliationCard` (`2564e7075a8946bf74de4edcdbc4e7bd87a36ad7`)
   - `#1515`: `FleetDeviceGrantMatrix` (`29d50ceb3e0b6e35d3d19213bffc4aa0419ed738`)

## Production Promotion Gate Checklist

1. Deploy exact verified `main` SHA to staging via the owner-installed staging systemd unit.
2. Refresh recovery and public HTTP receipts against the exact staging SHA.
3. Confirm `nginx` and `php-fpm` health units report `KMJ_ELITE_HEALTH_PASS`.
4. Activate production only after matching the protected approval manifest and expected live release pointer.
